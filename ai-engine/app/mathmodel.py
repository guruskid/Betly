from __future__ import annotations

import math
from dataclasses import dataclass

import numpy as np

from app.schemas import (
    Confidence,
    FixtureFeatures,
    MarketPrediction,
    OutcomePrediction,
    TeamFeatures,
)


BASE_OUTCOME_RATES = (0.44, 0.25, 0.31)

# How far the modelled total is pulled toward the competition's own scoring
# rate. Attack and defence multipliers are shrunk toward the league average,
# which leaves the combined total slightly below reality; half-weight keeps
# the matchup signal while removing the systematic shortfall.
LEAGUE_TOTAL_ANCHOR = 0.5

# Independent Poisson scoring overstates Both Teams To Score by a few points
# because it under-counts one-sided clean sheets. Pull the market toward the
# competition's observed rate (or the all-competition rate when it is thin).
BTTS_ANCHOR = 0.6
BTTS_FALLBACK = 0.55


@dataclass
class GoalModel:
    expected_home: float
    expected_away: float
    matrix: np.ndarray
    home_probability: float
    draw_probability: float
    away_probability: float


def poisson_pmf(lam: float, maximum: int) -> np.ndarray:
    values = np.zeros(maximum + 1, dtype=float)
    for goals in range(maximum + 1):
        values[goals] = math.exp(-lam) * (lam**goals) / math.factorial(goals)

    total = values.sum()
    return values / total if total > 0 else values


def score_matrix(expected_home: float, expected_away: float, maximum: int = 10, rho: float = -0.10) -> np.ndarray:
    """Dixon-Coles adjusted bivariate Poisson score matrix."""
    home_pmf = poisson_pmf(max(0.05, expected_home), maximum)
    away_pmf = poisson_pmf(max(0.05, expected_away), maximum)
    matrix = np.outer(home_pmf, away_pmf)

    # Low-score dependency adjustment. Keeps the distribution normalised.
    matrix[0, 0] *= 1 - expected_home * expected_away * rho
    matrix[0, 1] *= 1 + expected_home * rho
    matrix[1, 0] *= 1 + expected_away * rho
    matrix[1, 1] *= 1 - rho
    matrix = np.clip(matrix, 1e-12, None)

    return matrix / matrix.sum()


def _safe_divide(numerator: float, denominator: float, fallback: float) -> float:
    return numerator / denominator if denominator > 0 else fallback


def _side_rate(goals: int, matches: int, prior_rate: float, prior_weight: float = 8.0) -> float:
    """Shrink small samples toward the league/prior rate."""
    return (goals + prior_rate * prior_weight) / (matches + prior_weight)


def _form_factor(points_per_game: float | None) -> float:
    """Small nudge around the average 1.3 points per game.

    Centred on 1.0 on purpose. The previous expression added a flat 0.94
    multiplier before any form bonus, so a perfectly average side lost 6% of
    its goal expectancy and every total-goals line was biased low.
    """
    ppg = 1.3 if points_per_game is None else points_per_game
    return 1.0 + max(-0.06, min(0.12, (ppg - 1.3) * 0.06))


def _reliability(matches: int | None, full_sample: int = 10) -> float:
    """How much to trust an observed rate, from 0 to 1.

    A team reaches full weight at ``full_sample`` matches. Below that the
    attack/defence effect is shrunk toward the league average, because a short
    run of goals otherwise multiplies into an implausible favourite.
    """
    if not matches or matches <= 0:
        return 0.0

    return max(0.0, min(1.0, matches / full_sample))


def expected_goals_for_side(attack: TeamFeatures, defence: TeamFeatures, league: dict[str, float], side: str, team: TeamFeatures) -> tuple[float, float]:
    """Return (attack multiplier, defence multiplier) for one side."""
    if side == "home":
        attack_rate = _side_rate(team.home_goals_for, team.home_matches, league["avg_home_goals"])
        league_attack = league["avg_home_goals"]
        # The away side concedes these goals while playing away, so they are
        # scored by home teams and must be compared with the home base rate.
        conceded_rate = _side_rate(defence.away_goals_against, defence.away_matches, league["avg_home_goals"])
        league_defence = league["avg_home_goals"]
    else:
        attack_rate = _side_rate(team.away_goals_for, team.away_matches, league["avg_away_goals"])
        league_attack = league["avg_away_goals"]
        # The home side concedes these goals while playing at home, so they are
        # scored by away teams and must be compared with the away base rate.
        conceded_rate = _side_rate(defence.home_goals_against, defence.home_matches, league["avg_away_goals"])
        league_defence = league["avg_away_goals"]

    if team.recent_goals_for is not None and team.matches >= 4:
        attack_rate = (attack_rate * 0.68) + (team.recent_goals_for * 0.32)
    if defence.recent_goals_against is not None and defence.matches >= 4:
        conceded_rate = (conceded_rate * 0.68) + (defence.recent_goals_against * 0.32)

    attack_multiplier = attack_rate / max(0.2, league_attack)
    defence_multiplier = conceded_rate / max(0.2, league_defence)

    if team.xg_for is not None and team.matches > 0:
        xg_attack = team.xg_for / max(0.2, league_attack)
        attack_multiplier = (attack_multiplier * 0.65) + (xg_attack * 0.35)
    if defence.xg_against is not None and defence.matches > 0:
        xg_defence = defence.xg_against / max(0.2, league_defence)
        defence_multiplier = (defence_multiplier * 0.7) + (xg_defence * 0.3)

    return max(0.45, min(2.1, attack_multiplier)), max(0.5, min(2.0, defence_multiplier))


def data_quality(home: TeamFeatures, away: TeamFeatures, h2h: object, league_sample: int) -> float:
    sample = min(home.matches, away.matches)
    quality = min(1.0, sample / 6.0)
    quality *= 1.0 if min(home.matches, away.matches) >= 4 else 0.8
    quality *= 1.0 if (home.xg_for is not None and away.xg_for is not None) else 0.9
    quality *= 1.0 if (home.lineup_available and away.lineup_available) else 0.94
    quality *= 1.0 if league_sample >= 30 else 0.85
    return round(max(0.15, quality), 3)


def build_goal_model(features: FixtureFeatures) -> GoalModel:
    league = {
        "avg_home_goals": features.league.avg_home_goals,
        "avg_away_goals": features.league.avg_away_goals,
    }
    home = features.home
    away = features.away

    home_attack, away_defence = expected_goals_for_side(home, away, league, "home", home)
    away_attack, home_defence = expected_goals_for_side(away, home, league, "away", away)

    # Shrink the combined attack x defence effect toward the league average when
    # either side has a short sample. A hot home attack and a leaky away defence
    # must not compound into a near-certain result.
    #
    # The sample is the whole recent window, not the venue split: a 10-match
    # window only ever holds ~5 home or away games, so scoring reliability on
    # venue matches capped every team near 0.4 and flattened real favourites
    # into the mid-40s. Offline checks on finished matches prefer 10.
    sample = min(home.matches or 0, away.matches or 0)
    home_reliability = away_reliability = _reliability(sample, full_sample=10)

    lambda_home = league["avg_home_goals"] * (1 + ((home_attack * away_defence) - 1) * home_reliability)
    lambda_away = league["avg_away_goals"] * (1 + ((away_attack * home_defence) - 1) * away_reliability)

    # Recent form nudge, intentionally small so it does not dominate the goal rates.
    lambda_home *= _form_factor(home.points_per_game)
    lambda_away *= _form_factor(away.points_per_game)

    # Head-to-head signal: only applied when there is a meaningful sample.
    if features.h2h.matches >= 3 and features.h2h.avg_total_goals:
        h2h_total = features.h2h.avg_total_goals
        projected_total = lambda_home + lambda_away
        if projected_total > 0:
            factor = 1 + ((h2h_total - projected_total) / projected_total) * 0.12
            factor = max(0.9, min(1.1, factor))
            lambda_home *= factor
            lambda_away *= factor

    for side, team in (("home", home), ("away", away)):
        if team.injuries:
            reduction = min(0.10, team.injuries * 0.025)
            if side == "home":
                lambda_home *= 1 - reduction
            else:
                lambda_away *= 1 - reduction

    # Anchor the combined expectancy to the competition's actual scoring rate.
    # Shrinkage can only pull a fixture toward the league mean, so without this
    # the model under-predicts totals and every Under looks safer than it is.
    league_total = features.league.avg_total_goals
    model_total = lambda_home + lambda_away
    if league_total > 0 and model_total > 0:
        anchored_total = league_total + (LEAGUE_TOTAL_ANCHOR * (model_total - league_total))
        scale = anchored_total / model_total
        lambda_home *= scale
        lambda_away *= scale

    lambda_home = float(np.clip(lambda_home, 0.3, 3.2))
    lambda_away = float(np.clip(lambda_away, 0.3, 3.2))

    matrix = score_matrix(lambda_home, lambda_away)
    home_probability = float(np.tril(matrix, -1).sum())
    draw_probability = float(np.trace(matrix))
    away_probability = float(np.triu(matrix, 1).sum())

    return GoalModel(
        expected_home=lambda_home,
        expected_away=lambda_away,
        matrix=matrix,
        home_probability=home_probability,
        draw_probability=draw_probability,
        away_probability=away_probability,
    )


def adjust_matrix_to_outcomes(matrix: np.ndarray, probabilities: tuple[float, float, float]) -> np.ndarray:
    """Rescale matrix regions so derived markets are consistent with a blended 1X2."""
    home, draw, away = probabilities
    current = (float(np.tril(matrix, -1).sum()), float(np.trace(matrix)), float(np.triu(matrix, 1).sum()))
    adjusted = matrix.copy()

    if current[0] > 0:
        adjusted = np.where(np.tril(np.ones_like(matrix, dtype=bool), -1), adjusted * (home / current[0]), adjusted)
    if current[1] > 0:
        adjusted = np.where(np.eye(*matrix.shape, dtype=bool), adjusted * (draw / current[1]), adjusted)
    if current[2] > 0:
        adjusted = np.where(np.triu(np.ones_like(matrix, dtype=bool), 1), adjusted * (away / current[2]), adjusted)

    total = adjusted.sum()
    return adjusted / total if total > 0 else matrix


def calibrate_outcomes(
    probabilities: tuple[float, float, float] | list[float],
    strength: float = 0.2,
    base_rates: tuple[float, float, float] | None = None,
) -> np.ndarray:
    """Shrink final 1X2 probabilities toward long-run base rates.

    Both the Poisson matrix and the gradient-boosted classifier can become
    over-confident when a team's sample is short. Shrinking keeps a genuine
    favourite a favourite without presenting implausible near-certainty.
    """
    base = np.asarray(base_rates or BASE_OUTCOME_RATES, dtype=float)
    base = np.clip(base, 0.05, 0.9)
    base = base / base.sum()
    values = np.asarray(probabilities, dtype=float)
    calibrated = ((1 - strength) * values) + (strength * base)
    total = calibrated.sum()

    return calibrated / total if total > 0 else base


def half_time_matrix(expected_home: float, expected_away: float) -> np.ndarray:
    return score_matrix(expected_home * 0.44, expected_away * 0.44, maximum=6, rho=-0.06)


def percentage_list(values: list[float]) -> list[float]:
    total = sum(values)
    if total <= 0:
        return [0.0 for _ in values]

    return [round((value / total) * 100, 2) for value in values]


def _fix_rounding(values: list[float]) -> list[float]:
    if not values:
        return values

    difference = round(100.0 - sum(values), 2)
    values[-1] = round(values[-1] + difference, 2)
    return values


def confidence_for(probability: float, outcome_count: int, quality: float) -> Confidence:
    """Confidence is relative to how many outcomes compete in the market."""
    if outcome_count <= 2:
        high, medium = 65.0, 54.0
    elif outcome_count == 3:
        high, medium = 50.0, 40.0
    else:
        base = 100 / max(1, outcome_count)
        high, medium = max(20.0, base * 2.3), max(12.0, base * 1.45)

    if probability >= high:
        confidence: Confidence = "high"
    elif probability >= medium:
        confidence = "medium"
    else:
        return "low"

    if quality < 0.4 and confidence == "high":
        return "medium"
    if quality < 0.3 and confidence == "medium":
        return "low"

    return confidence


def _outcome(code: str, label: str, probability: float, quality: float, outcome_count: int) -> OutcomePrediction:
    return OutcomePrediction(
        code=code,
        label=label,
        probability=round(probability, 2),
        confidence=confidence_for(probability, outcome_count, quality),
        explanation="",
    )


def _market(code: str, name: str, category: str, outcomes: list[OutcomePrediction]) -> MarketPrediction:
    return MarketPrediction(code=code, name=name, category=category, outcomes=outcomes)


def _goal_probabilities(matrix: np.ndarray, line: float, over: bool) -> float:
    maximum = matrix.shape[0] - 1
    total = 0.0
    for home_goals in range(maximum + 1):
        for away_goals in range(maximum + 1):
            total_goals = home_goals + away_goals
            if (over and total_goals > line) or (not over and total_goals < line):
                total += matrix[home_goals, away_goals]

    return total


def _explain(features: FixtureFeatures, market: str, label: str, probability: float, model: GoalModel, line: float | None = None) -> str:
    home = features.home
    away = features.away
    projected = model.expected_home + model.expected_away

    if market == "match_result":
        return (
            f"Expected goals: {features.fixture.home_team} {model.expected_home:.2f}, {features.fixture.away_team} {model.expected_away:.2f}. "
            f"{features.fixture.home_team} average {home.goals_for / max(1, home.matches):.2f} goals in recent matches; "
            f"{features.fixture.away_team} concede {away.goals_against / max(1, away.matches):.2f} per match. "
            f"{label} carries {probability:.1f}% of the modelled distribution."
        )
    if market == "double_chance":
        return f"Two of the three full-time outcomes are covered. The model assigns {probability:.1f}% to this combined result."
    if market == "draw_no_bet":
        return f"Draw is removed from the settlement. The remaining outcome probability is {probability:.1f}%; a draw returns the stake."
    if market.startswith("over_under"):
        return (
            f"Projected total goals are {projected:.2f}. "
            f"{label} is calculated across the full score matrix at the {line} line ({probability:.1f}%)."
        )
    if market == "btts":
        return (
            f"Both attacks are assessed against the opposing defence. "
            f"{features.fixture.home_team} score {home.goals_for / max(1, home.matches):.2f} per match and "
            f"{features.fixture.away_team} score {away.goals_for / max(1, away.matches):.2f}. {label} is {probability:.1f}%."
        )
    if market.startswith("ht_"):
        return f"First-half rates are derived from 44% of the full-time goal expectancy. {label} holds {probability:.1f}% of this distribution."
    if market == "htft":
        return f"Half-time and second-half scoring distributions are combined. {label} has a modelled probability of {probability:.1f}%."
    if market == "correct_score":
        return f"{label} is the most probable scoreline in the adjusted goal matrix ({probability:.1f}%). Alternative scorelines remain plausible."
    if market == "corners_over_under":
        return f"The corner line is set from both teams' recent corner creation and concession rates. {label} is {probability:.1f}%."
    if market == "cards_over_under":
        return f"The card line reflects recent disciplinary rates and match temperature. {label} is {probability:.1f}%."

    return f"{label} carries a modelled probability of {probability:.1f}%."


def build_markets(features: FixtureFeatures, model: GoalModel, quality: float) -> list[MarketPrediction]:
    matrix = model.matrix
    markets: list[MarketPrediction] = []

    # 1X2
    one_x_two = percentage_list([model.home_probability, model.draw_probability, model.away_probability])
    one_x_two = _fix_rounding(one_x_two)
    result_outcomes = [
        _outcome("home", "Home Win", one_x_two[0], quality, 3),
        _outcome("draw", "Draw", one_x_two[1], quality, 3),
        _outcome("away", "Away Win", one_x_two[2], quality, 3),
    ]
    for outcome in result_outcomes:
        outcome.explanation = _explain(features, "match_result", outcome.label, outcome.probability, model)
    markets.append(_market("match_result", "Match Result", "result", result_outcomes))

    # Double chance
    double_chance = [
        round(one_x_two[0] + one_x_two[1], 2),
        round(one_x_two[0] + one_x_two[2], 2),
        round(one_x_two[1] + one_x_two[2], 2),
    ]
    dc_outcomes = [
        _outcome("home_or_draw", "Home or Draw", double_chance[0], quality, 3),
        _outcome("home_or_away", "Home or Away", double_chance[1], quality, 3),
        _outcome("draw_or_away", "Draw or Away", double_chance[2], quality, 3),
    ]
    for outcome in dc_outcomes:
        outcome.explanation = _explain(features, "double_chance", outcome.label, outcome.probability, model)
    markets.append(_market("double_chance", "Double Chance", "result", dc_outcomes))

    # Draw no bet (conditional on a decisive result)
    decisive = model.home_probability + model.away_probability
    if decisive > 0:
        dnb_home = model.home_probability / decisive * 100
        dnb_away = model.away_probability / decisive * 100
    else:
        dnb_home = dnb_away = 50.0
    dnb = [
        _outcome("home_dnb", "Home (Draw No Bet)", dnb_home, quality, 2),
        _outcome("away_dnb", "Away (Draw No Bet)", dnb_away, quality, 2),
    ]
    for outcome in dnb:
        outcome.explanation = _explain(features, "draw_no_bet", outcome.label, outcome.probability, model)
    markets.append(_market("draw_no_bet", "Draw No Bet", "result", dnb))

    # Total goals
    for line, code in ((0.5, "over_under_0_5"), (1.5, "over_under_1_5"), (2.5, "over_under_2_5"), (3.5, "over_under_3_5")):
        over = _goal_probabilities(matrix, line, True) * 100
        under = 100 - over
        outcomes = [
            _outcome(f"over_{str(line).replace('.', '_')}", f"Over {line} Goals", over, quality, 2),
            _outcome(f"under_{str(line).replace('.', '_')}", f"Under {line} Goals", under, quality, 2),
        ]
        for outcome in outcomes:
            outcome.explanation = _explain(features, code, outcome.label, outcome.probability, model, line)
        markets.append(_market(code, f"Total Goals {line}", "goals", outcomes))

    # Both teams to score
    btts_yes = sum(
        matrix[i, j] for i in range(1, matrix.shape[0]) for j in range(1, matrix.shape[1])
    ) * 100
    btts_target = features.league.btts_rate if features.league.btts_rate is not None else BTTS_FALLBACK
    btts_yes = ((1 - BTTS_ANCHOR) * btts_yes) + (BTTS_ANCHOR * btts_target * 100)
    btts_no = 100 - btts_yes
    btts = [
        _outcome("yes", "Both Teams To Score — Yes", btts_yes, quality, 2),
        _outcome("no", "Both Teams To Score — No", btts_no, quality, 2),
    ]
    for outcome in btts:
        outcome.explanation = _explain(features, "btts", outcome.label, outcome.probability, model)
    markets.append(_market("btts", "Both Teams To Score", "goals", btts))

    # Half-time
    ht_matrix = half_time_matrix(model.expected_home, model.expected_away)
    ht_home = float(np.tril(ht_matrix, -1).sum()) * 100
    ht_draw = float(np.trace(ht_matrix)) * 100
    ht_away = float(np.triu(ht_matrix, 1).sum()) * 100
    ht_values = _fix_rounding(percentage_list([ht_home, ht_draw, ht_away]))
    ht_outcomes = [
        _outcome("home", "Home Win at Half-time", ht_values[0], quality, 3),
        _outcome("draw", "Draw at Half-time", ht_values[1], quality, 3),
        _outcome("away", "Away Win at Half-time", ht_values[2], quality, 3),
    ]
    for outcome in ht_outcomes:
        outcome.explanation = _explain(features, "ht_result", outcome.label, outcome.probability, model)
    markets.append(_market("ht_result", "Half-time Result", "halftime", ht_outcomes))

    ht_over = _goal_probabilities(ht_matrix, 1.5, True) * 100
    ht_ou = [
        _outcome("over_1_5", "Over 1.5 First-Half Goals", ht_over, quality, 2),
        _outcome("under_1_5", "Under 1.5 First-Half Goals", 100 - ht_over, quality, 2),
    ]
    for outcome in ht_ou:
        outcome.explanation = _explain(features, "ht_over_under_1_5", outcome.label, outcome.probability, model, 1.5)
    markets.append(_market("ht_over_under_1_5", "Half-time Goals 1.5", "halftime", ht_ou))

    # Half-time / full-time
    second_half = score_matrix(model.expected_home * 0.56, model.expected_away * 0.56, maximum=6, rho=-0.04)
    htft = {
        "home_home": 0.0, "home_draw": 0.0, "home_away": 0.0,
        "draw_home": 0.0, "draw_draw": 0.0, "draw_away": 0.0,
        "away_home": 0.0, "away_draw": 0.0, "away_away": 0.0,
    }
    for ht_home_goals in range(ht_matrix.shape[0]):
        for ht_away_goals in range(ht_matrix.shape[1]):
            ht_probability = ht_matrix[ht_home_goals, ht_away_goals]
            if ht_probability < 1e-9:
                continue
            ht_side = "home" if ht_home_goals > ht_away_goals else ("draw" if ht_home_goals == ht_away_goals else "away")
            for sh_home_goals in range(second_half.shape[0]):
                for sh_away_goals in range(second_half.shape[1]):
                    final_home = ht_home_goals + sh_home_goals
                    final_away = ht_away_goals + sh_away_goals
                    ft_side = "home" if final_home > final_away else ("draw" if final_home == final_away else "away")
                    htft[f"{ht_side}_{ft_side}"] += ht_probability * second_half[sh_home_goals, sh_away_goals]

    labels = {
        "home_home": "Home / Home", "home_draw": "Home / Draw", "home_away": "Home / Away",
        "draw_home": "Draw / Home", "draw_draw": "Draw / Draw", "draw_away": "Draw / Away",
        "away_home": "Away / Home", "away_draw": "Away / Draw", "away_away": "Away / Away",
    }
    htft_values = _fix_rounding(percentage_list([htft[key] * 100 for key in labels]))
    htft_outcomes = [
        _outcome(key, label, value, quality, 9)
        for (key, label), value in zip(labels.items(), htft_values, strict=True)
    ]
    for outcome in htft_outcomes:
        outcome.explanation = _explain(features, "htft", outcome.label, outcome.probability, model)
    markets.append(_market("htft", "Half-time / Full-time", "halftime", htft_outcomes))

    # Correct score — top six scorelines
    flat_indices = np.dstack(np.unravel_index(np.argsort(matrix.ravel())[::-1], matrix.shape))[0]
    scorelines: list[tuple[int, int, float]] = []
    for home_goals, away_goals in flat_indices:
        home_goals, away_goals = int(home_goals), int(away_goals)
        if home_goals + away_goals > 7:
            continue
        scorelines.append((home_goals, away_goals, float(matrix[home_goals, away_goals]) * 100))
        if len(scorelines) == 6:
            break

    score_outcomes = [
        _outcome(f"{home_goals}_{away_goals}", f"{home_goals}-{away_goals}", probability, quality, 6)
        for home_goals, away_goals, probability in scorelines
    ]
    for outcome in score_outcomes:
        outcome.explanation = _explain(features, "correct_score", outcome.label, outcome.probability, model)
    markets.append(_market("correct_score", "Correct Score", "score", score_outcomes))

    # Corners and cards, only where the sample is reliable.
    corners_outcomes = _corner_market(features, quality)
    if corners_outcomes:
        markets.append(_market("corners_over_under", "Total Corners", "corners", corners_outcomes))

    cards_outcomes = _card_market(features, quality)
    if cards_outcomes:
        markets.append(_market("cards_over_under", "Total Cards", "cards", cards_outcomes))

    return markets


def _corner_market(features: FixtureFeatures, quality: float) -> list[OutcomePrediction] | None:
    home, away = features.home, features.away
    if home.corners_for is None or away.corners_for is None:
        return None
    if home.matches < 3 or away.matches < 3:
        return None

    home_expected = (home.corners_for + (away.corners_against or home.corners_for)) / 2
    away_expected = (away.corners_for + (home.corners_against or away.corners_for)) / 2
    expected_total = max(4.0, min(16.0, home_expected + away_expected))
    line = 9.5 if expected_total >= 8.5 else 8.5
    over = (1 - _poisson_cdf(int(math.floor(line)), expected_total)) * 100

    outcomes = [
        _outcome(f"over_{str(line).replace('.', '_')}", f"Over {line} Corners", over, quality, 2),
        _outcome(f"under_{str(line).replace('.', '_')}", f"Under {line} Corners", 100 - over, quality, 2),
    ]
    for outcome in outcomes:
        outcome.explanation = (
            f"Recent corner rates imply about {expected_total:.1f} total corners. "
            f"{outcome.label} is {outcome.probability:.1f}% on that distribution."
        )

    return outcomes


def _card_market(features: FixtureFeatures, quality: float) -> list[OutcomePrediction] | None:
    home, away = features.home, features.away
    if home.cards_for is None or away.cards_for is None:
        return None
    if home.matches < 3 or away.matches < 3:
        return None

    expected_total = max(2.0, min(8.0, home.cards_for + away.cards_for))
    line = 3.5 if expected_total < 4.5 else 4.5
    over = (1 - _poisson_cdf(int(math.floor(line)), expected_total)) * 100

    outcomes = [
        _outcome(f"over_{str(line).replace('.', '_')}", f"Over {line} Cards", over, quality, 2),
        _outcome(f"under_{str(line).replace('.', '_')}", f"Under {line} Cards", 100 - over, quality, 2),
    ]
    for outcome in outcomes:
        outcome.explanation = (
            f"Recent disciplinary rates imply about {expected_total:.1f} cards. "
            f"{outcome.label} is {outcome.probability:.1f}% on that distribution."
        )

    return outcomes


def _poisson_cdf(maximum: int, lam: float) -> float:
    return float(sum(math.exp(-lam) * (lam**k) / math.factorial(k) for k in range(maximum + 1)))
