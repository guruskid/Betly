from __future__ import annotations

import numpy as np

from app.config import get_settings
from app.mathmodel import (
    adjust_matrix_to_outcomes,
    build_goal_model,
    build_markets,
    calibrate_outcomes,
    data_quality,
    score_matrix,
)
from app.model_store import model_info, predict_with_bundle
from app.schemas import FixtureFeatures, FixturePrediction


def predict_fixture(features: FixtureFeatures, bundle: dict[str, object] | None) -> FixturePrediction:
    settings = get_settings()
    quality = data_quality(features.home, features.away, features.h2h, features.league.sample_size)
    expected_home, expected_away, blended_outcomes, version, machine_learning_used = predict_with_bundle(features, bundle)

    # Keep the goal expectancy inside a football-plausible range, then shrink the
    # blended 1X2 toward base rates. Short samples otherwise produce 90%+ picks.
    expected_home = float(np.clip(expected_home, 0.3, 3.2))
    expected_away = float(np.clip(expected_away, 0.3, 3.2))
    calibration_strength = 0.14 + (1.0 - quality) * 0.18
    league_home = features.league.home_win_rate
    league_draw = features.league.draw_rate
    league_base = (
        (league_home, league_draw, 1.0 - league_home - league_draw)
        if league_home is not None
        and league_draw is not None
        and league_home + league_draw < 0.95
        else None
    )
    blended_outcomes = calibrate_outcomes(
        blended_outcomes,
        strength=calibration_strength,
        base_rates=league_base,
    )

    matrix = score_matrix(expected_home, expected_away, maximum=settings.max_goals, rho=settings.dixon_coles_rho)
    matrix = adjust_matrix_to_outcomes(
        matrix,
        (float(blended_outcomes[0]), float(blended_outcomes[1]), float(blended_outcomes[2])),
    )

    # Rebuild the GoalModel wrapper from the blended values so every market is derived
    # from the same final distribution.
    goal_model = build_goal_model(features)
    goal_model.expected_home = expected_home
    goal_model.expected_away = expected_away
    goal_model.matrix = matrix
    goal_model.home_probability = float(np.tril(matrix, -1).sum())
    goal_model.draw_probability = float(np.trace(matrix))
    goal_model.away_probability = float(np.triu(matrix, 1).sum())

    info = model_info(bundle)
    experimental = bool(info["experimental"]) or features.fixture.data_source == "demo"
    if bundle is not None and not machine_learning_used:
        experimental = True
    if features.fixture.data_source == "demo":
        experimental = True

    return FixturePrediction(
        fixture_id=features.fixture.fixture_id,
        model_version=version,
        experimental=experimental,
        data_quality=quality,
        expected_goals={
            "home": round(float(expected_home), 2),
            "away": round(float(expected_away), 2),
            "total": round(float(expected_home + expected_away), 2),
        },
        markets=build_markets(features, goal_model, quality),
    )
