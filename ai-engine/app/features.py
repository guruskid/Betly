from __future__ import annotations

from datetime import UTC, datetime

import numpy as np

from app.schemas import FixtureFeatures, TrainingMatch


FEATURE_NAMES = [
    "home_matches",
    "home_ppg",
    "home_win_rate",
    "home_goals_for_pm",
    "home_goals_against_pm",
    "home_goal_difference",
    "home_clean_sheets_pm",
    "home_failed_to_score_pm",
    "home_over_2_5_rate",
    "home_btts_rate",
    "home_points_per_game",
    "home_recent_points_per_game",
    "home_recent_goals_for_pm",
    "home_recent_goals_against_pm",
    "home_home_win_rate",
    "home_home_goals_for_pm",
    "home_home_goals_against_pm",
    "home_xg_for_pm",
    "home_xg_against_pm",
    "home_rest_days",
    "home_injuries",
    "home_position",
    "home_lineup_available",
    "home_starters",
    "home_starter_continuity",
    "home_starter_changes",
    "home_key_starter_continuity",
    "away_matches",
    "away_ppg",
    "away_win_rate",
    "away_goals_for_pm",
    "away_goals_against_pm",
    "away_goal_difference",
    "away_clean_sheets_pm",
    "away_failed_to_score_pm",
    "away_over_2_5_rate",
    "away_btts_rate",
    "away_points_per_game",
    "away_recent_points_per_game",
    "away_recent_goals_for_pm",
    "away_recent_goals_against_pm",
    "away_away_win_rate",
    "away_away_goals_for_pm",
    "away_away_goals_against_pm",
    "away_xg_for_pm",
    "away_xg_against_pm",
    "away_rest_days",
    "away_injuries",
    "away_position",
    "away_lineup_available",
    "away_starters",
    "away_starter_continuity",
    "away_starter_changes",
    "away_key_starter_continuity",
    "h2h_matches",
    "h2h_home_win_rate",
    "h2h_draw_rate",
    "h2h_away_win_rate",
    "h2h_avg_total_goals",
    "league_avg_home_goals",
    "league_avg_away_goals",
    "league_avg_total_goals",
    "league_home_win_rate",
    "league_draw_rate",
    "league_over_2_5_rate",
    "league_btts_rate",
    "league_sample_size",
    "position_gap",
    "ppg_gap",
    "rest_gap",
    "injury_gap",
    "goal_difference_gap",
    "market_available",
    "market_home_probability",
    "market_draw_probability",
    "market_away_probability",
    "market_over_2_5_probability",
    "market_overround",
]


def _per_match(total: float, matches: int, fallback: float) -> float:
    return total / matches if matches > 0 else fallback


def _points_per_game(team) -> float:
    if team.matches <= 0:
        return team.points_per_game or 1.3
    if team.points_per_game is not None:
        return team.points_per_game

    return (team.wins * 3 + team.draws) / team.matches


def _position(team) -> float:
    return float(team.standing_position or 10)


def feature_vector(features: FixtureFeatures) -> np.ndarray:
    home, away, h2h = features.home, features.away, features.h2h
    home_matches = max(1, home.matches)
    away_matches = max(1, away.matches)
    h2h_matches = max(1, h2h.matches)

    # xG arrives as a per-match average over the matches that carry xG data.
    home_xg_for = home.xg_for if home.xg_for is not None else _per_match(home.goals_for, home.matches, 1.35)
    home_xg_against = home.xg_against if home.xg_against is not None else _per_match(home.goals_against, home.matches, 1.15)
    away_xg_for = away.xg_for if away.xg_for is not None else _per_match(away.goals_for, away.matches, 1.15)
    away_xg_against = away.xg_against if away.xg_against is not None else _per_match(away.goals_against, away.matches, 1.35)

    values = [
        float(home.matches),
        _points_per_game(home),
        home.wins / home_matches,
        _per_match(home.goals_for, home.matches, 1.35),
        _per_match(home.goals_against, home.matches, 1.15),
        float(home.goal_difference) / home_matches,
        home.clean_sheets / home_matches,
        home.failed_to_score / home_matches,
        home.over_2_5 / home_matches,
        home.btts / home_matches,
        float(home.home_points_per_game if home.home_points_per_game is not None else _points_per_game(home)),
        float(home.recent_points_per_game if home.recent_points_per_game is not None else _points_per_game(home)),
        float(home.recent_goals_for if home.recent_goals_for is not None else _per_match(home.goals_for, home.matches, 1.35)),
        float(home.recent_goals_against if home.recent_goals_against is not None else _per_match(home.goals_against, home.matches, 1.15)),
        home.home_wins / max(1, home.home_matches),
        _per_match(home.home_goals_for, home.home_matches, 1.5),
        _per_match(home.home_goals_against, home.home_matches, 1.0),
        home_xg_for,
        home_xg_against,
        float(home.rest_days if home.rest_days is not None else 4),
        float(home.injuries or 0),
        _position(home),
        1.0 if home.lineup_available else 0.0,
        float(home.starters),
        float(home.previous_starter_continuity if home.previous_starter_continuity is not None else 0.75),
        float(home.previous_starter_changes if home.previous_starter_changes is not None else 0),
        float(home.key_starter_continuity if home.key_starter_continuity is not None else 0.75),
        float(away.matches),
        _points_per_game(away),
        away.wins / away_matches,
        _per_match(away.goals_for, away.matches, 1.15),
        _per_match(away.goals_against, away.matches, 1.35),
        float(away.goal_difference) / away_matches,
        away.clean_sheets / away_matches,
        away.failed_to_score / away_matches,
        away.over_2_5 / away_matches,
        away.btts / away_matches,
        float(away.away_points_per_game if away.away_points_per_game is not None else _points_per_game(away)),
        float(away.recent_points_per_game if away.recent_points_per_game is not None else _points_per_game(away)),
        float(away.recent_goals_for if away.recent_goals_for is not None else _per_match(away.goals_for, away.matches, 1.15)),
        float(away.recent_goals_against if away.recent_goals_against is not None else _per_match(away.goals_against, away.matches, 1.35)),
        away.away_wins / max(1, away.away_matches),
        _per_match(away.away_goals_for, away.away_matches, 1.15),
        _per_match(away.away_goals_against, away.away_matches, 1.5),
        away_xg_for,
        away_xg_against,
        float(away.rest_days if away.rest_days is not None else 4),
        float(away.injuries or 0),
        _position(away),
        1.0 if away.lineup_available else 0.0,
        float(away.starters),
        float(away.previous_starter_continuity if away.previous_starter_continuity is not None else 0.75),
        float(away.previous_starter_changes if away.previous_starter_changes is not None else 0),
        float(away.key_starter_continuity if away.key_starter_continuity is not None else 0.75),
        float(h2h.matches),
        h2h.home_wins / h2h_matches if h2h.matches else 0.33,
        h2h.draws / h2h_matches if h2h.matches else 0.28,
        h2h.away_wins / h2h_matches if h2h.matches else 0.39,
        h2h.avg_total_goals or (features.league.avg_home_goals + features.league.avg_away_goals),
        features.league.avg_home_goals,
        features.league.avg_away_goals,
        features.league.avg_total_goals,
        features.league.home_win_rate or 0.45,
        features.league.draw_rate or 0.26,
        features.league.over_2_5_rate or 0.5,
        features.league.btts_rate or 0.52,
        float(features.league.sample_size),
        _position(home) - _position(away),
        _points_per_game(home) - _points_per_game(away),
        float((home.rest_days if home.rest_days is not None else 4) - (away.rest_days if away.rest_days is not None else 4)),
        float((home.injuries or 0) - (away.injuries or 0)),
        (float(home.goal_difference) / home_matches) - (float(away.goal_difference) / away_matches),
        1.0 if features.market.available else 0.0,
        float(features.market.home_probability or 0.45),
        float(features.market.draw_probability or 0.26),
        float(features.market.away_probability or 0.29),
        float(features.market.over_2_5_probability or 0.5),
        float(features.market.overround or 0.0),
    ]

    vector = np.asarray(values, dtype=np.float32)
    # A missing or upstream-invalid value must never reach XGBoost as NaN/inf.
    vector = np.nan_to_num(vector, nan=0.0, posinf=1_000_000.0, neginf=-1_000_000.0)
    return np.clip(vector, -1_000_000.0, 1_000_000.0)


GENERIC_FEATURE_NAMES = [
    "home_matches",
    "away_matches",
    "home_win_rate",
    "away_win_rate",
    "home_points_per_game",
    "away_points_per_game",
    "home_recent_points_per_game",
    "away_recent_points_per_game",
    "home_for_pm",
    "away_for_pm",
    "home_against_pm",
    "away_against_pm",
    "home_venue_win_rate",
    "away_venue_win_rate",
    "home_rest_days",
    "away_rest_days",
    "h2h_matches",
    "h2h_home_win_rate",
    "h2h_draw_rate",
    "h2h_away_win_rate",
    "league_home_win_rate",
    "league_draw_rate",
    "league_sample_size",
    "win_rate_gap",
    "points_per_game_gap",
    "scoring_gap",
    "defensive_gap",
    "rest_gap",
]


def generic_feature_vector(features: FixtureFeatures) -> np.ndarray:
    """Compact matchup features for non-football sports.

    Only signals that translate across basketball, tennis, hockey, rugby and
    cricket are kept: recent win rates, scoring and conceding rates, venue
    splits, rest and head-to-head. Football-only goal markets are excluded so
    the classifier cannot overfit to irrelevant columns.
    """
    home, away, h2h = features.home, features.away, features.h2h
    home_matches = max(1, home.matches)
    away_matches = max(1, away.matches)
    h2h_matches = max(1, h2h.matches)

    home_win_rate = home.wins / home_matches
    away_win_rate = away.wins / away_matches
    home_ppg = _points_per_game(home)
    away_ppg = _points_per_game(away)
    home_recent_ppg = (
        float(home.recent_points_per_game)
        if home.recent_points_per_game is not None
        else home_ppg
    )
    away_recent_ppg = (
        float(away.recent_points_per_game)
        if away.recent_points_per_game is not None
        else away_ppg
    )
    home_for = _per_match(home.goals_for, home.matches, 0.0)
    away_for = _per_match(away.goals_for, away.matches, 0.0)
    home_against = _per_match(home.goals_against, home.matches, 0.0)
    away_against = _per_match(away.goals_against, away.matches, 0.0)
    home_venue = home.home_wins / max(1, home.home_matches) if home.home_matches > 0 else home_win_rate
    away_venue = away.away_wins / max(1, away.away_matches) if away.away_matches > 0 else away_win_rate

    values = [
        float(home.matches),
        float(away.matches),
        home_win_rate,
        away_win_rate,
        home_ppg,
        away_ppg,
        home_recent_ppg,
        away_recent_ppg,
        home_for,
        away_for,
        home_against,
        away_against,
        home_venue,
        away_venue,
        float(home.rest_days if home.rest_days is not None else 4),
        float(away.rest_days if away.rest_days is not None else 4),
        float(h2h.matches),
        h2h.home_wins / h2h_matches if h2h.matches else 0.4,
        h2h.draws / h2h_matches if h2h.matches else 0.1,
        h2h.away_wins / h2h_matches if h2h.matches else 0.5,
        float(features.league.home_win_rate or 0.5),
        float(features.league.draw_rate or 0.05),
        float(features.league.sample_size),
        home_win_rate - away_win_rate,
        home_ppg - away_ppg,
        home_for - away_for,
        home_against - away_against,
        float((home.rest_days if home.rest_days is not None else 4) - (away.rest_days if away.rest_days is not None else 4)),
    ]

    vector = np.asarray(values, dtype=np.float32)
    vector = np.nan_to_num(vector, nan=0.0, posinf=1_000_000.0, neginf=-1_000_000.0)
    return np.clip(vector, -1_000_000.0, 1_000_000.0)


def generic_feature_matrix(matches: list[TrainingMatch]) -> np.ndarray:
    return np.vstack([generic_feature_vector(match.features) for match in matches])


BASKETBALL_FREE_THROWS_FEATURE_NAMES = GENERIC_FEATURE_NAMES + [
    "home_free_throws_for_pg",
    "away_free_throws_for_pg",
    "home_free_throws_against_pg",
    "away_free_throws_against_pg",
    "home_recent_free_throws_for",
    "away_recent_free_throws_for",
    "league_avg_total_free_throws",
    "home_free_throw_matches",
    "away_free_throw_matches",
]


def basketball_free_throws_feature_vector(features: FixtureFeatures) -> np.ndarray:
    """Matchup features for combined basketball free throws made.

    Free-throw volume tracks how often each team gets to the line and how
    often its opponent concedes attempts. Those rolling box-score rates are
    added to the generic matchup vector without changing the schema used by
    the established basketball markets.
    """
    base = generic_feature_vector(features)
    home, away, league = features.home, features.away, features.league
    league_average = float(league.avg_total_free_throws) if league.avg_total_free_throws is not None else 35.0
    per_team_fallback = max(5.0, league_average / 2.0)

    def per_game(total: float | None, matches: int) -> float:
        if total is None or matches <= 0:
            return per_team_fallback
        return float(total) / float(matches)

    home_matches = int(home.free_throw_matches or 0)
    away_matches = int(away.free_throw_matches or 0)
    home_for = per_game(home.free_throws_for, home_matches)
    away_for = per_game(away.free_throws_for, away_matches)
    home_against = per_game(home.free_throws_against, home_matches)
    away_against = per_game(away.free_throws_against, away_matches)
    home_recent = float(home.recent_free_throws_for) if home.recent_free_throws_for is not None else home_for
    away_recent = float(away.recent_free_throws_for) if away.recent_free_throws_for is not None else away_for

    extras = np.asarray(
        [
            home_for,
            away_for,
            home_against,
            away_against,
            home_recent,
            away_recent,
            league_average,
            float(home_matches),
            float(away_matches),
        ],
        dtype=np.float32,
    )
    vector = np.concatenate([base.astype(np.float32), extras])
    vector = np.nan_to_num(vector, nan=0.0, posinf=1_000_000.0, neginf=-1_000_000.0)
    return np.clip(vector, -1_000_000.0, 1_000_000.0)


def basketball_free_throws_feature_matrix(matches: list[TrainingMatch]) -> np.ndarray:
    return np.vstack([basketball_free_throws_feature_vector(match.features) for match in matches])


TABLE_TENNIS_FEATURE_NAMES = GENERIC_FEATURE_NAMES + [
    "home_rally_points_for_pg",
    "away_rally_points_for_pg",
    "home_rally_points_against_pg",
    "away_rally_points_against_pg",
    "home_recent_rally_points_for",
    "away_recent_rally_points_for",
    "league_avg_total_table_tennis_points",
    "home_rally_matches",
    "away_rally_matches",
    "home_rally_point_diff_pg",
    "away_rally_point_diff_pg",
]


def table_tennis_feature_vector(features: FixtureFeatures) -> np.ndarray:
    """Rolling rally-point rates and scoring margins for table tennis.

    Set scores alone barely explain total-points markets; the rolling points
    scored and conceded per player do. This adds those rates to the generic
    matchup vector while preserving its win/venue/rest signals.
    """
    base = generic_feature_vector(features)
    home, away, league = features.home, features.away, features.league
    league_average = (
        float(league.avg_total_table_tennis_points)
        if league.avg_total_table_tennis_points is not None
        else 74.7
    )
    per_player_fallback = max(20.0, league_average / 2.0)

    def per_game(total: float | None, matches: int) -> float:
        if total is None or matches <= 0:
            return per_player_fallback
        return float(total) / float(matches)

    home_matches = int(home.rally_matches or 0)
    away_matches = int(away.rally_matches or 0)
    home_for = per_game(home.rally_points_for, home_matches)
    away_for = per_game(away.rally_points_for, away_matches)
    home_against = per_game(home.rally_points_against, home_matches)
    away_against = per_game(away.rally_points_against, away_matches)
    home_recent = float(home.recent_rally_points_for) if home.recent_rally_points_for is not None else home_for
    away_recent = float(away.recent_rally_points_for) if away.recent_rally_points_for is not None else away_for

    extras = np.asarray(
        [
            home_for,
            away_for,
            home_against,
            away_against,
            home_recent,
            away_recent,
            league_average,
            float(home_matches),
            float(away_matches),
            home_for - home_against,
            away_for - away_against,
        ],
        dtype=np.float32,
    )
    vector = np.concatenate([base.astype(np.float32), extras])
    vector = np.nan_to_num(vector, nan=0.0, posinf=1_000_000.0, neginf=-1_000_000.0)
    return np.clip(vector, -1_000_000.0, 1_000_000.0)


def table_tennis_feature_matrix(matches: list[TrainingMatch]) -> np.ndarray:
    return np.vstack([table_tennis_feature_vector(match.features) for match in matches])


TABLE_TENNIS_FIRST_GAME_FEATURE_NAMES = TABLE_TENNIS_FEATURE_NAMES + [
    "home_first_game_points_for_pg",
    "away_first_game_points_for_pg",
    "home_first_game_points_against_pg",
    "away_first_game_points_against_pg",
    "home_recent_first_game_points_for",
    "away_recent_first_game_points_for",
    "league_avg_total_first_game_points",
    "home_first_game_matches",
    "away_first_game_matches",
]


def table_tennis_first_game_feature_vector(features: FixtureFeatures) -> np.ndarray:
    """Table-tennis features plus rolling first-game rally point rates."""
    base = table_tennis_feature_vector(features)
    home, away, league = features.home, features.away, features.league
    league_average = (
        float(league.avg_total_first_game_points)
        if league.avg_total_first_game_points is not None
        else 19.0
    )
    per_player_fallback = max(5.0, league_average / 2.0)

    def per_game(total: float | None, matches: int) -> float:
        if total is None or matches <= 0:
            return per_player_fallback
        return float(total) / float(matches)

    home_matches = int(home.first_game_matches or 0)
    away_matches = int(away.first_game_matches or 0)
    home_for = per_game(home.first_game_points_for, home_matches)
    away_for = per_game(away.first_game_points_for, away_matches)
    home_against = per_game(home.first_game_points_against, home_matches)
    away_against = per_game(away.first_game_points_against, away_matches)
    home_recent = float(home.recent_first_game_points_for) if home.recent_first_game_points_for is not None else home_for
    away_recent = float(away.recent_first_game_points_for) if away.recent_first_game_points_for is not None else away_for

    extras = np.asarray(
        [
            home_for,
            away_for,
            home_against,
            away_against,
            home_recent,
            away_recent,
            league_average,
            float(home_matches),
            float(away_matches),
        ],
        dtype=np.float32,
    )
    vector = np.concatenate([base.astype(np.float32), extras])
    vector = np.nan_to_num(vector, nan=0.0, posinf=1_000_000.0, neginf=-1_000_000.0)
    return np.clip(vector, -1_000_000.0, 1_000_000.0)


def table_tennis_first_game_feature_matrix(matches: list[TrainingMatch]) -> np.ndarray:
    return np.vstack([table_tennis_first_game_feature_vector(match.features) for match in matches])


def feature_matrix(matches: list[TrainingMatch]) -> np.ndarray:
    return np.vstack([feature_vector(match.features) for match in matches])


def ordered_matches(matches: list[TrainingMatch]) -> list[TrainingMatch]:
    def key(match: TrainingMatch):  # type: ignore[no-untyped-def]
        kickoff = match.kickoff_at or match.features.fixture.kickoff_at
        if kickoff is None:
            return (float("-inf"), match.fixture_id or 0)

        try:
            if kickoff.tzinfo is None:
                kickoff = kickoff.replace(tzinfo=UTC)
            timestamp = kickoff.timestamp()
        except (OverflowError, OSError, ValueError):
            timestamp = float("-inf")

        return (timestamp, match.fixture_id or 0)

    return sorted(matches, key=key)
