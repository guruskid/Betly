from __future__ import annotations

from datetime import UTC, datetime, timedelta

import numpy as np
from pathlib import Path

import pytest
from fastapi.testclient import TestClient

from app.config import get_settings, reload_settings
from app.mathmodel import (
    _form_factor,
    _side_rate,
    build_goal_model,
    build_markets,
    calibrate_outcomes,
    expected_goals_for_side,
    score_matrix,
)
from app.main import app
from app.model_store import predict_with_bundle
from app.schemas import FixtureFeatures


def make_features(home_goals: int = 12, away_goals: int = 9) -> FixtureFeatures:
    return FixtureFeatures.model_validate(
        {
            "fixture": {
                "fixture_id": 101,
                "home_team": "Arsenal",
                "away_team": "Chelsea",
                "league": "Premier League",
                "kickoff_at": "2026-12-10T18:00:00Z",
                "data_source": "provider",
            },
            "home": {
                "matches": 10,
                "wins": 6,
                "draws": 2,
                "losses": 2,
                "goals_for": home_goals,
                "goals_against": 8,
                "home_matches": 5,
                "home_goals_for": 8,
                "home_goals_against": 3,
                "away_matches": 5,
                "away_goals_for": 4,
                "away_goals_against": 5,
                "xg_for": 1.42,
                "xg_against": 0.84,
                "corners_for": 6.1,
                "corners_against": 4.2,
                "cards_for": 1.8,
                "cards_against": 2.1,
                "rest_days": 4,
                "injuries": 1,
                "standing_position": 2,
                "points_per_game": 2.0,
            },
            "away": {
                "matches": 10,
                "wins": 4,
                "draws": 3,
                "losses": 3,
                "goals_for": away_goals,
                "goals_against": 11,
                "home_matches": 5,
                "home_goals_for": 6,
                "home_goals_against": 4,
                "away_matches": 5,
                "away_goals_for": 3,
                "away_goals_against": 7,
                "xg_for": 1.01,
                "xg_against": 1.23,
                "corners_for": 5.2,
                "corners_against": 5.8,
                "cards_for": 2.3,
                "cards_against": 1.9,
                "rest_days": 3,
                "injuries": 2,
                "standing_position": 6,
                "points_per_game": 1.5,
            },
            "h2h": {
                "matches": 6,
                "home_wins": 3,
                "draws": 2,
                "away_wins": 1,
                "avg_total_goals": 2.8,
                "avg_home_goals": 1.7,
                "avg_away_goals": 1.1,
            },
            "league": {"avg_home_goals": 1.52, "avg_away_goals": 1.18, "sample_size": 120},
        }
    )


def test_score_matrix_is_normalised_and_dixon_coles_adjusted() -> None:
    matrix = score_matrix(1.6, 1.1, maximum=10, rho=-0.10)

    assert matrix.shape == (11, 11)
    assert matrix.sum() == pytest.approx(1.0, abs=1e-9)
    assert (matrix >= 0).all()
    assert matrix[1, 1] > matrix[2, 2]


def test_form_nudge_is_centred_on_an_average_side() -> None:
    """A 1.3 ppg side must not lose 6% of its goals before any bonus is added."""
    assert _form_factor(1.3) == pytest.approx(1.0)
    assert _form_factor(2.0) > 1.0
    assert _form_factor(0.5) < 1.0


def test_league_average_fixture_keeps_the_league_total_and_reasonable_unders() -> None:
    """Regression guard for the low-total bias behind the losing Under bets.

    Identical league-average sides must produce the competition's real total,
    and the 3.5 line must not look materially safer than the observed rate.
    """
    features = FixtureFeatures.model_validate(
        {
            "fixture": {
                "fixture_id": 202,
                "home_team": "Average FC",
                "away_team": "Average United",
                "league": "Test League",
                "kickoff_at": "2026-12-10T18:00:00Z",
                "data_source": "provider",
            },
            "home": {
                "matches": 10,
                "home_matches": 5,
                "home_goals_for": 8,
                "home_goals_against": 7,
                "away_matches": 5,
                "away_goals_for": 7,
                "away_goals_against": 8,
                "points_per_game": 1.3,
            },
            "away": {
                "matches": 10,
                "home_matches": 5,
                "home_goals_for": 7,
                "home_goals_against": 8,
                "away_matches": 5,
                "away_goals_for": 7,
                "away_goals_against": 8,
                "points_per_game": 1.3,
            },
            "league": {
                "avg_home_goals": 1.62,
                "avg_away_goals": 1.32,
                "avg_total_goals": 2.94,
                "sample_size": 500,
            },
        }
    )

    model = build_goal_model(features)

    assert model.expected_home + model.expected_away == pytest.approx(2.94, abs=0.12)

    markets = {market.code: market for market in build_markets(features, model, quality=0.9)}
    under_35 = next(outcome for outcome in markets["over_under_3_5"].outcomes if outcome.code == "under_3_5")

    # Realised under-3.5 rate in the settled sample is ~67%. The old build
    # reported ~77% because it expected 2.45 goals instead of 2.9.
    assert under_35.probability == pytest.approx(66.5, abs=3.5)


def test_btts_is_anchored_to_the_league_rate() -> None:
    features = make_features()
    features.league.btts_rate = 0.40
    markets = {market.code: market for market in build_markets(features, build_goal_model(features), quality=0.9)}
    yes = next(outcome for outcome in markets["btts"].outcomes if outcome.code == "yes")

    assert yes.probability < 52.0


def test_short_samples_do_not_produce_near_certain_outcomes() -> None:
    """A hot home attack and leaky away defence must not compound into a 90% pick."""
    features = make_features(home_goals=14, away_goals=3)
    features.home.home_matches = 5
    features.home.home_goals_for = 14
    features.home.home_goals_against = 5
    features.away.away_matches = 5
    features.away.away_goals_for = 3
    features.away.away_goals_against = 13

    model = build_goal_model(features)

    assert model.expected_home <= 3.2
    assert model.expected_away <= 3.2
    assert model.home_probability < 0.8


def test_defence_rate_uses_the_goals_conceded_in_the_opposite_venue() -> None:
    """Goal expectancies must not compare home goals against the away base rate."""
    features = make_features()
    features.home.xg_against = None
    features.away.xg_against = None
    league = {"avg_home_goals": 1.5, "avg_away_goals": 1.1}

    # The away side conceded 7 goals in 5 away matches. Those goals were
    # scored by home teams, so the rate is judged against the home base rate.
    _, away_defence = expected_goals_for_side(features.home, features.away, league, "home", features.home)
    expected = _side_rate(features.away.away_goals_against, features.away.away_matches, 1.5) / 1.5

    assert away_defence == pytest.approx(max(0.5, min(2.0, expected)), rel=1e-6)

    # The home side conceded 3 in 5 at home, which away teams scored, so the
    # away base rate is the correct denominator.
    _, home_defence = expected_goals_for_side(features.away, features.home, league, "away", features.away)
    expected = _side_rate(features.home.home_goals_against, features.home.home_matches, 1.1) / 1.1

    assert home_defence == pytest.approx(max(0.5, min(2.0, expected)), rel=1e-6)


def test_outcome_calibration_pulls_extremes_toward_base_rates() -> None:
    calibrated = calibrate_outcomes([0.95, 0.03, 0.02], strength=0.2)

    assert calibrated[0] < 0.95
    assert calibrated[0] > calibrated[1]
    assert calibrated.sum() == pytest.approx(1.0, abs=1e-9)

    league_base = (0.52, 0.24, 0.24)
    league_calibrated = calibrate_outcomes([0.95, 0.03, 0.02], strength=0.2, base_rates=league_base)
    assert league_calibrated[0] > calibrated[0]


def test_incompatible_bundle_reports_statistical_fallback() -> None:
    expected_home, expected_away, outcomes, version, ml_used = predict_with_bundle(
        make_features(),
        {"feature_names": ["stale"], "version": "stale-xgb"},
    )

    assert ml_used is False
    assert version.startswith("betly-poisson-")
    assert expected_home > 0
    assert expected_away > 0
    assert outcomes.sum() == pytest.approx(1.0)


class _StubClassifier:
    classes_ = np.asarray([0, 1, 2])

    def predict_proba(self, x: np.ndarray) -> np.ndarray:
        return np.tile(np.asarray([0.5, 0.3, 0.2]), (len(x), 1))


class _StubRegressor:
    def __init__(self, value: float) -> None:
        self.value = value

    def predict(self, x: np.ndarray) -> np.ndarray:
        return np.full(len(x), self.value)


def test_compatible_bundle_uses_the_ml_layer() -> None:
    """A schema-compatible artifact must actually run the XGBoost blend.

    Regression guard: the blend path previously referenced a feature helper
    that was never imported, so a broad ``except`` swallowed the NameError and
    every prediction silently fell back to the Poisson baseline.
    """
    from app.features import FEATURE_NAMES

    bundle = {
        "version": "stub-xgb",
        "feature_names": FEATURE_NAMES,
        "classifier": _StubClassifier(),
        "home_regressor": _StubRegressor(1.8),
        "away_regressor": _StubRegressor(0.9),
        "outcome_weight": 0.5,
        "goals_weight": 0.5,
    }

    _, _, outcomes, version, ml_used = predict_with_bundle(make_features(), bundle)

    assert ml_used is True
    assert version == "stub-xgb"
    assert outcomes.sum() == pytest.approx(1.0)
    assert outcomes[0] > 0.5


def test_markets_are_consistent_with_the_goal_distribution() -> None:
    features = make_features()
    model = build_goal_model(features)
    markets = {market.code: market for market in build_markets(features, model, quality=0.9)}

    assert {"match_result", "double_chance", "draw_no_bet", "over_under_2_5", "btts", "htft", "correct_score"} <= markets.keys()
    assert "any_team_streak_3" in markets
    any_winner = next(outcome for outcome in markets["any_team_streak_3"].outcomes if outcome.code == "yes")
    home_winner = next(outcome for outcome in markets["home_team_streak_3"].outcomes if outcome.code == "yes")
    away_winner = next(outcome for outcome in markets["away_team_streak_3"].outcomes if outcome.code == "yes")
    assert any_winner.probability >= max(home_winner.probability, away_winner.probability)
    assert any_winner.probability <= min(99.9, home_winner.probability + away_winner.probability)
    assert sum(outcome.probability for outcome in markets["any_team_streak_3"].outcomes) == pytest.approx(100.0, abs=0.05)
    for code in ("home_or_over_2_5", "draw_or_over_2_5", "away_or_over_2_5"):
        assert code in markets
        assert sum(outcome.probability for outcome in markets[code].outcomes) == pytest.approx(100.0, abs=0.05)
    assert "double_chance_under_4_5" in markets
    assert "double_chance_over_4_5" in markets
    assert {outcome.code for outcome in markets["double_chance_under_4_5"].outcomes} == {"home_or_draw", "home_or_away", "draw_or_away"}
    assert {"ht_double_chance", "second_half_double_chance", "multigoals", "second_half_multigoals", "home_multigoals", "away_multigoals", "home_lead_by_one", "away_lead_by_one"} <= markets.keys()
    for code in ("multigoals", "second_half_multigoals", "home_multigoals", "away_multigoals"):
        assert {outcome.code for outcome in markets[code].outcomes} == {"1_3", "2_4", "2_5"}

    result_total = sum(outcome.probability for outcome in markets["match_result"].outcomes)
    assert result_total == pytest.approx(100.0, abs=0.05)

    goals_total = sum(outcome.probability for outcome in markets["over_under_2_5"].outcomes)
    assert goals_total == pytest.approx(100.0, abs=0.05)

    btts_total = sum(outcome.probability for outcome in markets["btts"].outcomes)
    assert btts_total == pytest.approx(100.0, abs=0.05)

    htft_total = sum(outcome.probability for outcome in markets["htft"].outcomes)
    assert htft_total == pytest.approx(100.0, abs=0.05)

    all_outcomes = [outcome for market in markets.values() for outcome in market.outcomes]
    assert all(0 <= outcome.probability <= 100 for outcome in all_outcomes)
    assert all(outcome.explanation for outcome in all_outcomes)
    assert any(outcome.confidence == "high" for outcome in all_outcomes)


def test_overlapping_and_binary_markets_keep_valid_probabilities() -> None:
    model = build_goal_model(make_features())
    markets = {market.code: market for market in build_markets(make_features(), model, quality=0.9)}
    result = {outcome.code: outcome.probability for outcome in markets["match_result"].outcomes}
    double_chance = {outcome.code: outcome.probability for outcome in markets["double_chance"].outcomes}

    assert double_chance["home_or_draw"] == pytest.approx(result["home"] + result["draw"], abs=0.02)
    assert double_chance["home_or_away"] == pytest.approx(result["home"] + result["away"], abs=0.02)
    assert double_chance["draw_or_away"] == pytest.approx(result["draw"] + result["away"], abs=0.02)

    over_under = markets["over_under_0_5"].outcomes
    assert len(over_under) == 2
    assert sum(outcome.probability for outcome in over_under) == pytest.approx(100.0, abs=0.05)


def test_corner_and_card_markets_are_omitted_without_data() -> None:
    features = make_features()
    features.home.corners_for = None
    features.away.cards_for = None

    markets = {market.code for market in build_markets(features, build_goal_model(features), quality=0.9)}

    assert "corners_over_under" not in markets
    assert "cards_over_under" not in markets


def test_health_endpoint() -> None:
    with TestClient(app) as client:
        response = client.get("/health")

    assert response.status_code == 200
    assert response.json()["status"] == "ok"


def test_predict_endpoint_returns_a_full_market_board() -> None:
    with TestClient(app) as client:
        response = client.post("/predict", json={"fixtures": [make_features().model_dump(mode="json")]})

    assert response.status_code == 200
    body = response.json()
    assert len(body["predictions"]) == 1
    prediction = body["predictions"][0]
    assert prediction["fixture_id"] == 101
    assert len(prediction["markets"]) >= 10
    # The flag depends on whether a trained artifact is present, so only its
    # type is guaranteed across environments.
    assert isinstance(prediction["experimental"], bool)


def build_training_matches(count: int = 36) -> list[dict]:
    matches = []
    start = datetime(2025, 1, 1, tzinfo=UTC)

    for index in range(count):
        features = make_features(home_goals=8 + index % 8, away_goals=4 + index % 7)
        features.fixture.fixture_id = 1000 + index
        home_goals = index % 4
        away_goals = (index * 3) % 3

        matches.append(
            {
                "fixture_id": 1000 + index,
                "kickoff_at": (start + timedelta(days=index * 3)).isoformat(),
                "features": features.model_dump(mode="json"),
                "home_goals": home_goals,
                "away_goals": away_goals,
                "ht_home_goals": max(0, home_goals - 1),
                "ht_away_goals": away_goals,
            }
        )

    return matches


def test_training_persists_a_versioned_model(tmp_path: Path, monkeypatch: pytest.MonkeyPatch) -> None:
    monkeypatch.setenv("AI_MODEL_DIR", str(tmp_path))
    reload_settings()

    try:
        with TestClient(app) as client:
            response = client.post("/train", json={"matches": build_training_matches(), "notes": "pytest dataset"})

        assert response.status_code == 200
        body = response.json()
        assert body["trained"] is True
        assert body["samples"] == 36
        assert (tmp_path / "model.joblib").exists()

        with TestClient(app) as client:
            info = client.get("/model").json()

        assert info["trained"] is True
        assert info["samples"] == 36
    finally:
        monkeypatch.delenv("AI_MODEL_DIR", raising=False)
        reload_settings()


def test_training_reports_promotion_decision(tmp_path: Path, monkeypatch: pytest.MonkeyPatch) -> None:
    monkeypatch.setenv("AI_MODEL_DIR", str(tmp_path))
    reload_settings()

    try:
        with TestClient(app) as client:
            first = client.post("/train", json={"matches": build_training_matches(), "notes": "pytest dataset"})
            monkeypatch.setattr(
                "app.model_store.should_promote_candidate",
                lambda candidate, active: (False, "Candidate not promoted in test."),
            )
            before = (tmp_path / "model.joblib").read_bytes()
            second = client.post("/train", json={"matches": build_training_matches(), "notes": "pytest dataset"})
            after = (tmp_path / "model.joblib").read_bytes()

        assert first.status_code == 200
        assert first.json()["promoted"] is True
        assert second.status_code == 200
        assert second.json()["promoted"] is False
        assert "not promoted" in second.json()["message"]
        assert before == after
    finally:
        monkeypatch.delenv("AI_MODEL_DIR", raising=False)
        reload_settings()


def test_promotion_gate_requires_improvement_without_material_regression() -> None:
    from app.model_store import should_promote_candidate

    candidate = {"outcome_log_loss": 1.00, "goals_mae": 0.90}
    active = {"outcome_log_loss": 1.02, "goals_mae": 0.92}

    assert should_promote_candidate(candidate, None)[0] is True
    assert should_promote_candidate(candidate, active)[0] is True
    assert should_promote_candidate(active, candidate)[0] is False

    # A tiny gain in one metric cannot excuse a material regression in the other.
    skewed = {"outcome_log_loss": 0.95, "goals_mae": 0.97}
    assert should_promote_candidate(skewed, active)[0] is False

    # A near-tie with one small improvement and no material regression can
    # replace a stale artifact within tolerance.
    near_tie = {"outcome_log_loss": 1.0199, "goals_mae": 0.9209}
    assert should_promote_candidate(near_tie, active)[0] is True


def test_training_accepts_the_minimum_dataset_size(tmp_path: Path, monkeypatch: pytest.MonkeyPatch) -> None:
    monkeypatch.setenv("AI_MODEL_DIR", str(tmp_path))
    reload_settings()

    with TestClient(app) as client:
        response = client.post("/train", json={"matches": build_training_matches(20), "notes": "minimum sample"})

    assert response.status_code == 200
    assert response.json()["samples"] == 20


def test_feature_matrix_stays_finite_for_extreme_values() -> None:
    from app.features import FEATURE_NAMES, feature_matrix

    features = make_features()
    features.home.xg_for = float("inf")
    features.away.xg_against = float("-inf")

    matrix = feature_matrix(
        [
            type(
                "Match",
                (),
                {
                    "fixture_id": 1,
                    "kickoff_at": None,
                    "features": features,
                    "home_goals": 1,
                    "away_goals": 0,
                },
            )()
        ]
    )

    assert matrix.shape == (1, len(FEATURE_NAMES))
    assert np.isfinite(matrix).all()


def test_walk_forward_backtest_returns_per_fold_metrics() -> None:
    with TestClient(app) as client:
        response = client.post("/backtest", json={"matches": build_training_matches(60), "folds": 3})

    assert response.status_code == 200
    body = response.json()
    assert body["samples"] == 60
    assert len(body["folds"]) >= 1
    assert body["aggregate"]["test_samples"] > 0
    assert all("poisson_log_loss" in fold for fold in body["folds"])
    assert all("brier_score" in fold and "poisson_brier_score" in fold for fold in body["folds"])


def test_training_order_handles_mixed_timezone_awareness() -> None:
    from app.features import ordered_matches

    aware = FixtureFeatures.model_validate(make_features().model_dump(mode="python"))
    naive = FixtureFeatures.model_validate(make_features().model_dump(mode="python"))
    aware.fixture.kickoff_at = datetime(2026, 1, 2, tzinfo=UTC)
    naive.fixture.kickoff_at = datetime(2026, 1, 1)

    class Match:
        def __init__(self, fixture_id: int, kickoff_at: datetime | None, features: FixtureFeatures) -> None:
            self.fixture_id = fixture_id
            self.kickoff_at = kickoff_at
            self.features = features

    ordered = ordered_matches([
        Match(2, aware.fixture.kickoff_at, aware),
        Match(1, naive.fixture.kickoff_at, naive),
    ])

    assert [match.fixture_id for match in ordered] == [1, 2]


def test_generic_sport_model_trains_and_predicts_match_result(tmp_path: Path, monkeypatch: pytest.MonkeyPatch) -> None:
    from app.model_store import load_bundle, model_info, predict_other_sport, train_model
    from app.schemas import TrainRequest, TrainingMatch

    monkeypatch.setenv("AI_MODEL_DIR", str(tmp_path))
    reload_settings()

    try:
        matches = []
        for index in range(30):
            features = make_features()
            features.fixture.fixture_id = 3000 + index
            features.fixture.sport = "basketball"
            features.fixture.home_team = f"Home {index}"
            features.fixture.away_team = f"Away {index}"
            home_score = 110 if index % 2 == 0 else 90
            away_score = 90 if index % 2 == 0 else 110
            matches.append(
                TrainingMatch(
                    fixture_id=3000 + index,
                    features=features,
                    home_goals=home_score,
                    away_goals=away_score,
                )
            )

        result = train_model(TrainRequest(sport="basketball", matches=matches, notes="pytest sport dataset"))

        assert result["sport"] == "basketball"
        assert result["samples"] == 30
        assert (tmp_path / "model-basketball.joblib").exists()

        prediction = predict_other_sport(matches[0].features, load_bundle(sport="basketball"), "basketball")
        market = prediction.markets[0]

        assert market.code == "match_result"
        assert [outcome.code for outcome in market.outcomes] == ["home", "away"]
        assert sum(outcome.probability for outcome in market.outcomes) == pytest.approx(100.0, abs=0.1)
        assert model_info(sport="basketball")["trained"] is True
    finally:
        monkeypatch.delenv("AI_MODEL_DIR", raising=False)
        reload_settings()
