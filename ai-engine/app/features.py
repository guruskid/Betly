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
