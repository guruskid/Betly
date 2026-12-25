from __future__ import annotations

import math
import re
from dataclasses import dataclass

import numpy as np

from app.schemas import FixtureFeatures, TeamFeatures
from app.sports import normalize_sport


@dataclass(frozen=True)
class StatisticalBaseline:
    model_name: str
    expected_home: float
    expected_away: float
    probabilities: np.ndarray
    notes: str


def _per_match(total: float, matches: int, fallback: float) -> float:
    return total / matches if matches > 0 else fallback


def _reliability(matches: int) -> float:
    return min(1.0, max(0.0, matches / 8.0))


def _team_strength(team: TeamFeatures, venue_win_rate: float | None = None) -> float:
    matches = int(team.matches or 0)
    if matches <= 0:
        return 0.5
    win_rate = team.wins / matches
    recent = float(team.recent_points_per_game) / 3.0 if team.recent_points_per_game is not None else win_rate
    venue = venue_win_rate if venue_win_rate is not None else win_rate
    raw = 0.55 * win_rate + 0.35 * recent + 0.10 * venue
    return 0.5 + (raw - 0.5) * _reliability(matches)


def _normal_cdf(z: float) -> float:
    return 0.5 * (1.0 + math.erf(z / math.sqrt(2.0)))


def _expected_scores(features: FixtureFeatures, draw_allowed: bool, sport: str = "football") -> tuple[float, float]:
    home, away, league = features.home, features.away, features.league
    defaults = {
        "football": (1.62, 1.32),
        "basketball": (106.0, 101.0),
        "tennis": (1.0, 1.0),
        "table_tennis": (2.4, 2.0),
        "rugby": (23.0, 20.0),
        "ice_hockey": (3.0, 2.8),
        "cricket": (150.0, 145.0),
    }
    average_home, average_away = defaults.get(sport, (1.62, 1.32))
    if league.avg_home_goals > 0:
        average_home = float(league.avg_home_goals)
    if league.avg_away_goals > 0:
        average_away = float(league.avg_away_goals)
    # A basketball fixture carrying football-sized defaults (or a missing
    # league sample) must not produce a 3-point game forecast.
    if sport == "basketball" and average_home + average_away < 40:
        average_home, average_away = defaults["basketball"]
    if sport == "rugby" and average_home + average_away < 10:
        average_home, average_away = defaults["rugby"]
    if sport == "ice_hockey" and average_home + average_away > 20:
        average_home, average_away = defaults["ice_hockey"]
    if sport == "cricket" and average_home + average_away < 30:
        average_home, average_away = defaults["cricket"]
    home_attack = _per_match(home.goals_for, home.matches, average_home) / max(average_home, 1e-3)
    away_attack = _per_match(away.goals_for, away.matches, average_away) / max(average_away, 1e-3)
    home_defence = _per_match(home.goals_against, home.matches, average_away) / max(average_away, 1e-3)
    away_defence = _per_match(away.goals_against, away.matches, average_home) / max(average_home, 1e-3)
    home_reliability = _reliability(home.matches)
    away_reliability = _reliability(away.matches)

    home_attack = 1.0 + (np.clip(home_attack, 0.4, 2.2) - 1.0) * home_reliability
    away_attack = 1.0 + (np.clip(away_attack, 0.4, 2.2) - 1.0) * away_reliability
    home_defence = 1.0 + (np.clip(home_defence, 0.4, 2.2) - 1.0) * home_reliability
    away_defence = 1.0 + (np.clip(away_defence, 0.4, 2.2) - 1.0) * away_reliability

    expected_home = average_home * home_attack * away_defence
    expected_away = average_away * away_attack * home_defence

    if draw_allowed:
        # Rugby/cricket scoring distributions have a wider spread than goals.
        expected_home = float(np.clip(expected_home, 0.2, 400.0))
        expected_away = float(np.clip(expected_away, 0.2, 400.0))
    else:
        expected_home = float(np.clip(expected_home, 0.1, 300.0))
        expected_away = float(np.clip(expected_away, 0.1, 300.0))
    return expected_home, expected_away


def _ice_hockey_distribution(features: FixtureFeatures):
    """Regulation score matrix, three-way regulation probabilities and the
    two-way winner including overtime/shootout resolution."""
    from app.mathmodel import score_matrix

    expected_home, expected_away = _expected_scores(features, draw_allowed=False, sport="ice_hockey")
    home_goalie = _team_strength(features.home, features.home.home_win_rate)
    away_goalie = _team_strength(features.away, features.away.away_win_rate)
    goalie_shift = float(np.clip(0.35 * (home_goalie - away_goalie), -0.4, 0.4))
    expected_home = max(0.2, expected_home + goalie_shift)
    expected_away = max(0.2, expected_away - goalie_shift)

    matrix = score_matrix(expected_home, expected_away, maximum=10, rho=0.0)
    home_regulation = float(np.tril(matrix, -1).sum())
    draw_regulation = float(np.trace(matrix))
    away_regulation = float(np.triu(matrix, 1).sum())
    regulation_total = home_regulation + draw_regulation + away_regulation
    if regulation_total > 0:
        home_regulation /= regulation_total
        draw_regulation /= regulation_total
        away_regulation /= regulation_total

    # Overtime/shootout is close to a coin flip with a small edge to the
    # stronger side. A regulation draw is split between the two sides.
    home_overtime_share = float(np.clip(0.5 + 0.08 * (expected_home - expected_away), 0.35, 0.65))
    home_final = home_regulation + draw_regulation * home_overtime_share
    away_final = away_regulation + draw_regulation * (1.0 - home_overtime_share)
    final_total = home_final + away_final
    if final_total > 0:
        home_final /= final_total
        away_final /= final_total

    return (
        expected_home,
        expected_away,
        matrix,
        (home_regulation, draw_regulation, away_regulation),
        (home_final, away_final),
    )


def ice_hockey_market_predictions(features: FixtureFeatures, quality: float) -> list:
    """Derived hockey markets from the regulation score distribution."""
    from app.mathmodel import confidence_for, poisson_pmf
    from app.schemas import MarketPrediction, OutcomePrediction
    from app.sports import get_market

    expected_home, expected_away, _, regulation, _ = _ice_hockey_distribution(features)
    home_regulation, draw_regulation, away_regulation = regulation

    double_chance_spec = get_market("ice_hockey", "double_chance")
    double_chance_values = (
        ("home_or_draw", "Home or Draw", home_regulation + draw_regulation),
        ("home_or_away", "Home or Away", home_regulation + away_regulation),
        ("draw_or_away", "Draw or Away", draw_regulation + away_regulation),
    )
    double_chance_outcomes = []
    for code, label, probability in double_chance_values:
        percentage = round(min(99.9, max(0.1, probability * 100.0)), 2)
        double_chance_outcomes.append(
            OutcomePrediction(
                code=code,
                label=label,
                probability=percentage,
                confidence=confidence_for(percentage, 3, quality),
                explanation=(
                    f"{label} covers two of the three regulation-time outcomes; "
                    f"the regulation score distribution gives it {percentage:.1f}%."
                ),
            )
        )

    markets = [
        MarketPrediction(
            code=double_chance_spec.code,
            name=double_chance_spec.name,
            category=double_chance_spec.category,
            outcomes=double_chance_outcomes,
        )
    ]

    for code, name, expected, label in (
        ("home_team_goals", "Home Team Total Goals", expected_home, "Home"),
        ("away_team_goals", "Away Team Total Goals", expected_away, "Away"),
    ):
        expected = max(0.1, float(expected))
        line = float(math.floor(expected)) + 0.5
        pmf = poisson_pmf(expected, 15)
        over = float(sum(pmf[int(math.floor(line)) + 1:])) * 100.0
        over = round(min(99.9, max(0.1, over)), 2)
        under = round(100.0 - over, 2)
        residual_std = round(math.sqrt(expected), 4)
        outcomes = [
            OutcomePrediction(
                code="over",
                label=f"Over {line:g}",
                probability=over,
                confidence=confidence_for(over, 2, quality),
                explanation=(
                    f"Projected {label.lower()} goals {expected:.2f} around line {line:g} "
                    f"from the hockey scoring distribution."
                ),
                line=line,
                predicted_value=round(expected, 4),
                residual_std=residual_std,
            ),
            OutcomePrediction(
                code="under",
                label=f"Under {line:g}",
                probability=under,
                confidence=confidence_for(under, 2, quality),
                explanation=(
                    f"Projected {label.lower()} goals {expected:.2f} around line {line:g} "
                    f"from the hockey scoring distribution."
                ),
                line=line,
                predicted_value=round(expected, 4),
                residual_std=residual_std,
            ),
        ]
        markets.append(
            MarketPrediction(
                code=code,
                name=name,
                category="team_totals",
                outcomes=outcomes,
            )
        )

    return markets


def _tennis_context_text(features: FixtureFeatures) -> str:
    parts = [
        features.fixture.league or "",
        getattr(features.fixture, "round", "") or "",
        getattr(features.fixture, "tournament", "") or "",
    ]

    return " ".join(str(part) for part in parts if part).lower()


def tennis_best_of(features: FixtureFeatures) -> int:
    """Grand Slam men's singles are best-of-five; everything else is best-of-three."""
    text = _tennis_context_text(features)
    women = any(token in text for token in ("women", "wta", "ladies")) or bool(re.search(r"\bw\d{2}\b", text))
    grand_slam = any(
        token in text
        for token in ("australian open", "roland garros", "french open", "wimbledon", "us open", "grand slam")
    )

    if not women and grand_slam and ("men" in text or "atp" in text or "grand slam" in text):
        return 5

    return 3


def _tennis_base_hold(features: FixtureFeatures) -> float:
    text = _tennis_context_text(features)
    women = any(token in text for token in ("women", "wta", "ladies")) or bool(re.search(r"\bw\d{2}\b", text))

    return 0.64 if women else 0.78


def _tennis_set_distribution(home_hold: float, away_hold: float) -> dict[tuple[str, int, int], float]:
    """Distribution of a tennis set from service-game hold probabilities.

    Games alternate service; a 6-6 set is settled by a tiebreak. The result
    includes the exact set score, which lets the match model derive totals,
    handicaps and set-score probabilities without extra provider data.
    """
    home_hold = float(np.clip(home_hold, 0.05, 0.98))
    away_hold = float(np.clip(away_hold, 0.05, 0.98))
    tiebreak_home = float(np.clip(0.5 + 0.20 * (home_hold - away_hold), 0.35, 0.65))

    current: dict[tuple[int, int], float] = {(0, 0): 1.0}
    terminal: dict[tuple[int, int], float] = {}

    for _ in range(0, 14):
        next_states: dict[tuple[int, int], float] = {}

        for (home_games, away_games), probability in current.items():
            if home_games == 6 and away_games == 6:
                terminal[(7, 6)] = terminal.get((7, 6), 0.0) + probability * tiebreak_home
                terminal[(6, 7)] = terminal.get((6, 7), 0.0) + probability * (1.0 - tiebreak_home)
                continue

            if (home_games >= 6 and home_games - away_games >= 2) or (
                away_games >= 6 and away_games - home_games >= 2
            ):
                terminal[(home_games, away_games)] = terminal.get((home_games, away_games), 0.0) + probability
                continue

            home_serves = ((home_games + away_games) % 2) == 0
            home_game_probability = home_hold if home_serves else (1.0 - away_hold)
            next_states[(home_games + 1, away_games)] = (
                next_states.get((home_games + 1, away_games), 0.0) + probability * home_game_probability
            )
            next_states[(home_games, away_games + 1)] = (
                next_states.get((home_games, away_games + 1), 0.0) + probability * (1.0 - home_game_probability)
            )

        current = next_states

        if not current:
            break

    distribution: dict[tuple[str, int, int], float] = {}

    for (home_games, away_games), probability in terminal.items():
        winner = "home" if home_games > away_games else "away"
        key = (winner, home_games, away_games)
        distribution[key] = distribution.get(key, 0.0) + probability

    total = sum(distribution.values())
    if total > 0:
        distribution = {key: value / total for key, value in distribution.items()}

    return distribution


def _tennis_best_of_win_probability(set_probability: float, best_of: int) -> float:
    s = float(np.clip(set_probability, 0.0, 1.0))
    if best_of >= 5:
        return s**3 * (1.0 + 3.0 * (1.0 - s) + 6.0 * (1.0 - s) ** 2)
    return s**2 * (3.0 - 2.0 * s)


def _tennis_calibrated_holds(
    target_home_probability: float,
    base_hold: float,
    best_of: int,
) -> tuple[float, float]:
    """Find service hold rates whose match probability matches the 1X2 model."""
    target = float(np.clip(target_home_probability, 0.02, 0.98))
    low, high = -0.35, 0.35

    for _ in range(26):
        middle = (low + high) / 2.0
        home_hold = float(np.clip(base_hold + middle, 0.30, 0.97))
        away_hold = float(np.clip(base_hold - middle, 0.30, 0.97))
        set_probability = sum(
            probability
            for (winner, _, _), probability in _tennis_set_distribution(home_hold, away_hold).items()
            if winner == "home"
        )
        match_probability = _tennis_best_of_win_probability(set_probability, best_of)

        if match_probability < target:
            low = middle
        else:
            high = middle

    middle = (low + high) / 2.0

    return (
        float(np.clip(base_hold + middle, 0.30, 0.97)),
        float(np.clip(base_hold - middle, 0.30, 0.97)),
    )


def _tennis_match_distribution(home_hold: float, away_hold: float, best_of: int) -> dict[str, object]:
    set_distribution = _tennis_set_distribution(home_hold, away_hold)
    set_outcomes: dict[tuple[str, int, int], float] = {}

    for (winner, home_games, away_games), probability in set_distribution.items():
        key = (winner, home_games + away_games, home_games - away_games)
        set_outcomes[key] = set_outcomes.get(key, 0.0) + probability

    target = best_of // 2 + 1
    states: dict[tuple[int, int], dict[tuple[int, int], float]] = {(0, 0): {(0, 0): 1.0}}
    terminals: list[tuple[int, int, dict[tuple[int, int], float]]] = []

    for _ in range(best_of):
        next_states: dict[tuple[int, int], dict[tuple[int, int], float]] = {}

        for (sets_home, sets_away), game_distribution in states.items():
            for (winner, set_games, set_margin), set_probability in set_outcomes.items():
                new_sets_home = sets_home + (1 if winner == "home" else 0)
                new_sets_away = sets_away + (1 if winner == "away" else 0)
                new_distribution: dict[tuple[int, int], float] = {}

                for (total_games, margin), probability in game_distribution.items():
                    key = (total_games + set_games, margin + set_margin)
                    new_distribution[key] = new_distribution.get(key, 0.0) + probability * set_probability

                if new_sets_home == target or new_sets_away == target:
                    terminals.append((new_sets_home, new_sets_away, new_distribution))
                else:
                    bucket = next_states.setdefault((new_sets_home, new_sets_away), {})
                    for key, probability in new_distribution.items():
                        bucket[key] = bucket.get(key, 0.0) + probability

        states = next_states

        if not states:
            break

    correct_scores: dict[tuple[int, int], float] = {}
    total_sets: dict[int, float] = {}
    total_games: dict[int, float] = {}
    game_margin: dict[int, float] = {}
    set_margin: dict[int, float] = {}
    home_win_probability = 0.0

    for sets_home, sets_away, distribution in terminals:
        state_probability = sum(distribution.values())
        correct_scores[(sets_home, sets_away)] = correct_scores.get((sets_home, sets_away), 0.0) + state_probability
        total_sets[sets_home + sets_away] = total_sets.get(sets_home + sets_away, 0.0) + state_probability
        set_margin[sets_home - sets_away] = set_margin.get(sets_home - sets_away, 0.0) + state_probability

        if sets_home > sets_away:
            home_win_probability += state_probability

        for (games, margin), probability in distribution.items():
            total_games[games] = total_games.get(games, 0.0) + probability
            game_margin[margin] = game_margin.get(margin, 0.0) + probability

    return {
        "correct_scores": correct_scores,
        "total_sets": total_sets,
        "total_games": total_games,
        "game_margin": game_margin,
        "set_margin": set_margin,
        "home_win_probability": home_win_probability,
    }


def _distribution_mean_std(distribution: dict[int, float], fallback_std: float) -> tuple[float, float]:
    total = sum(distribution.values())
    if total <= 0:
        return 0.0, fallback_std

    mean = sum(value * probability for value, probability in distribution.items()) / total
    variance = sum(((value - mean) ** 2) * probability for value, probability in distribution.items()) / total

    return mean, max(fallback_std, math.sqrt(max(0.0, variance)))


def tennis_market_predictions(
    features: FixtureFeatures,
    quality: float,
    home_probability: float | None = None,
) -> list:
    """Derived tennis markets from a calibrated point/game/set scoring model."""
    from app.mathmodel import _fix_rounding, confidence_for, percentage_list
    from app.schemas import MarketPrediction, OutcomePrediction
    from app.sports import get_market

    target = 0.5 if home_probability is None else float(home_probability)
    best_of = tennis_best_of(features)
    base_hold = _tennis_base_hold(features)
    home_hold, away_hold = _tennis_calibrated_holds(target, base_hold, best_of)
    set_distribution = _tennis_set_distribution(home_hold, away_hold)
    set_home_probability = sum(
        probability
        for (winner, _, _), probability in set_distribution.items()
        if winner == "home"
    )
    match = _tennis_match_distribution(home_hold, away_hold, best_of)
    markets: list[MarketPrediction] = []

    set_winner_spec = get_market("tennis", "set_winner")
    first_set_home = round(min(99.9, max(0.1, set_home_probability * 100.0)), 2)
    first_set_away = round(100.0 - first_set_home, 2)
    set_outcomes = [
        OutcomePrediction(
            code="home",
            label="Home",
            probability=first_set_home,
            confidence=confidence_for(first_set_home, 2, quality),
            explanation=(
                f"First-set win probability from the calibrated service-game model "
                f"(home hold {home_hold * 100:.1f}%, away hold {away_hold * 100:.1f}%)."
            ),
        ),
        OutcomePrediction(
            code="away",
            label="Away",
            probability=first_set_away,
            confidence=confidence_for(first_set_away, 2, quality),
            explanation=(
                f"First-set win probability from the calibrated service-game model "
                f"(home hold {home_hold * 100:.1f}%, away hold {away_hold * 100:.1f}%)."
            ),
        ),
    ]
    markets.append(
        MarketPrediction(
            code=set_winner_spec.code,
            name=set_winner_spec.name,
            category=set_winner_spec.category,
            outcomes=set_outcomes,
        )
    )

    correct_scores: dict[tuple[int, int], float] = match["correct_scores"]  # type: ignore[assignment]
    ordered_scores = sorted(correct_scores.items(), key=lambda item: (-item[1], -item[0][0], item[0][1]))
    score_percentages = _fix_rounding(percentage_list([probability * 100.0 for _, probability in ordered_scores]))
    correct_score_spec = get_market("tennis", "correct_score")
    score_outcomes = [
        OutcomePrediction(
            code=f"{sets_home}_{sets_away}",
            label=f"{sets_home}-{sets_away}",
            probability=round(min(99.9, max(0.1, percentage)), 2),
            confidence=confidence_for(percentage, len(ordered_scores), quality),
            explanation=(
                f"Exact set-score probability from the calibrated best-of-{best_of} tennis scoring model."
            ),
        )
        for ((sets_home, sets_away), _), percentage in zip(ordered_scores, score_percentages, strict=True)
    ]
    markets.append(
        MarketPrediction(
            code=correct_score_spec.code,
            name=correct_score_spec.name,
            category=correct_score_spec.category,
            outcomes=score_outcomes,
        )
    )

    total_sets_distribution: dict[int, float] = match["total_sets"]  # type: ignore[assignment]
    total_sets_mean, total_sets_std = _distribution_mean_std(total_sets_distribution, 0.35)
    total_sets_line = float(math.floor(total_sets_mean)) + 0.5
    total_sets_over = sum(
        probability for value, probability in total_sets_distribution.items() if value > total_sets_line
    ) * 100.0
    total_sets_over = round(min(99.9, max(0.1, total_sets_over)), 2)
    total_sets_spec = get_market("tennis", "total_sets")
    markets.append(
        MarketPrediction(
            code=total_sets_spec.code,
            name=total_sets_spec.name,
            category=total_sets_spec.category,
            outcomes=[
                OutcomePrediction(
                    code="over",
                    label=f"Over {total_sets_line:g}",
                    probability=total_sets_over,
                    confidence=confidence_for(total_sets_over, 2, quality),
                    explanation=(
                        f"Projected total sets {total_sets_mean:.2f} around line {total_sets_line:g} "
                        f"from the best-of-{best_of} tennis set model."
                    ),
                    line=total_sets_line,
                    predicted_value=round(total_sets_mean, 4),
                    residual_std=round(total_sets_std, 4),
                ),
                OutcomePrediction(
                    code="under",
                    label=f"Under {total_sets_line:g}",
                    probability=round(100.0 - total_sets_over, 2),
                    confidence=confidence_for(round(100.0 - total_sets_over, 2), 2, quality),
                    explanation=(
                        f"Projected total sets {total_sets_mean:.2f} around line {total_sets_line:g} "
                        f"from the best-of-{best_of} tennis set model."
                    ),
                    line=total_sets_line,
                    predicted_value=round(total_sets_mean, 4),
                    residual_std=round(total_sets_std, 4),
                ),
            ],
        )
    )

    total_games_distribution: dict[int, float] = match["total_games"]  # type: ignore[assignment]
    total_games_mean, total_games_std = _distribution_mean_std(total_games_distribution, 2.0)
    total_games_line = float(math.floor(total_games_mean)) + 0.5
    total_games_over = sum(
        probability for value, probability in total_games_distribution.items() if value > total_games_line
    ) * 100.0
    total_games_over = round(min(99.9, max(0.1, total_games_over)), 2)
    total_games_spec = get_market("tennis", "total_games")
    markets.append(
        MarketPrediction(
            code=total_games_spec.code,
            name=total_games_spec.name,
            category=total_games_spec.category,
            outcomes=[
                OutcomePrediction(
                    code="over",
                    label=f"Over {total_games_line:g}",
                    probability=total_games_over,
                    confidence=confidence_for(total_games_over, 2, quality),
                    explanation=(
                        f"Projected total games {total_games_mean:.1f} around line {total_games_line:g} "
                        f"from service holds and set-score simulation."
                    ),
                    line=total_games_line,
                    predicted_value=round(total_games_mean, 4),
                    residual_std=round(total_games_std, 4),
                ),
                OutcomePrediction(
                    code="under",
                    label=f"Under {total_games_line:g}",
                    probability=round(100.0 - total_games_over, 2),
                    confidence=confidence_for(round(100.0 - total_games_over, 2), 2, quality),
                    explanation=(
                        f"Projected total games {total_games_mean:.1f} around line {total_games_line:g} "
                        f"from service holds and set-score simulation."
                    ),
                    line=total_games_line,
                    predicted_value=round(total_games_mean, 4),
                    residual_std=round(total_games_std, 4),
                ),
            ],
        )
    )

    game_margin_distribution: dict[int, float] = match["game_margin"]  # type: ignore[assignment]
    game_margin_mean, game_margin_std = _distribution_mean_std(game_margin_distribution, 2.0)
    game_handicap_line = float(math.floor(game_margin_mean)) + 0.5
    home_covers = sum(
        probability for margin, probability in game_margin_distribution.items() if margin > game_handicap_line
    ) * 100.0
    home_covers = round(min(99.9, max(0.1, home_covers)), 2)
    away_covers = round(100.0 - home_covers, 2)
    home_label, away_label = spread_labels(game_handicap_line)
    game_handicap_spec = get_market("tennis", "game_handicap")
    markets.append(
        MarketPrediction(
            code=game_handicap_spec.code,
            name=game_handicap_spec.name,
            category=game_handicap_spec.category,
            outcomes=[
                OutcomePrediction(
                    code="home",
                    label=home_label,
                    probability=home_covers,
                    confidence=confidence_for(home_covers, 2, quality),
                    explanation=(
                        f"Projected home game margin {game_margin_mean:+.1f} around line {game_handicap_line:g}; "
                        f"home covers {home_covers:.1f}% of the simulated game-margin distribution."
                    ),
                    line=game_handicap_line,
                    predicted_value=round(game_margin_mean, 4),
                    residual_std=round(game_margin_std, 4),
                ),
                OutcomePrediction(
                    code="away",
                    label=away_label,
                    probability=away_covers,
                    confidence=confidence_for(away_covers, 2, quality),
                    explanation=(
                        f"Projected home game margin {game_margin_mean:+.1f} around line {game_handicap_line:g}; "
                        f"away covers {away_covers:.1f}% of the simulated game-margin distribution."
                    ),
                    line=game_handicap_line,
                    predicted_value=round(game_margin_mean, 4),
                    residual_std=round(game_margin_std, 4),
                ),
            ],
        )
    )

    return markets


def rugby_market_predictions(
    features: FixtureFeatures,
    quality: float,
    match_probabilities: list[float] | None = None,
) -> list:
    """Derived rugby markets from the scoring-margin distribution."""
    from app.mathmodel import confidence_for
    from app.schemas import MarketPrediction, OutcomePrediction
    from app.sports import get_market

    expected_home, expected_away = _expected_scores(features, draw_allowed=True, sport="rugby")
    total_mean = max(1.0, float(expected_home + expected_away))
    margin_mean = float(expected_home - expected_away) + 3.0
    sigma_margin = max(9.0, 0.32 * math.sqrt(max(1.0, total_mean)) + 8.0)

    if match_probabilities is not None and len(match_probabilities) >= 3:
        probabilities = np.asarray(match_probabilities[:3], dtype=float)
        probabilities = np.clip(probabilities, 1e-6, 1.0)
        probabilities = probabilities / probabilities.sum()
    else:
        home_win = 1.0 - _normal_cdf((2.5 - margin_mean) / sigma_margin)
        away_win = _normal_cdf((-2.5 - margin_mean) / sigma_margin)
        draw = max(0.02, 1.0 - home_win - away_win)
        probabilities = np.asarray([home_win, draw, away_win], dtype=float)
        probabilities = probabilities / probabilities.sum()

    home_probability, draw_probability, away_probability = [float(value) for value in probabilities]
    markets: list[MarketPrediction] = []

    double_chance_spec = get_market("rugby", "double_chance")
    double_chance_values = (
        ("home_or_draw", "Home or Draw", home_probability + draw_probability),
        ("home_or_away", "Home or Away", home_probability + away_probability),
        ("draw_or_away", "Draw or Away", draw_probability + away_probability),
    )
    double_chance_outcomes = []
    for code, label, probability in double_chance_values:
        percentage = round(min(99.9, max(0.1, probability * 100.0)), 2)
        double_chance_outcomes.append(
            OutcomePrediction(
                code=code,
                label=label,
                probability=percentage,
                confidence=confidence_for(percentage, 3, quality),
                explanation=(
                    f"{label} covers two of the three full-time outcomes; "
                    f"model probability {percentage:.1f}%."
                ),
            )
        )
    markets.append(
        MarketPrediction(
            code=double_chance_spec.code,
            name=double_chance_spec.name,
            category=double_chance_spec.category,
            outcomes=double_chance_outcomes,
        )
    )

    draw_no_bet_spec = get_market("rugby", "draw_no_bet")
    decisive = home_probability + away_probability
    home_dnb = (home_probability / decisive * 100.0) if decisive > 0 else 50.0
    home_dnb = round(min(99.9, max(0.1, home_dnb)), 2)
    away_dnb = round(100.0 - home_dnb, 2)
    markets.append(
        MarketPrediction(
            code=draw_no_bet_spec.code,
            name=draw_no_bet_spec.name,
            category=draw_no_bet_spec.category,
            outcomes=[
                OutcomePrediction(
                    code="home_dnb",
                    label="Home (Draw No Bet)",
                    probability=home_dnb,
                    confidence=confidence_for(home_dnb, 2, quality),
                    explanation=f"Draw removed from settlement; home probability {home_dnb:.1f}%.",
                ),
                OutcomePrediction(
                    code="away_dnb",
                    label="Away (Draw No Bet)",
                    probability=away_dnb,
                    confidence=confidence_for(away_dnb, 2, quality),
                    explanation=f"Draw removed from settlement; away probability {away_dnb:.1f}%.",
                ),
            ],
        )
    )

    handicap_spec = get_market("rugby", "handicap")
    handicap_line = float(math.floor(margin_mean)) + 0.5
    home_covers = _normal_cdf((margin_mean - handicap_line) / sigma_margin) * 100.0
    home_covers = round(min(99.9, max(0.1, home_covers)), 2)
    away_covers = round(100.0 - home_covers, 2)
    home_label, away_label = spread_labels(handicap_line)
    markets.append(
        MarketPrediction(
            code=handicap_spec.code,
            name=handicap_spec.name,
            category=handicap_spec.category,
            outcomes=[
                OutcomePrediction(
                    code="home",
                    label=home_label,
                    probability=home_covers,
                    confidence=confidence_for(home_covers, 2, quality),
                    explanation=(
                        f"Projected home margin {margin_mean:+.1f} around handicap {handicap_line:g} "
                        f"with scoring-margin spread {sigma_margin:.1f}."
                    ),
                    line=handicap_line,
                    predicted_value=round(margin_mean, 4),
                    residual_std=round(sigma_margin, 4),
                ),
                OutcomePrediction(
                    code="away",
                    label=away_label,
                    probability=away_covers,
                    confidence=confidence_for(away_covers, 2, quality),
                    explanation=(
                        f"Projected home margin {margin_mean:+.1f} around handicap {handicap_line:g} "
                        f"with scoring-margin spread {sigma_margin:.1f}."
                    ),
                    line=handicap_line,
                    predicted_value=round(margin_mean, 4),
                    residual_std=round(sigma_margin, 4),
                ),
            ],
        )
    )

    total_points_spec = get_market("rugby", "total_points")
    sigma_total = max(7.0, 0.22 * total_mean + 3.0)
    total_line = float(math.floor(total_mean)) + 0.5
    total_over = _normal_cdf((total_mean - total_line) / sigma_total) * 100.0
    total_over = round(min(99.9, max(0.1, total_over)), 2)
    total_under = round(100.0 - total_over, 2)
    markets.append(
        MarketPrediction(
            code=total_points_spec.code,
            name=total_points_spec.name,
            category=total_points_spec.category,
            outcomes=[
                OutcomePrediction(
                    code="over",
                    label=f"Over {total_line:g}",
                    probability=total_over,
                    confidence=confidence_for(total_over, 2, quality),
                    explanation=(
                        f"Projected total points {total_mean:.1f} around line {total_line:g} "
                        f"from team scoring rates."
                    ),
                    line=total_line,
                    predicted_value=round(total_mean, 4),
                    residual_std=round(sigma_total, 4),
                ),
                OutcomePrediction(
                    code="under",
                    label=f"Under {total_line:g}",
                    probability=total_under,
                    confidence=confidence_for(total_under, 2, quality),
                    explanation=(
                        f"Projected total points {total_mean:.1f} around line {total_line:g} "
                        f"from team scoring rates."
                    ),
                    line=total_line,
                    predicted_value=round(total_mean, 4),
                    residual_std=round(sigma_total, 4),
                ),
            ],
        )
    )

    team_points_spec = get_market("rugby", "team_points")
    sigma_home = max(4.0, 0.25 * expected_home + 2.0)
    team_line = float(math.floor(expected_home)) + 0.5
    team_over = _normal_cdf((expected_home - team_line) / sigma_home) * 100.0
    team_over = round(min(99.9, max(0.1, team_over)), 2)
    team_under = round(100.0 - team_over, 2)
    markets.append(
        MarketPrediction(
            code=team_points_spec.code,
            name=team_points_spec.name,
            category=team_points_spec.category,
            outcomes=[
                OutcomePrediction(
                    code="over",
                    label=f"Over {team_line:g}",
                    probability=team_over,
                    confidence=confidence_for(team_over, 2, quality),
                    explanation=(
                        f"Home team projected at {expected_home:.1f} points around line {team_line:g} "
                        f"from recent scoring and opponent defence."
                    ),
                    line=team_line,
                    predicted_value=round(expected_home, 4),
                    residual_std=round(sigma_home, 4),
                ),
                OutcomePrediction(
                    code="under",
                    label=f"Under {team_line:g}",
                    probability=team_under,
                    confidence=confidence_for(team_under, 2, quality),
                    explanation=(
                        f"Home team projected at {expected_home:.1f} points around line {team_line:g} "
                        f"from recent scoring and opponent defence."
                    ),
                    line=team_line,
                    predicted_value=round(expected_home, 4),
                    residual_std=round(sigma_home, 4),
                ),
            ],
        )
    )

    return markets


def cricket_market_predictions(
    features: FixtureFeatures,
    quality: float,
    match_probabilities: list[float] | None = None,
) -> list:
    """Derived cricket markets from the innings run-rate distribution."""
    from app.mathmodel import confidence_for
    from app.schemas import MarketPrediction, OutcomePrediction
    from app.sports import get_market

    expected_home, expected_away = _expected_scores(features, draw_allowed=True, sport="cricket")
    total_mean = max(1.0, float(expected_home + expected_away))
    margin_mean = float(expected_home - expected_away) + 2.0
    sigma_margin = max(18.0, 0.22 * math.sqrt(max(1.0, total_mean)) + 16.0)

    if match_probabilities is not None and len(match_probabilities) >= 3:
        probabilities = np.asarray(match_probabilities[:3], dtype=float)
        probabilities = np.clip(probabilities, 1e-6, 1.0)
        probabilities = probabilities / probabilities.sum()
    else:
        home_win = 1.0 - _normal_cdf((4.0 - margin_mean) / sigma_margin)
        away_win = _normal_cdf((-4.0 - margin_mean) / sigma_margin)
        draw = max(0.02, 1.0 - home_win - away_win)
        probabilities = np.asarray([home_win, draw, away_win], dtype=float)
        probabilities = probabilities / probabilities.sum()

    home_probability, draw_probability, away_probability = [float(value) for value in probabilities]
    markets: list[MarketPrediction] = []

    double_chance_spec = get_market("cricket", "double_chance")
    double_chance_values = (
        ("home_or_draw", "Home or Draw", home_probability + draw_probability),
        ("home_or_away", "Home or Away", home_probability + away_probability),
        ("draw_or_away", "Draw or Away", draw_probability + away_probability),
    )
    double_chance_outcomes = []
    for code, label, probability in double_chance_values:
        percentage = round(min(99.9, max(0.1, probability * 100.0)), 2)
        double_chance_outcomes.append(
            OutcomePrediction(
                code=code,
                label=label,
                probability=percentage,
                confidence=confidence_for(percentage, 3, quality),
                explanation=f"{label} covers two of the three full-time outcomes; model probability {percentage:.1f}%.",
            )
        )
    markets.append(
        MarketPrediction(
            code=double_chance_spec.code,
            name=double_chance_spec.name,
            category=double_chance_spec.category,
            outcomes=double_chance_outcomes,
        )
    )

    draw_no_bet_spec = get_market("cricket", "draw_no_bet")
    decisive = home_probability + away_probability
    home_dnb = (home_probability / decisive * 100.0) if decisive > 0 else 50.0
    home_dnb = round(min(99.9, max(0.1, home_dnb)), 2)
    away_dnb = round(100.0 - home_dnb, 2)
    markets.append(
        MarketPrediction(
            code=draw_no_bet_spec.code,
            name=draw_no_bet_spec.name,
            category=draw_no_bet_spec.category,
            outcomes=[
                OutcomePrediction(
                    code="home_dnb",
                    label="Home (Draw No Bet)",
                    probability=home_dnb,
                    confidence=confidence_for(home_dnb, 2, quality),
                    explanation=f"Draw/no-result removed from settlement; home probability {home_dnb:.1f}%.",
                ),
                OutcomePrediction(
                    code="away_dnb",
                    label="Away (Draw No Bet)",
                    probability=away_dnb,
                    confidence=confidence_for(away_dnb, 2, quality),
                    explanation=f"Draw/no-result removed from settlement; away probability {away_dnb:.1f}%.",
                ),
            ],
        )
    )

    handicap_spec = get_market("cricket", "handicap")
    handicap_line = float(math.floor(margin_mean)) + 0.5
    home_covers = _normal_cdf((margin_mean - handicap_line) / sigma_margin) * 100.0
    home_covers = round(min(99.9, max(0.1, home_covers)), 2)
    away_covers = round(100.0 - home_covers, 2)
    home_label, away_label = spread_labels(handicap_line)
    markets.append(
        MarketPrediction(
            code=handicap_spec.code,
            name=handicap_spec.name,
            category=handicap_spec.category,
            outcomes=[
                OutcomePrediction(
                    code="home",
                    label=home_label,
                    probability=home_covers,
                    confidence=confidence_for(home_covers, 2, quality),
                    explanation=(
                        f"Projected home run margin {margin_mean:+.1f} around handicap {handicap_line:g} "
                        f"with run-margin spread {sigma_margin:.1f}."
                    ),
                    line=handicap_line,
                    predicted_value=round(margin_mean, 4),
                    residual_std=round(sigma_margin, 4),
                ),
                OutcomePrediction(
                    code="away",
                    label=away_label,
                    probability=away_covers,
                    confidence=confidence_for(away_covers, 2, quality),
                    explanation=(
                        f"Projected home run margin {margin_mean:+.1f} around handicap {handicap_line:g} "
                        f"with run-margin spread {sigma_margin:.1f}."
                    ),
                    line=handicap_line,
                    predicted_value=round(margin_mean, 4),
                    residual_std=round(sigma_margin, 4),
                ),
            ],
        )
    )

    total_runs_spec = get_market("cricket", "total_runs")
    sigma_total = max(20.0, 0.16 * total_mean + 12.0)
    total_line = float(math.floor(total_mean)) + 0.5
    total_over = _normal_cdf((total_mean - total_line) / sigma_total) * 100.0
    total_over = round(min(99.9, max(0.1, total_over)), 2)
    total_under = round(100.0 - total_over, 2)
    markets.append(
        MarketPrediction(
            code=total_runs_spec.code,
            name=total_runs_spec.name,
            category=total_runs_spec.category,
            outcomes=[
                OutcomePrediction(
                    code="over",
                    label=f"Over {total_line:g}",
                    probability=total_over,
                    confidence=confidence_for(total_over, 2, quality),
                    explanation=(
                        f"Projected total runs {total_mean:.1f} around line {total_line:g} "
                        f"from team scoring rates and format variance."
                    ),
                    line=total_line,
                    predicted_value=round(total_mean, 4),
                    residual_std=round(sigma_total, 4),
                ),
                OutcomePrediction(
                    code="under",
                    label=f"Under {total_line:g}",
                    probability=total_under,
                    confidence=confidence_for(total_under, 2, quality),
                    explanation=(
                        f"Projected total runs {total_mean:.1f} around line {total_line:g} "
                        f"from team scoring rates and format variance."
                    ),
                    line=total_line,
                    predicted_value=round(total_mean, 4),
                    residual_std=round(sigma_total, 4),
                ),
            ],
        )
    )

    team_runs_spec = get_market("cricket", "team_runs")
    sigma_home = max(12.0, 0.20 * expected_home + 8.0)
    team_line = float(math.floor(expected_home)) + 0.5
    team_over = _normal_cdf((expected_home - team_line) / sigma_home) * 100.0
    team_over = round(min(99.9, max(0.1, team_over)), 2)
    team_under = round(100.0 - team_over, 2)
    markets.append(
        MarketPrediction(
            code=team_runs_spec.code,
            name=team_runs_spec.name,
            category=team_runs_spec.category,
            outcomes=[
                OutcomePrediction(
                    code="over",
                    label=f"Over {team_line:g}",
                    probability=team_over,
                    confidence=confidence_for(team_over, 2, quality),
                    explanation=(
                        f"Home team projected at {expected_home:.1f} runs around line {team_line:g} "
                        f"from recent scoring and opponent bowling rates."
                    ),
                    line=team_line,
                    predicted_value=round(expected_home, 4),
                    residual_std=round(sigma_home, 4),
                ),
                OutcomePrediction(
                    code="under",
                    label=f"Under {team_line:g}",
                    probability=team_under,
                    confidence=confidence_for(team_under, 2, quality),
                    explanation=(
                        f"Home team projected at {expected_home:.1f} runs around line {team_line:g} "
                        f"from recent scoring and opponent bowling rates."
                    ),
                    line=team_line,
                    predicted_value=round(expected_home, 4),
                    residual_std=round(sigma_home, 4),
                ),
            ],
        )
    )

    return markets


def statistical_baseline(features: FixtureFeatures, sport: str) -> StatisticalBaseline:
    """Sport-specific statistical prior used alongside ML models.

    Each sport uses a different structural assumption instead of one generic
    model: possession/pace margins for basketball, surface-adjusted strength
    for tennis, scoring distributions for rugby, goalie/goal distributions for
    ice hockey and innings run-rate distributions for cricket.
    """
    code = normalize_sport(sport)

    if code == "basketball":
        expected_home, expected_away = _expected_scores(features, draw_allowed=False, sport=code)
        # Home/away scoring averages are points; a basketball margin has a
        # possession-driven standard deviation of roughly 11-12 points.
        home_strength = _team_strength(features.home, features.home.home_win_rate)
        away_strength = _team_strength(features.away, features.away.away_win_rate)
        margin = (expected_home - expected_away) + 2.6 * (home_strength - away_strength) + 1.8
        home_probability = float(np.clip(_normal_cdf(margin / 11.5), 0.05, 0.95))
        return StatisticalBaseline(
            "possession_efficiency",
            expected_home,
            expected_away,
            np.asarray([home_probability, 1.0 - home_probability]),
            "Pace-adjusted scoring margin with a possession-driven normal distribution.",
        )

    if code == "tennis":
        home_strength = _team_strength(features.home, features.home.home_win_rate)
        away_strength = _team_strength(features.away, features.away.away_win_rate)
        recent_home = features.home.recent_points_per_game if features.home.recent_points_per_game is not None else 0.5
        recent_away = features.away.recent_points_per_game if features.away.recent_points_per_game is not None else 0.5
        # Tennis has no home advantage; strength is surface/form-relative and
        # mapped through a Bradley-Terry style logistic curve.
        logit = 3.4 * ((home_strength - away_strength) + 0.15 * (float(recent_home) - float(recent_away)))
        strength_probability = float(np.clip(1.0 / (1.0 + math.exp(-max(-8.0, min(8.0, logit)))), 0.03, 0.97))
        home_probability = strength_probability
        explanation = (
            f"Surface-adjusted player strength and recent-form logistic model over "
            f"{max(1, features.home.matches, features.away.matches)} samples."
        )
        market_home = features.market.home_probability
        market_away = features.market.away_probability
        if market_home is not None and market_away is not None:
            market_total = float(market_home) + float(market_away)
            if market_total > 0:
                market_probability = float(np.clip(float(market_home) / market_total, 0.03, 0.97))
                if features.home.matches <= 0 and features.away.matches <= 0:
                    home_probability = market_probability
                    explanation = (
                        "De-vigged tennis match-winner market prior; player match "
                        "history is unavailable at this tournament level."
                    )
                else:
                    home_probability = float(np.clip((0.7 * market_probability) + (0.3 * strength_probability), 0.03, 0.97))
                    explanation = (
                        "Blend of the de-vigged tennis match-winner market prior and "
                        "surface-adjusted player strength with recent form."
                    )
        matches_played = max(1, features.home.matches, features.away.matches)
        return StatisticalBaseline(
            "surface_adjusted_strength",
            1.0 + home_strength * 0.2,
            1.0 + away_strength * 0.2,
            np.asarray([home_probability, 1.0 - home_probability]),
            explanation if market_home is not None and market_away is not None else f"Surface-adjusted player strength and recent-form logistic model over {matches_played} samples.",
        )

    if code == "boxing":
        home_probability = features.market.home_probability
        away_probability = features.market.away_probability
        if home_probability is None or away_probability is None:
            home_probability, away_probability = 0.5, 0.5
        total = float(home_probability) + float(away_probability)
        if total <= 0:
            home_probability, away_probability = 0.5, 0.5
        else:
            home_probability = float(home_probability) / total
            away_probability = float(away_probability) / total
        home_probability = float(np.clip(home_probability, 0.03, 0.97))
        return StatisticalBaseline(
            "combat_market_prior",
            1.0 if home_probability >= 0.5 else 0.0,
            1.0 if home_probability < 0.5 else 0.0,
            np.asarray([home_probability, 1.0 - home_probability]),
            "De-vigged boxing market prior; historical combat results are not yet imported for an Elo/record model.",
        )

    if code == "darts":
        home_probability = features.market.home_probability
        away_probability = features.market.away_probability
        if home_probability is None or away_probability is None:
            home_probability, away_probability = 0.5, 0.5
        total = float(home_probability) + float(away_probability)
        if total <= 0:
            home_probability, away_probability = 0.5, 0.5
        else:
            home_probability = float(home_probability) / total
            away_probability = float(away_probability) / total
        home_probability = float(np.clip(home_probability, 0.03, 0.97))
        return StatisticalBaseline(
            "darts_market_prior",
            1.0 if home_probability >= 0.5 else 0.0,
            1.0 if home_probability < 0.5 else 0.0,
            np.asarray([home_probability, 1.0 - home_probability]),
            "De-vigged darts match-winner market prior; historical darts results are not yet imported.",
        )

    if code == "table_tennis":
        home_strength = _team_strength(features.home, features.home.home_win_rate)
        away_strength = _team_strength(features.away, features.away.away_win_rate)
        home_matches = max(1, int(features.home.rally_matches or 0))
        away_matches = max(1, int(features.away.rally_matches or 0))
        home_diff = 0.0
        away_diff = 0.0
        if features.home.rally_points_for is not None and features.home.rally_points_against is not None and features.home.rally_matches:
            home_diff = (float(features.home.rally_points_for) - float(features.home.rally_points_against)) / home_matches
        if features.away.rally_points_for is not None and features.away.rally_points_against is not None and features.away.rally_matches:
            away_diff = (float(features.away.rally_points_for) - float(features.away.rally_points_against)) / away_matches
        # Table tennis has no venue advantage in these neutral-venue events;
        # strength comes from win rate and rolling rally-point differential.
        logit = 2.6 * (home_strength - away_strength) + 0.045 * (home_diff - away_diff)
        home_probability = float(np.clip(1.0 / (1.0 + math.exp(-max(-8.0, min(8.0, logit)))), 0.03, 0.97))
        avg_home, avg_away = _expected_scores(features, draw_allowed=False, sport=code)
        return StatisticalBaseline(
            "rally_point_strength",
            avg_home,
            avg_away,
            np.asarray([home_probability, 1.0 - home_probability]),
            "Player win rate and rolling rally-point differential mapped through a two-way logistic curve.",
        )

    if code == "rugby":
        expected_home, expected_away = _expected_scores(features, draw_allowed=True, sport=code)
        margin = expected_home - expected_away + 3.0
        sigma = max(9.0, 0.32 * math.sqrt(max(1.0, expected_home + expected_away)) + 8.0)
        home_win = 1.0 - _normal_cdf((2.5 - margin) / sigma)
        away_win = _normal_cdf((-2.5 - margin) / sigma)
        draw = max(0.02, 1.0 - home_win - away_win)
        probabilities = np.asarray([home_win, draw, away_win], dtype=float)
        probabilities = probabilities / probabilities.sum()
        return StatisticalBaseline(
            "team_strength_scoring_distribution",
            expected_home,
            expected_away,
            probabilities,
            "Team-strength scoring distribution with a draw band around level scores.",
        )

    if code == "ice_hockey":
        expected_home, expected_away, _, _, final_probabilities = _ice_hockey_distribution(features)
        return StatisticalBaseline(
            "goal_distribution_goalie_adjusted",
            expected_home,
            expected_away,
            np.asarray(final_probabilities, dtype=float),
            "Goalie-adjusted regulation goal distribution with an overtime/shootout split for the two-way winner.",
        )

    if code == "cricket":
        expected_home, expected_away = _expected_scores(features, draw_allowed=True, sport=code)
        margin = expected_home - expected_away + 2.0
        sigma = max(18.0, 0.22 * math.sqrt(max(1.0, expected_home + expected_away)) + 16.0)
        home_win = 1.0 - _normal_cdf((4.0 - margin) / sigma)
        away_win = _normal_cdf((-4.0 - margin) / sigma)
        draw = max(0.02, 1.0 - home_win - away_win)
        probabilities = np.asarray([home_win, draw, away_win], dtype=float)
        probabilities = probabilities / probabilities.sum()
        return StatisticalBaseline(
            "innings_run_rate",
            expected_home,
            expected_away,
            probabilities,
            "Innings run-rate distribution with format-adjusted scoring variance.",
        )

    # Football fallback prior. The full football pipeline uses Dixon-Coles in
    # mathmodel.py; this keeps the baseline contract uniform for callers.
    home_rate = features.league.home_win_rate
    draw_rate = features.league.draw_rate
    if home_rate is not None and draw_rate is not None and 0.0 < home_rate + draw_rate < 0.97:
        probabilities = np.asarray([home_rate, draw_rate, max(0.01, 1.0 - home_rate - draw_rate)], dtype=float)
    else:
        home_strength = _team_strength(features.home, features.home.home_win_rate)
        away_strength = _team_strength(features.away, features.away.away_win_rate)
        logit = 0.22 + 3.2 * (home_strength - away_strength)
        home_probability = float(np.clip(1.0 / (1.0 + math.exp(-max(-8.0, min(8.0, logit)))), 0.05, 0.95))
        probabilities = np.asarray([home_probability * 0.78, 0.25, home_probability * 0.22 + 0.02], dtype=float)
    probabilities = probabilities / probabilities.sum()
    expected_home, expected_away = _expected_scores(features, draw_allowed=True)
    return StatisticalBaseline(
        "dixon_coles_poisson",
        expected_home,
        expected_away,
        probabilities,
        "League baseline with team-strength adjustment.",
    )


def basketball_spread_line(projected_margin: float) -> float:
    """Nearest half-point spread around the model's projected home margin."""
    return math.floor(float(projected_margin)) + 0.5


def basketball_line(projected: float) -> float:
    """Nearest half-point line to a projected basketball total.

    Boxing every league into an NBA 220.5 total produced 99% Under calls for
    Euroleague and domestic games whose plausible total is 145-165. Rounding to
    the nearest 5-point market band keeps Over/Under probabilities informative.
    """
    base = max(5.0, round(float(projected) / 5.0) * 5.0)
    return float(base) + 0.5


def basketball_free_throws_line(projected: float) -> float:
    """Nearest half-point line to a projected combined free-throws total."""
    return float(math.floor(max(0.0, float(projected)))) + 0.5


def basketball_halftime_line(projected: float) -> float:
    """Nearest half-point line to a projected first-half points total."""
    return float(math.floor(max(0.0, float(projected)))) + 0.5


def table_tennis_total_line(projected: float) -> float:
    """Nearest half-point total-points line for a table-tennis match."""
    return float(math.floor(max(0.0, float(projected)))) + 0.5


def table_tennis_handicap_line(projected_margin: float) -> float:
    """Nearest half-point point-handicap line around a projected margin."""
    return float(math.floor(float(projected_margin))) + 0.5


def table_tennis_first_game_line(projected: float) -> float:
    """Nearest half-point line for a first-game table-tennis points total."""
    return float(math.floor(max(0.0, float(projected)))) + 0.5


def spread_labels(line: float) -> tuple[str, str]:
    home_handicap = -float(line)
    if home_handicap >= 0:
        home = f"Home +{abs(home_handicap):g}"
        away = f"Away -{abs(home_handicap):g}"
    else:
        home = f"Home -{abs(home_handicap):g}"
        away = f"Away +{abs(home_handicap):g}"
    return home, away


def _two_way_outcomes(
    features: FixtureFeatures,
    quality: float,
    *,
    market_code: str,
    probabilities: tuple[float, float],
    labels: tuple[str, str],
    explanation: str,
    line: float | None = None,
    sport: str = "basketball",
):
    from app.mathmodel import confidence_for
    from app.schemas import MarketPrediction, OutcomePrediction
    from app.sports import get_market

    market_spec = get_market(sport, market_code)
    if market_code == "point_spread" and line is not None:
        labels = spread_labels(line)
    first = float(min(max(probabilities[0], 0.01), 0.99))
    percentages = [round(first * 100.0, 2), round((1.0 - first) * 100.0, 2)]
    percentages[1] = round(percentages[1] + (100.0 - sum(percentages)), 2)
    codes = list(market_spec.metadata.get("serve_outcomes") or ["over", "under"])
    outcomes = [
        OutcomePrediction(
            code=code,
            label=label,
            probability=percentage,
            confidence=confidence_for(percentage, 2, quality),
            explanation=explanation,
            line=line,
        )
        for code, label, percentage in zip(codes, labels, percentages, strict=True)
    ]
    return MarketPrediction(
        code=market_spec.code,
        name=market_spec.name,
        category=market_spec.category,
        outcomes=outcomes,
    )


def basketball_market_predictions(features: FixtureFeatures, quality: float) -> list:
    """Statistical basketball markets used alongside ML models.

    Point spread, total points and team points that do not yet have an
    approved production ML model are served from the possession/efficiency
    scoring distribution rather than omitted. Promoted per-market models
    replace these rows in the prediction pipeline.
    """
    baseline = statistical_baseline(features, "basketball")
    expected_home = max(40.0, float(baseline.expected_home))
    expected_away = max(40.0, float(baseline.expected_away))
    sigma_home = max(6.0, 0.115 * expected_home)
    sigma_away = max(6.0, 0.115 * expected_away)
    sigma_total = math.sqrt(sigma_home**2 + sigma_away**2)
    sigma_margin = sigma_total * 0.68

    from app.sports import get_market

    spread_line_value = get_market("basketball", "point_spread").line or 0.0
    if features.market.point_spread_line is not None:
        spread_line_value = float(features.market.point_spread_line)
    else:
        spread_line_value = basketball_spread_line(expected_home - expected_away)
    spread_line = float(spread_line_value)
    margin = expected_home - expected_away
    home_covers = _normal_cdf((margin - spread_line) / sigma_margin)
    spread = _two_way_outcomes(
        features,
        quality,
        market_code="point_spread",
        probabilities=(home_covers, 1.0 - home_covers),
        labels=spread_labels(spread_line),
        explanation=(
            f"Projected margin {margin:+.1f} points around line {spread_line:g}, "
            f"from possession-adjusted team scoring rates."
        ),
        line=spread_line,
    )

    total_mean = expected_home + expected_away
    total_line = (
        float(features.market.points_total_line)
        if features.market.points_total_line is not None
        else basketball_line(total_mean)
    )
    over_total = _normal_cdf((total_mean - total_line) / sigma_total)
    total = _two_way_outcomes(
        features,
        quality,
        market_code="total_points",
        probabilities=(over_total, 1.0 - over_total),
        labels=(f"Over {total_line:g}", f"Under {total_line:g}"),
        explanation=(
            f"Projected total {total_mean:.1f} points around line {total_line:g}, "
            f"with a pace/possession scoring variance of {sigma_total:.1f}."
        ),
        line=total_line,
    )

    team_line = (
        float(features.market.home_team_points_line)
        if features.market.home_team_points_line is not None
        else basketball_line(expected_home)
    )
    over_home = _normal_cdf((expected_home - team_line) / sigma_home)
    team = _two_way_outcomes(
        features,
        quality,
        market_code="team_points",
        probabilities=(over_home, 1.0 - over_home),
        labels=(f"Over {team_line:g}", f"Under {team_line:g}"),
        explanation=(
            f"Home team projected at {expected_home:.1f} points around line {team_line:g} "
            f"from recent scoring and opponent defensive efficiency."
        ),
        line=team_line,
    )

    markets = [spread, total, team, basketball_halftime_prediction(features, quality, total_mean, sigma_total)]
    free_throws = basketball_free_throws_prediction(features, quality)

    if free_throws is not None:
        markets.append(free_throws)

    return [market for market in markets if market is not None]


def basketball_halftime_prediction(
    features: FixtureFeatures,
    quality: float,
    full_total_mean: float,
    full_sigma_total: float,
):
    """Statistical first-half points total used until a ML model is promoted."""
    half_mean = max(0.0, float(full_total_mean) * 0.485)
    half_sigma = max(5.0, float(full_sigma_total) * 0.55)
    line = basketball_halftime_line(half_mean)
    over = _normal_cdf((half_mean - line) / half_sigma)

    return _two_way_outcomes(
        features,
        quality,
        market_code="ht_total_points",
        probabilities=(over, 1.0 - over),
        labels=(f"Over {line:g}", f"Under {line:g}"),
        explanation=(
            f"First-half total projected at {half_mean:.1f} around line {line:g} "
            f"from full-game pace and scoring efficiency."
        ),
        line=line,
    )


def table_tennis_market_predictions(features: FixtureFeatures, quality: float) -> list:
    """Statistical total-points and point-handicap fallbacks for table tennis.

    Emitted only when both players carry real rally-point history from
    finished matches, so players without data never receive a fabricated line.
    """
    home, away = features.home, features.away
    home_matches = int(home.rally_matches or 0)
    away_matches = int(away.rally_matches or 0)

    if home_matches <= 0 or away_matches <= 0:
        return []

    if (
        home.rally_points_for is None
        or away.rally_points_for is None
        or home.rally_points_against is None
        or away.rally_points_against is None
    ):
        return []

    league_average = (
        float(features.league.avg_total_table_tennis_points)
        if features.league.avg_total_table_tennis_points is not None
        else 74.7
    )
    home_for = float(home.rally_points_for) / home_matches
    away_for = float(away.rally_points_for) / away_matches
    home_against = float(home.rally_points_against) / home_matches
    away_against = float(away.rally_points_against) / away_matches
    home_recent = float(home.recent_rally_points_for) if home.recent_rally_points_for is not None else home_for
    away_recent = float(away.recent_rally_points_for) if away.recent_rally_points_for is not None else away_for
    home_reliability = min(1.0, home_matches / 8.0)
    away_reliability = min(1.0, away_matches / 8.0)
    league_half = league_average * 0.5
    home_mean = (0.38 * home_for + 0.25 * home_recent + 0.25 * away_against + 0.12 * league_half) * home_reliability + league_half * (1.0 - home_reliability)
    away_mean = (0.38 * away_for + 0.25 * away_recent + 0.25 * home_against + 0.12 * league_half) * away_reliability + league_half * (1.0 - away_reliability)
    total_mean = max(1.0, home_mean + away_mean)
    sigma_total = max(9.0, 0.15 * total_mean)
    total_line = table_tennis_total_line(total_mean)
    over_total = _normal_cdf((total_mean - total_line) / sigma_total)
    total_market = _two_way_outcomes(
        features,
        quality,
        market_code="total_points",
        probabilities=(over_total, 1.0 - over_total),
        labels=(f"Over {total_line:g}", f"Under {total_line:g}"),
        explanation=(
            f"Combined table-tennis points projected at {total_mean:.1f} around line {total_line:g} "
            f"from both players' rally-point scoring and conceding rates."
        ),
        line=total_line,
        sport="table_tennis",
    )

    margin_mean = home_mean - away_mean
    sigma_margin = max(6.5, sigma_total * 0.58)
    spread_line = table_tennis_handicap_line(margin_mean)
    home_covers = _normal_cdf((margin_mean - spread_line) / sigma_margin)
    spread_market = _two_way_outcomes(
        features,
        quality,
        market_code="point_spread",
        probabilities=(home_covers, 1.0 - home_covers),
        labels=spread_labels(spread_line),
        explanation=(
            f"Projected point margin {margin_mean:+.1f} around handicap {spread_line:g}, "
            f"from rolling rally-point differentials."
        ),
        line=spread_line,
        sport="table_tennis",
    )

    markets = [total_market, spread_market]
    first_game = table_tennis_first_game_prediction(features, quality)

    if first_game is not None:
        markets.append(first_game)

    return markets


def table_tennis_first_game_prediction(features: FixtureFeatures, quality: float):
    """Statistical first-game total fallback when both players have set data."""
    home, away = features.home, features.away
    home_matches = int(home.first_game_matches or 0)
    away_matches = int(away.first_game_matches or 0)

    if home_matches <= 0 or away_matches <= 0:
        return None

    if (
        home.first_game_points_for is None
        or away.first_game_points_for is None
        or home.first_game_points_against is None
        or away.first_game_points_against is None
    ):
        return None

    league_average = (
        float(features.league.avg_total_first_game_points)
        if features.league.avg_total_first_game_points is not None
        else 19.0
    )
    home_for = float(home.first_game_points_for) / home_matches
    away_for = float(away.first_game_points_for) / away_matches
    home_against = float(home.first_game_points_against) / home_matches
    away_against = float(away.first_game_points_against) / away_matches
    home_recent = float(home.recent_first_game_points_for) if home.recent_first_game_points_for is not None else home_for
    away_recent = float(away.recent_first_game_points_for) if away.recent_first_game_points_for is not None else away_for
    league_half = league_average * 0.5
    home_mean = 0.42 * home_for + 0.23 * home_recent + 0.25 * away_against + 0.10 * league_half
    away_mean = 0.42 * away_for + 0.23 * away_recent + 0.25 * home_against + 0.10 * league_half
    total_mean = max(1.0, home_mean + away_mean)
    sigma_total = max(3.0, 0.16 * total_mean)
    line = table_tennis_first_game_line(total_mean)
    over = _normal_cdf((total_mean - line) / sigma_total)

    return _two_way_outcomes(
        features,
        quality,
        market_code="first_game_total_points",
        probabilities=(over, 1.0 - over),
        labels=(f"Over {line:g}", f"Under {line:g}"),
        explanation=(
            f"First-game points projected at {total_mean:.1f} around line {line:g} "
            f"from both players' opening-set scoring rates."
        ),
        line=line,
        sport="table_tennis",
    )


def boxing_market_predictions(features: FixtureFeatures, quality: float) -> list:
    """Market-prior or combat-length prior probabilities for boxing markets."""
    from app.mathmodel import confidence_for
    from app.schemas import MarketPrediction, OutcomePrediction
    from app.sports import get_market

    markets: list[MarketPrediction] = []
    total_rounds_over = features.market.boxing_total_rounds_over_probability
    total_rounds_line = features.market.boxing_total_rounds_line
    distance_yes_market = features.market.boxing_goes_distance_yes_probability

    # When the bookmaker posts a distance market, use its de-vigged price.
    # Otherwise use a transparent combat-length prior so the market is still
    # available on bouts whose bookmaker only lists the winner.
    if distance_yes_market is not None:
        distance_yes = float(np.clip(distance_yes_market, 0.02, 0.98))
        distance_source = "the de-vigged SportyBet distance market"
    else:
        distance_yes = 0.55
        distance_source = (
            "a combat-length prior (55% distance baseline); the bookmaker has not posted "
            "a distance market for this bout"
        )

    distance_yes_pct = round(distance_yes * 100.0, 2)
    distance_no_pct = round(100.0 - distance_yes_pct, 2)
    distance_spec = get_market("boxing", "fight_goes_distance")
    markets.append(
        MarketPrediction(
            code=distance_spec.code,
            name=distance_spec.name,
            category=distance_spec.category,
            outcomes=[
                OutcomePrediction(
                    code="yes",
                    label="Yes",
                    probability=distance_yes_pct,
                    confidence=confidence_for(distance_yes_pct, 2, quality),
                    explanation=(
                        f"The fight going the distance is {distance_yes_pct:.1f}% from {distance_source}."
                    ),
                ),
                OutcomePrediction(
                    code="no",
                    label="No",
                    probability=distance_no_pct,
                    confidence=confidence_for(distance_no_pct, 2, quality),
                    explanation=(
                        f"The fight not going the distance is {distance_no_pct:.1f}% from {distance_source}."
                    ),
                ),
            ],
        )
    )

    total_rounds_spec = get_market("boxing", "total_rounds")

    if total_rounds_over is not None and total_rounds_line is not None:
        over = float(np.clip(total_rounds_over, 0.02, 0.98))
        over_pct = round(over * 100.0, 2)
        under_pct = round(100.0 - over_pct, 2)
        source = "the de-vigged SportyBet round-total market"
        markets.append(
            MarketPrediction(
                code=total_rounds_spec.code,
                name=total_rounds_spec.name,
                category=total_rounds_spec.category,
                outcomes=[
                    OutcomePrediction(
                        code="over",
                        label=f"Over {total_rounds_line:g}",
                        probability=over_pct,
                        confidence=confidence_for(over_pct, 2, quality),
                        explanation=(
                            f"Over {total_rounds_line:g} rounds is {over_pct:.1f}% from {source}."
                        ),
                        line=float(total_rounds_line),
                    ),
                    OutcomePrediction(
                        code="under",
                        label=f"Under {total_rounds_line:g}",
                        probability=under_pct,
                        confidence=confidence_for(under_pct, 2, quality),
                        explanation=(
                            f"Under {total_rounds_line:g} rounds is {under_pct:.1f}% from {source}."
                        ),
                        line=float(total_rounds_line),
                    ),
                ],
            )
        )
    else:
        scheduled_rounds = 10
        if total_rounds_line is not None:
            scheduled_rounds = max(4, int(round(float(total_rounds_line) + 1.5)))
        line = float(scheduled_rounds) - 1.5
        early_weights = [round_number**1.15 for round_number in range(1, scheduled_rounds)]
        early_total = sum(early_weights) or 1.0
        distribution: dict[int, float] = {
            round_number: (1.0 - distance_yes) * weight / early_total
            for round_number, weight in zip(range(1, scheduled_rounds), early_weights, strict=True)
        }
        distribution[scheduled_rounds] = distance_yes
        mean_rounds = sum(round_number * probability for round_number, probability in distribution.items())
        variance_rounds = sum(
            ((round_number - mean_rounds) ** 2) * probability
            for round_number, probability in distribution.items()
        )
        std_rounds = max(0.75, math.sqrt(max(0.0, variance_rounds)))
        over = sum(
            probability for round_number, probability in distribution.items() if round_number > line
        )
        over_pct = round(min(99.9, max(0.1, over * 100.0)), 2)
        under_pct = round(100.0 - over_pct, 2)
        source = (
            f"a combat-length prior ({scheduled_rounds}-round scheduled distance, "
            f"{distance_yes * 100.0:.0f}% distance baseline); the bookmaker has not posted "
            "a round total for this bout"
        )
        markets.append(
            MarketPrediction(
                code=total_rounds_spec.code,
                name=total_rounds_spec.name,
                category=total_rounds_spec.category,
                outcomes=[
                    OutcomePrediction(
                        code="over",
                        label=f"Over {line:g}",
                        probability=over_pct,
                        confidence=confidence_for(over_pct, 2, quality),
                        explanation=f"Over {line:g} rounds is {over_pct:.1f}% from {source}.",
                        line=line,
                        predicted_value=round(mean_rounds, 4),
                        residual_std=round(std_rounds, 4),
                    ),
                    OutcomePrediction(
                        code="under",
                        label=f"Under {line:g}",
                        probability=under_pct,
                        confidence=confidence_for(under_pct, 2, quality),
                        explanation=f"Under {line:g} rounds is {under_pct:.1f}% from {source}.",
                        line=line,
                        predicted_value=round(mean_rounds, 4),
                        residual_std=round(std_rounds, 4),
                    ),
                ],
            )
        )

    return markets


def darts_market_predictions(features: FixtureFeatures, quality: float) -> list:
    """Market-prior probabilities for the darts first-leg checkout total."""
    from app.mathmodel import confidence_for
    from app.schemas import MarketPrediction, OutcomePrediction
    from app.sports import get_market

    spec = get_market("darts", "first_leg_checkout_total")
    line = (
        float(features.market.first_leg_checkout_line)
        if features.market.first_leg_checkout_line is not None
        else float(spec.line or 40.5)
    )
    under_probability = features.market.first_leg_checkout_under_probability
    under = float(under_probability) if under_probability is not None else 0.55
    under = float(np.clip(under, 0.02, 0.98))
    under_pct = round(under * 100.0, 2)
    over_pct = round(100.0 - under_pct, 2)
    return [
        MarketPrediction(
            code=spec.code,
            name=spec.name,
            category=spec.category,
            outcomes=[
                OutcomePrediction(
                    code="under",
                    label=f"Under {line:g}",
                    probability=under_pct,
                    confidence=confidence_for(under_pct, 2, quality),
                    explanation=(
                        f"Under {line:g} is {under_pct:.1f}% from the de-vigged first-leg checkout total "
                        "market prior; historical darts leg-checkout data is not yet imported."
                    ),
                    line=line,
                ),
                OutcomePrediction(
                    code="over",
                    label=f"Over {line:g}",
                    probability=over_pct,
                    confidence=confidence_for(over_pct, 2, quality),
                    explanation=(
                        f"Over {line:g} is {over_pct:.1f}% from the de-vigged first-leg checkout total "
                        "market prior; historical darts leg-checkout data is not yet imported."
                    ),
                    line=line,
                ),
            ],
        )
    ]


def basketball_free_throws_prediction(features: FixtureFeatures, quality: float):
    """Statistical free-throw total used until a trained model is promoted.

    Only emitted when both teams have real box-score free-throw history, so a
    league without free-throw data never receives a fabricated total.
    """
    home = features.home
    away = features.away
    home_matches = int(home.free_throw_matches or 0)
    away_matches = int(away.free_throw_matches or 0)

    if home_matches <= 0 or away_matches <= 0:
        return None

    if (
        home.free_throws_for is None
        or away.free_throws_for is None
        or home.free_throws_against is None
        or away.free_throws_against is None
    ):
        return None

    league_average = (
        float(features.league.avg_total_free_throws)
        if features.league.avg_total_free_throws is not None
        else 35.0
    )
    home_for = float(home.free_throws_for) / home_matches
    away_for = float(away.free_throws_for) / away_matches
    home_against = float(home.free_throws_against) / home_matches
    away_against = float(away.free_throws_against) / away_matches

    home_reliability = min(1.0, home_matches / 10.0)
    away_reliability = min(1.0, away_matches / 10.0)
    home_mean = (0.55 * home_for + 0.45 * away_against)
    away_mean = (0.55 * away_for + 0.45 * home_against)
    home_mean = (home_mean * home_reliability) + (league_average * 0.5 * (1.0 - home_reliability))
    away_mean = (away_mean * away_reliability) + (league_average * 0.5 * (1.0 - away_reliability))
    total_mean = max(0.0, home_mean + away_mean)
    sigma_total = max(4.5, 0.20 * total_mean)
    line = (
        float(features.market.free_throws_total_line)
        if features.market.free_throws_total_line is not None
        else basketball_free_throws_line(total_mean)
    )
    over = _normal_cdf((total_mean - line) / sigma_total)

    return _two_way_outcomes(
        features,
        quality,
        market_code="total_free_throws",
        probabilities=(over, 1.0 - over),
        labels=(f"Over {line:g}", f"Under {line:g}"),
        explanation=(
            f"Combined free throws projected at {total_mean:.1f} around line {line:g} "
            f"from both teams' recent free-throw volume and opponent foul rates."
        ),
        line=line,
    )
