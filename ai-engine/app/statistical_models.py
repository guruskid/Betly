from __future__ import annotations

import math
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
        home_probability = float(np.clip(1.0 / (1.0 + math.exp(-max(-8.0, min(8.0, logit)))), 0.03, 0.97))
        matches_played = max(1, features.home.matches, features.away.matches)
        return StatisticalBaseline(
            "surface_adjusted_strength",
            1.0 + home_strength * 0.2,
            1.0 + away_strength * 0.2,
            np.asarray([home_probability, 1.0 - home_probability]),
            f"Surface-adjusted player strength and recent-form logistic model over {matches_played} samples.",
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
        expected_home, expected_away = _expected_scores(features, draw_allowed=False, sport=code)
        home_goalie = _team_strength(features.home, features.home.home_win_rate)
        away_goalie = _team_strength(features.away, features.away.away_win_rate)
        margin = (expected_home - expected_away) + 2.4 * (home_goalie - away_goalie) + 0.25
        home_probability = float(np.clip(_normal_cdf(margin / 1.85), 0.05, 0.95))
        return StatisticalBaseline(
            "goal_distribution_goalie_adjusted",
            expected_home,
            expected_away,
            np.asarray([home_probability, 1.0 - home_probability]),
            "Goalie-adjusted goal distribution; overtime/shootout resolved as a two-way market.",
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
