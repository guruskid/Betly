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

    # Double chance with 1UP early payout: the backed side leads by one goal
    # at any time, or the match finishes level.
    one_up_outcomes = []
    for combo_code, combo_name, target_rate, other_rate, side in (
        ("home_or_draw", "Home or Draw", float(model.expected_home), float(model.expected_away), "home"),
        ("draw_or_away", "Draw or Away", float(model.expected_away), float(model.expected_home), "away"),
    ):
        probability = _double_chance_1up_probability(target_rate, other_rate) * 100.0
        probability = round(min(99.9, max(0.1, probability)), 2)
        outcome = _outcome(combo_code, combo_name, probability, quality, 2)
        outcome.explanation = (
            f"{combo_name} lands if the {side} side leads by one goal at any point or the match ends drawn; "
            f"modelled probability {probability:.1f}%."
        )
        if combo_code == "home_or_draw":
            one_up_outcomes = [outcome]
        else:
            one_up_outcomes.append(outcome)
    markets.append(_market("double_chance_1up", "Double Chance - 1UP", "result", one_up_outcomes))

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
    for line, code in ((0.5, "over_under_0_5"), (1.5, "over_under_1_5"), (2.5, "over_under_2_5"), (3.5, "over_under_3_5"), (4.5, "over_under_4_5"), (5.5, "over_under_5_5")):
        over = _goal_probabilities(matrix, line, True) * 100
        under = 100 - over
        outcomes = [
            _outcome(f"over_{str(line).replace('.', '_')}", f"Over {line} Goals", over, quality, 2),
            _outcome(f"under_{str(line).replace('.', '_')}", f"Under {line} Goals", under, quality, 2),
        ]
        for outcome in outcomes:
            outcome.explanation = _explain(features, code, outcome.label, outcome.probability, model, line)
        markets.append(_market(code, f"Total Goals {line}", "goals", outcomes))

    # Result-or-total combos: the leg wins if the selected result lands or the
    # match clears 2.5 goals, whichever happens first.
    for combo_code, combo_name, side in (
        ("home_or_over_2_5", "Home or Over 2.5", "home"),
        ("draw_or_over_2_5", "Draw or Over 2.5", "draw"),
        ("away_or_over_2_5", "Away or Over 2.5", "away"),
    ):
        yes_probability = 0.0
        for home_goals in range(matrix.shape[0]):
            for away_goals in range(matrix.shape[1]):
                result = "home" if home_goals > away_goals else ("draw" if home_goals == away_goals else "away")
                if result == side or home_goals + away_goals >= 3:
                    yes_probability += float(matrix[home_goals, away_goals])
        yes_pct = round(min(99.9, max(0.1, yes_probability * 100.0)), 2)
        combo_outcomes = [
            _outcome("yes", "Yes", yes_pct, quality, 2),
            _outcome("no", "No", round(100.0 - yes_pct, 2), quality, 2),
        ]
        side_phrase = "ends in a draw" if side == "draw" else f"is won by the {side} team"
        for outcome in combo_outcomes:
            outcome.explanation = (
                f"{combo_name} covers when the match {side_phrase} or at least 3 goals are scored; "
                f"model probability {yes_pct:.1f}%."
            )
        markets.append(_market(combo_code, combo_name, "goals", combo_outcomes))

    # Double chance combined with the 4.5 total-goals line.
    for combo_code, combo_name, want_under in (
        ("double_chance_under_4_5", "Double Chance & Under 4.5", True),
        ("double_chance_over_4_5", "Double Chance & Over 4.5", False),
    ):
        probabilities = {"home_or_draw": 0.0, "home_or_away": 0.0, "draw_or_away": 0.0}
        for home_goals in range(matrix.shape[0]):
            for away_goals in range(matrix.shape[1]):
                total_goals = home_goals + away_goals
                total_matches = total_goals <= 4 if want_under else total_goals >= 5
                if not total_matches:
                    continue
                weight = float(matrix[home_goals, away_goals])
                result = "home" if home_goals > away_goals else ("draw" if home_goals == away_goals else "away")
                if result in ("home", "draw"):
                    probabilities["home_or_draw"] += weight
                if result in ("home", "away"):
                    probabilities["home_or_away"] += weight
                if result in ("draw", "away"):
                    probabilities["draw_or_away"] += weight
        suffix = "& Under 4.5" if want_under else "& Over 4.5"
        labels = {
            "home_or_draw": f"Home or Draw {suffix}",
            "home_or_away": f"Home or Away {suffix}",
            "draw_or_away": f"Draw or Away {suffix}",
        }
        combo_outcomes = [
            _outcome(code, labels[code], round(min(99.9, max(0.1, probabilities[code] * 100.0)), 2), quality, 3)
            for code in ("home_or_draw", "home_or_away", "draw_or_away")
        ]
        for outcome in combo_outcomes:
            outcome.explanation = (
                f"{outcome.label} probability {outcome.probability:.1f}% from the Dixon-Coles score matrix "
                "and the 4.5 total-goals cutoff."
            )
        markets.append(_market(combo_code, combo_name, "result", combo_outcomes))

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

    # Draw or GG: union of a draw and both teams scoring.
    draw_or_btts_yes = 0.0
    for home_goals in range(matrix.shape[0]):
        for away_goals in range(matrix.shape[1]):
            if home_goals == away_goals or (home_goals > 0 and away_goals > 0):
                draw_or_btts_yes += float(matrix[home_goals, away_goals])
    draw_or_btts_yes = round(min(99.9, max(0.1, draw_or_btts_yes * 100.0)), 2)
    draw_or_btts_outcomes = [
        _outcome("yes", "Yes", draw_or_btts_yes, quality, 2),
        _outcome("no", "No", round(100.0 - draw_or_btts_yes, 2), quality, 2),
    ]
    for outcome in draw_or_btts_outcomes:
        outcome.explanation = (
            f"Draw or GG wins when the match ends level or both teams score; "
            f"model probability {draw_or_btts_yes:.1f}%."
        )
    markets.append(_market("draw_or_btts", "Draw or GG", "goals", draw_or_btts_outcomes))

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

    ht_dc_outcomes = [
        _outcome("home_or_draw", "Home or Draw", round(ht_home + ht_draw, 2), quality, 3),
        _outcome("home_or_away", "Home or Away", round(ht_home + ht_away, 2), quality, 3),
        _outcome("draw_or_away", "Draw or Away", round(ht_draw + ht_away, 2), quality, 3),
    ]
    for outcome in ht_dc_outcomes:
        outcome.explanation = (
            f"First-half goal expectancy gives home {ht_home:.1f}%, draw {ht_draw:.1f}% and away {ht_away:.1f}%; "
            f"{outcome.label} covers {outcome.probability:.1f}%."
        )
    markets.append(_market("ht_double_chance", "1st Half - Double Chance", "halftime", ht_dc_outcomes))

    # Half-time totals across the common goal lines.
    for ht_line, ht_code in (
        (0.5, "ht_over_under_0_5"),
        (1.5, "ht_over_under_1_5"),
        (2.5, "ht_over_under_2_5"),
        (3.5, "ht_over_under_3_5"),
    ):
        ht_over = _goal_probabilities(ht_matrix, ht_line, True) * 100
        ht_outcomes = [
            _outcome(f"over_{str(ht_line).replace('.', '_')}", f"Over {ht_line} First-Half Goals", ht_over, quality, 2),
            _outcome(f"under_{str(ht_line).replace('.', '_')}", f"Under {ht_line} First-Half Goals", 100 - ht_over, quality, 2),
        ]
        for outcome in ht_outcomes:
            outcome.explanation = _explain(features, ht_code, outcome.label, outcome.probability, model, ht_line)
        markets.append(_market(ht_code, f"Half-time Goals {ht_line}", "halftime", ht_outcomes))

    # Half-time / full-time
    second_half = score_matrix(model.expected_home * 0.56, model.expected_away * 0.56, maximum=6, rho=-0.04)

    # Win either half, both halves under 1.5 and first-half excluded goals.
    ht_under_1_5 = sum(
        float(ht_matrix[i, j])
        for i in range(ht_matrix.shape[0])
        for j in range(ht_matrix.shape[1])
        if i + j <= 1
    )
    second_half_under_1_5 = sum(
        float(second_half[i, j])
        for i in range(second_half.shape[0])
        for j in range(second_half.shape[1])
        if i + j <= 1
    )
    both_halves_yes = round(
        min(99.9, max(0.1, ht_under_1_5 * second_half_under_1_5 * 100.0)),
        2,
    )
    both_halves_outcomes = [
        _outcome("yes", "Yes", both_halves_yes, quality, 2),
        _outcome("no", "No", round(100.0 - both_halves_yes, 2), quality, 2),
    ]
    for outcome in both_halves_outcomes:
        outcome.explanation = (
            f"Both halves under 1.5 requires each half to stay at zero or one goal; "
            f"model probability {both_halves_yes:.1f}%."
        )
    markets.append(_market("both_halves_under_1_5", "Both Halves Under 1.5", "halftime", both_halves_outcomes))

    for either_code, either_name, side in (
        ("home_win_either_half", "Home Team to Win Either Half", "home"),
        ("away_win_either_half", "Away Team to Win Either Half", "away"),
    ):
        def _half_win_probability(grid: np.ndarray, want_home: bool) -> float:
            total = 0.0
            for home_goals in range(grid.shape[0]):
                for away_goals in range(grid.shape[1]):
                    if (want_home and home_goals > away_goals) or (not want_home and away_goals > home_goals):
                        total += float(grid[home_goals, away_goals])
            return total

        first_half_win = _half_win_probability(ht_matrix, side == "home")
        second_half_win = _half_win_probability(second_half, side == "home")
        either_yes = round(
            min(99.9, max(0.1, (1.0 - (1.0 - first_half_win) * (1.0 - second_half_win)) * 100.0)),
            2,
        )
        either_outcomes = [
            _outcome("yes", "Yes", either_yes, quality, 2),
            _outcome("no", "No", round(100.0 - either_yes, 2), quality, 2),
        ]
        for outcome in either_outcomes:
            outcome.explanation = (
                f"The {side} side wins either half with modelled probability {either_yes:.1f}% "
                f"from separate first- and second-half scoring distributions."
            )
        markets.append(_market(either_code, either_name, "halftime", either_outcomes))

    ht_goal_pmf = np.zeros(ht_matrix.shape[0] + ht_matrix.shape[1] - 1, dtype=float)
    for home_goals in range(ht_matrix.shape[0]):
        for away_goals in range(ht_matrix.shape[1]):
            ht_goal_pmf[home_goals + away_goals] += float(ht_matrix[home_goals, away_goals])
    excluded_outcomes = _excluded_goal_outcomes(ht_goal_pmf, quality)
    for outcome in excluded_outcomes:
        outcome.explanation = (
            f"First-half excluded goals {outcome.label} wins unless the first half finishes with "
            f"exactly that goal count; model probability {outcome.probability:.1f}%."
        )
    markets.append(
        _market(
            "excluded_goals_first_half",
            "Excluded Number of Goals - First Half",
            "halftime",
            excluded_outcomes,
        )
    )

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

    # Second-half 1X2 — separate from the half-time and full-time result.
    sh_home = float(np.tril(second_half, -1).sum()) * 100
    sh_draw = float(np.trace(second_half)) * 100
    sh_away = float(np.triu(second_half, 1).sum()) * 100
    sh_values = _fix_rounding(percentage_list([sh_home, sh_draw, sh_away]))
    sh_outcomes = [
        _outcome("home", "Home Win 2nd Half", sh_values[0], quality, 3),
        _outcome("draw", "Draw 2nd Half", sh_values[1], quality, 3),
        _outcome("away", "Away Win 2nd Half", sh_values[2], quality, 3),
    ]
    for outcome in sh_outcomes:
        outcome.explanation = (
            f"Second-half goal expectancy is {model.expected_home * 0.56:.2f} for the home side and "
            f"{model.expected_away * 0.56:.2f} for the away side; {outcome.label} is {outcome.probability:.1f}%."
        )
    markets.append(_market("second_half_result", "2nd Half Result", "halftime", sh_outcomes))

    sh_dc_outcomes = [
        _outcome("home_or_draw", "Home or Draw", round(sh_home + sh_draw, 2), quality, 3),
        _outcome("home_or_away", "Home or Away", round(sh_home + sh_away, 2), quality, 3),
        _outcome("draw_or_away", "Draw or Away", round(sh_draw + sh_away, 2), quality, 3),
    ]
    for outcome in sh_dc_outcomes:
        outcome.explanation = (
            f"Second-half goal expectancy gives home {sh_home:.1f}%, draw {sh_draw:.1f}% and away {sh_away:.1f}%; "
            f"{outcome.label} covers {outcome.probability:.1f}%."
        )
    markets.append(_market("second_half_double_chance", "2nd Half - Double Chance", "halftime", sh_dc_outcomes))

    # Multigoal range markets (full time, second half, and each team's goals).
    for market_code, market_name, source_matrix, team_scope in (
        ("multigoals", "Multigoals", matrix, None),
        ("second_half_multigoals", "2nd Half - Multigoals", second_half, None),
        ("home_multigoals", "Home Multigoals", matrix, "home"),
        ("away_multigoals", "Away Multigoals", matrix, "away"),
    ):
        range_outcomes = []
        for low, high in ((1, 3), (2, 4), (2, 5)):
            probability = round(
                min(99.9, max(0.1, _goal_range_probability(source_matrix, low, high, team_scope) * 100.0)),
                2,
            )
            range_outcomes.append(_outcome(f"{low}_{high}", f"{low}-{high}", probability, quality, 2))
        for outcome in range_outcomes:
            outcome.explanation = (
                f"{market_name} {outcome.label} probability {outcome.probability:.1f}% from the "
                f"{'second-half' if source_matrix is second_half else 'full-time'} scoring distribution"
                f"{' for the ' + team_scope + ' side' if team_scope else ''}."
            )
        markets.append(_market(market_code, market_name, "goals", range_outcomes))

    # Lead-by-one-at-any-time markets: a side ever moves ahead during the match.
    for lead_code, lead_name, target_rate, other_rate in (
        (
            "home_lead_by_one",
            "Home Team To Lead By 1 Goal At Any Time",
            float(model.expected_home),
            float(model.expected_away),
        ),
        (
            "away_lead_by_one",
            "Away Team To Lead By 1 Goal At Any Time",
            float(model.expected_away),
            float(model.expected_home),
        ),
    ):
        lead_yes = _team_ever_leads_probability(target_rate, other_rate) * 100.0
        lead_yes = round(min(99.9, max(0.1, lead_yes)), 2)
        lead_outcomes = [
            _outcome("yes", "Yes", lead_yes, quality, 2),
            _outcome("no", "No", round(100.0 - lead_yes, 2), quality, 2),
        ]
        for outcome in lead_outcomes:
            outcome.explanation = (
                f"Modelled probability the selected side leads at some point is {lead_yes:.1f}% "
                f"from Poisson scoring rates {target_rate:.2f} vs {other_rate:.2f} and random goal ordering."
            )
        markets.append(_market(lead_code, lead_name, "goals", lead_outcomes))

    # Highest-scoring half — compare independent first/second-half goal totals.
    first_half_total = 0.0
    second_half_total = 0.0
    tied_half_total = 0.0
    for first_home in range(ht_matrix.shape[0]):
        for first_away in range(ht_matrix.shape[1]):
            first_prob = float(ht_matrix[first_home, first_away])
            if first_prob <= 1e-12:
                continue
            first_goals = first_home + first_away
            for second_home in range(second_half.shape[0]):
                for second_away in range(second_half.shape[1]):
                    second_prob = first_prob * float(second_half[second_home, second_away])
                    second_goals = second_home + second_away
                    if second_goals > first_goals:
                        second_half_total += second_prob
                    elif first_goals > second_goals:
                        first_half_total += second_prob
                    else:
                        tied_half_total += second_prob
    half_values = _fix_rounding(percentage_list([first_half_total * 100, second_half_total * 100, tied_half_total * 100]))
    half_outcomes = [
        _outcome("first_half", "1st Half", half_values[0], quality, 3),
        _outcome("second_half", "2nd Half", half_values[1], quality, 3),
        _outcome("tie", "Tie", half_values[2], quality, 3),
    ]
    for outcome in half_outcomes:
        outcome.explanation = (
            f"First-half expected goals {model.expected_home * 0.44 + model.expected_away * 0.44:.2f} vs "
            f"second-half {model.expected_home * 0.56 + model.expected_away * 0.56:.2f}; "
            f"{outcome.label} is the highest-scoring half with {outcome.probability:.1f}% probability."
        )
    markets.append(_market("highest_scoring_half", "Highest Scoring Half", "halftime", half_outcomes))

    # Asian handicap cover probability around the projected goal margin.
    margin_mean = float(model.expected_home - model.expected_away)
    margin_variance = 0.0
    for home_goals in range(matrix.shape[0]):
        for away_goals in range(matrix.shape[1]):
            margin = home_goals - away_goals
            margin_variance += float(matrix[home_goals, away_goals]) * ((margin - margin_mean) ** 2)
    margin_std = max(0.35, math.sqrt(max(0.0, margin_variance)))
    handicap_line = 0.0
    home_covers = 0.5 * (1.0 + math.erf((margin_mean - handicap_line) / (margin_std * math.sqrt(2.0))))
    home_covers_pct = round(home_covers * 100.0, 2)
    away_covers_pct = round(100.0 - home_covers_pct, 2)
    handicap_outcomes = [
        OutcomePrediction(
            code="home",
            label="Home (0.0)",
            probability=home_covers_pct,
            confidence=confidence_for(home_covers_pct, 2, quality),
            explanation=(
                f"Projected goal margin {margin_mean:+.2f} with a scoring-margin spread of {margin_std:.2f}; "
                f"Home 0.0 covers {home_covers_pct:.1f}% of the distribution."
            ),
            line=handicap_line,
            predicted_value=round(margin_mean, 4),
            residual_std=round(margin_std, 4),
        ),
        OutcomePrediction(
            code="away",
            label="Away (0.0)",
            probability=away_covers_pct,
            confidence=confidence_for(away_covers_pct, 2, quality),
            explanation=(
                f"Projected goal margin {margin_mean:+.2f} with a scoring-margin spread of {margin_std:.2f}; "
                f"Away 0.0 covers {away_covers_pct:.1f}% of the distribution."
            ),
            line=handicap_line,
            predicted_value=round(margin_mean, 4),
            residual_std=round(margin_std, 4),
        ),
    ]
    markets.append(_market("point_spread", "Asian Handicap", "handicap", handicap_outcomes))

    # Team goal-streak markets: does a side score three unanswered goals?
    for streak_code, streak_name, streak_rate in (
        ("home_team_streak_3", "Home Team To Score 3 or More Goals in a Row", float(model.expected_home)),
        ("away_team_streak_3", "Away Team To Score 3 or More Goals in a Row", float(model.expected_away)),
    ):
        other_rate = float(model.expected_away if streak_code.startswith("home") else model.expected_home)
        streak_yes = _streak_yes_probability(streak_rate, other_rate, streak=3) * 100.0
        streak_yes = round(min(99.9, max(0.1, streak_yes)), 2)
        streak_outcomes = [
            _outcome("yes", "Yes", streak_yes, quality, 2),
            _outcome("no", "No", round(100.0 - streak_yes, 2), quality, 2),
        ]
        for outcome in streak_outcomes:
            outcome.explanation = (
                f"Modelled probability of three consecutive team goals is {streak_yes:.1f}% "
                f"from Poisson scoring rates {streak_rate:.2f} vs {other_rate:.2f} and random goal ordering."
            )
        markets.append(_market(streak_code, streak_name, "goals", streak_outcomes))

    # Any-team streak: either side scores three consecutive goals in the match.
    any_streak_yes = _any_streak_yes_probability(
        float(model.expected_home),
        float(model.expected_away),
        streak=3,
    ) * 100.0
    any_streak_yes = round(min(99.9, max(0.1, any_streak_yes)), 2)
    any_streak_outcomes = [
        _outcome("yes", "Yes", any_streak_yes, quality, 2),
        _outcome("no", "No", round(100.0 - any_streak_yes, 2), quality, 2),
    ]
    for outcome in any_streak_outcomes:
        outcome.explanation = (
            f"Modelled probability of either team scoring three consecutive goals is {any_streak_yes:.1f}% "
            f"from Poisson scoring rates {model.expected_home:.2f} vs {model.expected_away:.2f} and random goal ordering."
        )
    markets.append(_market(
        "any_team_streak_3",
        "Any Team To Score 3 or More Goals in a Row",
        "goals",
        any_streak_outcomes,
    ))

    # Home team clean sheet.
    home_clean_sheet = float(matrix[:, 0].sum()) * 100.0
    home_clean_sheet = round(min(99.9, max(0.1, home_clean_sheet)), 2)
    clean_sheet_outcomes = [
        _outcome("yes", "Yes", home_clean_sheet, quality, 2),
        _outcome("no", "No", round(100.0 - home_clean_sheet, 2), quality, 2),
    ]
    for outcome in clean_sheet_outcomes:
        outcome.explanation = (
            f"Home clean-sheet probability is {home_clean_sheet:.1f}% from the Dixon-Coles score matrix "
            f"(projected away goals {model.expected_away:.2f})."
        )
    markets.append(_market("home_clean_sheet", "Home Team Clean Sheet", "defence", clean_sheet_outcomes))

    # Win to nil for both sides: win with the opponent held scoreless.
    for nil_code, nil_name, nil_probability in (
        ("home_win_to_nil", "Home Team to Win to Nil", float(matrix[1:, 0].sum()) * 100.0),
        ("away_win_to_nil", "Away Team to Win to Nil", float(matrix[0, 1:].sum()) * 100.0),
    ):
        nil_yes = round(min(99.9, max(0.1, nil_probability)), 2)
        nil_outcomes = [
            _outcome("yes", "Yes", nil_yes, quality, 2),
            _outcome("no", "No", round(100.0 - nil_yes, 2), quality, 2),
        ]
        for outcome in nil_outcomes:
            outcome.explanation = (
                f"{nil_name} requires the side to win with its opponent scoring zero; "
                f"model probability {nil_yes:.1f}%."
            )
        markets.append(_market(nil_code, nil_name, "defence", nil_outcomes))

    # Team total goals for both sides.
    for code, name, expected, label in (
        ("home_team_goals", "Home Team Total Goals", float(model.expected_home), "Home"),
        ("away_team_goals", "Away Team Total Goals", float(model.expected_away), "Away"),
    ):
        expected = max(0.1, expected)
        team_line = math.floor(expected) + 0.5
        pmf = poisson_pmf(expected, 15)
        over_team = float(sum(pmf[int(math.floor(team_line)) + 1:])) * 100.0
        over_team = round(min(99.9, max(0.1, over_team)), 2)
        under_team = round(100.0 - over_team, 2)
        team_outcomes = [
            OutcomePrediction(
                code="over",
                label=f"Over {team_line:g}",
                probability=over_team,
                confidence=confidence_for(over_team, 2, quality),
                explanation=(
                    f"Projected {label.lower()} goals {expected:.2f} around line {team_line:g} "
                    f"from the Dixon-Coles scoring distribution."
                ),
                line=team_line,
                predicted_value=round(expected, 4),
                residual_std=round(math.sqrt(expected), 4),
            ),
            OutcomePrediction(
                code="under",
                label=f"Under {team_line:g}",
                probability=under_team,
                confidence=confidence_for(under_team, 2, quality),
                explanation=(
                    f"Projected {label.lower()} goals {expected:.2f} around line {team_line:g} "
                    f"from the Dixon-Coles scoring distribution."
                ),
                line=team_line,
                predicted_value=round(expected, 4),
                residual_std=round(math.sqrt(expected), 4),
            ),
        ]
        markets.append(_market(code, name, "team_totals", team_outcomes))

    # Excluded goal counts for each side: the selection loses only when that
    # exact number of team goals is scored.
    home_goal_pmf = matrix.sum(axis=1)
    away_goal_pmf = matrix.sum(axis=0)
    for excluded_code, excluded_name, goal_pmf in (
        ("excluded_goals_home", "Excluded Number of Goals - Home", home_goal_pmf),
        ("excluded_goals_away", "Excluded Number of Goals - Away", away_goal_pmf),
    ):
        excluded_outcomes = _excluded_goal_outcomes(goal_pmf, quality)
        for outcome in excluded_outcomes:
            outcome.explanation = (
                f"{excluded_name} {outcome.label} wins unless the side finishes with exactly that many goals; "
                f"model probability {outcome.probability:.1f}%."
            )
        markets.append(_market(excluded_code, excluded_name, "goals", excluded_outcomes))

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


def _excluded_goal_outcomes(goal_pmf: np.ndarray, quality: float) -> list[OutcomePrediction]:
    """Probabilities for the Excluded Number of Goals selections.

    Each selection wins unless the exact excluded count occurs. The "3+"
    selection loses when three or more goals are scored, so it wins at 0-2.
    """
    values = np.asarray(goal_pmf, dtype=float)
    total = float(values.sum())
    if total > 0:
        values = values / total

    def _at(index: int) -> float:
        return float(values[index]) if index < len(values) else 0.0

    probabilities = (
        ("0", "0", 1.0 - _at(0)),
        ("1", "1", 1.0 - _at(1)),
        ("2", "2", 1.0 - _at(2)),
        ("3plus", "3+", _at(0) + _at(1) + _at(2)),
    )

    return [
        _outcome(code, label, round(min(99.9, max(0.1, probability * 100.0)), 2), quality, 4)
        for code, label, probability in probabilities
    ]


def _double_chance_1up_probability(target_rate: float, other_rate: float, max_goals: int = 18) -> float:
    """P(target side ever leads by one at any time OR the match ends drawn)."""
    target = max(0.0, float(target_rate))
    other = max(0.0, float(other_rate))
    total = target + other

    if total <= 1e-9:
        return 1.0

    target_probability = target / total
    states: dict[tuple[int, bool], float] = {(0, False): 1.0}
    poisson_weight = math.exp(-total)
    failure_probability = 0.0

    for goals in range(1, max_goals + 1):
        poisson_weight *= total / goals
        next_states: dict[tuple[int, bool], float] = {}

        for (margin, led), state_probability in states.items():
            target_margin = margin + 1
            target_led = led or target_margin > 0
            key = (target_margin, target_led)
            next_states[key] = next_states.get(key, 0.0) + state_probability * target_probability

            other_margin = margin - 1
            other_led = led or other_margin > 0
            key = (other_margin, other_led)
            next_states[key] = next_states.get(key, 0.0) + state_probability * (1.0 - target_probability)

        states = next_states
        failure_probability += poisson_weight * sum(
            state_probability
            for (margin, led), state_probability in states.items()
            if not led and margin != 0
        )

    return float(min(1.0, max(0.0, 1.0 - failure_probability)))


def _goal_range_probability(
    matrix: np.ndarray,
    low: int,
    high: int,
    team_scope: str | None = None,
) -> float:
    total = 0.0

    for home_goals in range(matrix.shape[0]):
        for away_goals in range(matrix.shape[1]):
            if team_scope == "home":
                value = home_goals
            elif team_scope == "away":
                value = away_goals
            else:
                value = home_goals + away_goals

            if low <= value <= high:
                total += float(matrix[home_goals, away_goals])

    return total


def _team_ever_leads_probability(target_rate: float, other_rate: float, max_goals: int = 18) -> float:
    """Probability a side is strictly ahead at some point in the match."""
    target = max(0.0, float(target_rate))
    other = max(0.0, float(other_rate))
    total = target + other

    if total <= 1e-9:
        return 0.0

    target_probability = target / total
    poisson_weight = math.exp(-total)
    no_lead_probability = poisson_weight
    states: dict[int, float] = {0: 1.0}

    for goals in range(1, max_goals + 1):
        poisson_weight *= total / goals
        next_states: dict[int, float] = {}

        for margin, state_probability in states.items():
            target_margin = margin + 1
            if target_margin <= 0:
                next_states[target_margin] = next_states.get(target_margin, 0.0) + state_probability * target_probability

            other_margin = margin - 1
            next_states[other_margin] = next_states.get(other_margin, 0.0) + state_probability * (1.0 - target_probability)

        states = next_states
        no_lead_probability += poisson_weight * sum(states.values())

    return float(min(1.0, max(0.0, 1.0 - no_lead_probability)))


def _streak_yes_probability(target_rate: float, other_rate: float, streak: int = 3, max_goals: int = 18) -> float:
    """Probability a team scores ``streak`` consecutive goals in a match.

    Goals follow independent Poisson processes. Conditional on a total goal
    count, each goal belongs to the target side with probability proportional
    to its scoring rate; a small DP tracks sequences without a run of length
    ``streak`` and the Poisson weights sum over all possible match totals.
    """
    target = max(0.0, float(target_rate))
    other = max(0.0, float(other_rate))
    total = target + other

    if total <= 1e-9 or streak < 1:
        return 0.0

    probability_target = target / total
    dp = [1.0] + [0.0] * (streak - 1)
    poisson_weight = math.exp(-total)
    no_streak_probability = 0.0

    for goals in range(max_goals + 1):
        if goals > 0:
            poisson_weight *= total / goals

        no_streak_probability += poisson_weight * sum(dp)
        next_dp = [0.0] * streak
        next_dp[0] = sum(dp) * (1.0 - probability_target)

        for run_length in range(streak - 1):
            next_dp[run_length + 1] += dp[run_length] * probability_target

        dp = next_dp

    return float(min(1.0, max(0.0, 1.0 - no_streak_probability)))


def _any_streak_yes_probability(
    home_rate: float,
    away_rate: float,
    streak: int = 3,
    max_goals: int = 18,
) -> float:
    """Probability either side scores ``streak`` consecutive goals in a match."""
    home = max(0.0, float(home_rate))
    away = max(0.0, float(away_rate))
    total = home + away

    if total <= 1e-9 or streak <= 0:
        return 0.0

    if streak == 1:
        return 1.0

    home_probability = home / total
    away_probability = away / total
    poisson_weight = math.exp(-total)
    no_streak_probability = poisson_weight
    states: dict[tuple[str, int], float] = {}

    for goals in range(1, max_goals + 1):
        poisson_weight *= total / goals
        next_states: dict[tuple[str, int], float] = {}

        if not states:
            next_states[("home", 1)] = home_probability
            next_states[("away", 1)] = away_probability
        else:
            for (side, run), state_probability in states.items():
                if side == "home":
                    if run + 1 < streak:
                        key = ("home", run + 1)
                        next_states[key] = next_states.get(key, 0.0) + state_probability * home_probability

                    key = ("away", 1)
                    next_states[key] = next_states.get(key, 0.0) + state_probability * away_probability
                else:
                    if run + 1 < streak:
                        key = ("away", run + 1)
                        next_states[key] = next_states.get(key, 0.0) + state_probability * away_probability

                    key = ("home", 1)
                    next_states[key] = next_states.get(key, 0.0) + state_probability * home_probability

        states = next_states
        no_streak_probability += poisson_weight * sum(states.values())

    return float(min(1.0, max(0.0, 1.0 - no_streak_probability)))
