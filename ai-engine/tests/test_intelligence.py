from __future__ import annotations

import warnings
from datetime import UTC, datetime, timedelta
from pathlib import Path

import numpy as np
import pytest
from fastapi.testclient import TestClient

from app import intelligence
from app import model_registry as registry
from app.algorithms import algorithm_catalog, algorithm_supports, fit_model
from app.calibration import (
    classification_metrics,
    expected_calibration_error,
    fit_calibrator,
    normalise_probabilities,
)
from app.config import reload_settings
from app.main import app
from app.monitoring import record_observation
from app.schemas import FixtureFeatures, TrainRequest, TrainingMatch
from app.sports import get_market, sports_overview
from app.validation import LeakageError, chronological_folds, chronological_split, prepare_matches, validate_prediction_request


@pytest.fixture(autouse=True)
def isolated_model_dir(tmp_path: Path, monkeypatch: pytest.MonkeyPatch) -> None:
    monkeypatch.setenv("AI_MODEL_DIR", str(tmp_path / "artifacts"))
    reload_settings()
    registry._BOOTSTRAP_CACHE.clear()
    intelligence._ARTIFACT_CACHE.clear()
    yield
    registry._BOOTSTRAP_CACHE.clear()
    intelligence._ARTIFACT_CACHE.clear()
    monkeypatch.delenv("AI_MODEL_DIR", raising=False)
    reload_settings()


def _features(sport: str, strength_home: float, strength_away: float, fixture_id: int) -> FixtureFeatures:
    kickoff = (datetime(2025, 1, 1, tzinfo=UTC) + timedelta(days=max(0, fixture_id - 1000))).isoformat()
    payload = {
        "fixture": {
            "fixture_id": fixture_id,
            "home_team": f"Home {fixture_id}",
            "away_team": f"Away {fixture_id}",
            "league": f"{sport.title()} League",
            "sport": sport,
            "kickoff_at": kickoff,
            "data_source": "provider",
        },
        "home": {
            "matches": 10,
            "wins": int(round(strength_home * 8)),
            "draws": 1,
            "losses": 9 - int(round(strength_home * 8)),
            "goals_for": int(round(strength_home * 25) + 5),
            "goals_against": int(round((1 - strength_home) * 20) + 3),
            "home_matches": 5,
            "home_goals_for": int(round(strength_home * 15) + 2),
            "home_goals_against": int(round((1 - strength_home) * 10) + 1),
            "away_matches": 5,
            "away_goals_for": int(round(strength_home * 10) + 2),
            "away_goals_against": int(round((1 - strength_home) * 10) + 2),
            "home_wins": int(round(strength_home * 5)),
            "away_wins": int(round(strength_home * 4)),
            "points_per_game": round(0.3 + 2.5 * strength_home, 2),
        },
        "away": {
            "matches": 10,
            "wins": int(round(strength_away * 8)),
            "draws": 1,
            "losses": 9 - int(round(strength_away * 8)),
            "goals_for": int(round(strength_away * 25) + 5),
            "goals_against": int(round((1 - strength_away) * 20) + 3),
            "home_matches": 5,
            "home_goals_for": int(round(strength_away * 10) + 2),
            "home_goals_against": int(round((1 - strength_away) * 10) + 2),
            "away_matches": 5,
            "away_goals_for": int(round(strength_away * 15) + 2),
            "away_goals_against": int(round((1 - strength_away) * 10) + 1),
            "home_wins": int(round(strength_away * 4)),
            "away_wins": int(round(strength_away * 5)),
            "points_per_game": round(0.3 + 2.5 * strength_away, 2),
        },
        "h2h": {"matches": 0},
        "league": {
            "avg_home_goals": 1.5,
            "avg_away_goals": 1.2,
            "avg_total_goals": 2.7,
            "sample_size": 100,
            "home_win_rate": 0.44,
            "draw_rate": 0.26,
        },
    }
    return FixtureFeatures.model_validate(payload)


def make_matches(sport: str = "football", count: int = 120, seed: int = 3) -> list[TrainingMatch]:
    rng = np.random.default_rng(seed)
    matches: list[TrainingMatch] = []
    for index in range(count):
        home_strength = float(rng.uniform(0.05, 0.95))
        away_strength = float(rng.uniform(0.05, 0.95))
        if sport == "football":
            home_score = int(rng.poisson(0.4 + 2.2 * home_strength))
            away_score = int(rng.poisson(0.4 + 2.2 * away_strength))
        else:
            home_score = max(0, int(90 + 30 * home_strength - 10 * away_strength + rng.normal(0, 5)))
            away_score = max(0, int(90 + 30 * away_strength - 10 * home_strength + rng.normal(0, 5)))
            if home_score == away_score:
                home_score += 1
        fixture_id = 1000 + index
        features = _features(sport, home_strength, away_strength, fixture_id)
        kickoff = datetime(2025, 1, 1, tzinfo=UTC) + timedelta(days=index)
        matches.append(
            TrainingMatch(
                fixture_id=fixture_id,
                kickoff_at=kickoff,
                features=features,
                home_goals=home_score,
                away_goals=away_score,
                ht_home_goals=max(0, home_score - 1) if sport == "football" else None,
                ht_away_goals=away_score if sport == "football" else None,
            )
        )
    return matches


def test_sport_market_catalog_covers_all_sports_and_requested_markets() -> None:
    overview = sports_overview()["sports"]
    assert set(overview) == {"football", "basketball", "tennis", "table_tennis", "boxing", "darts", "rugby", "ice_hockey", "cricket"}

    expected_markets = {
        "football": {"match_result", "double_chance", "btts", "over_under_2_5", "correct_score", "ht_result"},
        "basketball": {"match_result", "point_spread", "total_points", "team_points", "player_points", "player_rebounds", "player_assists"},
        "tennis": {"match_result", "set_winner", "total_games", "total_sets", "game_handicap", "aces", "double_faults"},
        "table_tennis": {"match_result", "total_points", "point_spread"},
        "boxing": {"match_result"},
        "darts": {"match_result", "first_leg_checkout_total"},
        "rugby": {"match_result", "handicap", "total_points", "team_points", "winning_margin", "total_tries"},
        "ice_hockey": {"match_result", "puck_line", "total_goals", "team_goals", "period_results", "player_shots"},
        "cricket": {"match_result", "innings_winner", "total_runs", "team_runs", "total_wickets", "player_runs", "player_wickets", "over_predictions"},
    }
    for sport, markets in expected_markets.items():
        actual = {market["code"] for market in overview[sport]["markets"]}
        assert markets <= actual

    # Markets without the underlying provider statistics are registered as
    # non-trainable instead of being trained on fabricated targets.
    assert get_market("basketball", "player_points").trainable is False
    assert "player_statistics" in get_market("basketball", "player_points").requires
    assert get_market("football", "btts").trainable is True

    catalog = {entry["key"]: entry for entry in algorithm_catalog()}
    for required in (
        "xgboost",
        "lightgbm",
        "catboost",
        "logistic_regression",
        "linear_regression",
        "ridge_regression",
        "lasso_regression",
        "elastic_net",
        "random_forest",
        "extra_trees",
        "mlp",
        "deep_neural_network",
        "lstm",
        "gru",
        "transformer",
    ):
        assert required in catalog
    assert algorithm_supports("logistic_regression", "classification") is True
    assert algorithm_supports("logistic_regression", "regression") is False
    assert algorithm_supports("ridge_regression", "regression") is True
    assert algorithm_supports("random_forest", "classification") is True
    assert algorithm_supports("random_forest", "regression") is True


def test_every_available_algorithm_trains_and_predicts(tmp_path: Path) -> None:
    import joblib

    rng = np.random.default_rng(11)
    x = rng.normal(size=(80, 5))
    y_class = (x[:, 0] + 0.5 * x[:, 1] > 0).astype(int) + (x[:, 2] > 0.8).astype(int)
    y_class = np.clip(y_class, 0, 2)
    y_reg = 1.5 * x[:, 0] - 0.7 * x[:, 1] + 2.0

    for entry in algorithm_catalog():
        if not entry["available"]:
            continue
        for task in entry["tasks"]:
            with warnings.catch_warnings():
                warnings.simplefilter("ignore")
                if task == "classification":
                    model = fit_model(entry["key"], "classification", x, y_class, feature_names=["f1"], class_count=3)
                    probs = model.predict_proba(x[:5])
                    assert probs.shape == (5, 3)
                    assert np.allclose(probs.sum(axis=1), 1.0, atol=1e-6)
                    assert classification_metrics(y_class, model.predict_proba(x))["log_loss"] is not None
                else:
                    model = fit_model(entry["key"], "regression", x, y_reg, feature_names=["f1"])
                    predictions = model.predict(x[:5])
                    assert predictions.shape == (5,)
                    assert np.isfinite(predictions).all()
                if entry["family"] == "sequence":
                    restored_path = tmp_path / f"{entry['key']}-{task}.joblib"
                    joblib.dump(model, restored_path)
                    restored = joblib.load(restored_path)
                    if task == "classification":
                        assert np.allclose(
                            restored.predict_proba(x[:5]),
                            model.predict_proba(x[:5]),
                            atol=1e-6,
                        )
                    else:
                        assert np.allclose(restored.predict(x[:5]), model.predict(x[:5]), atol=1e-6)

    sequence = [entry for entry in algorithm_catalog() if entry["family"] == "sequence"]
    assert {entry["key"] for entry in sequence} == {"lstm", "gru", "transformer"}
    assert all(entry["available"] is True for entry in sequence)


def test_probability_calibration_normalises_and_reduces_overconfidence() -> None:
    rng = np.random.default_rng(5)
    n = 400
    true_probability = np.full(n, 0.5)
    y = rng.binomial(1, true_probability)
    overconfident = np.column_stack([np.full(n, 0.92), np.full(n, 0.08)])
    before = expected_calibration_error(y, overconfident)

    for method in ("platt", "isotonic", "temperature"):
        calibrator = fit_calibrator(y, overconfident, method)
        calibrated = calibrator.transform(overconfident)
        assert np.allclose(calibrated.sum(axis=1), 1.0, atol=1e-6)
        assert (calibrated >= 0).all() and (calibrated <= 1).all()
        if method in {"platt", "isotonic"}:
            assert expected_calibration_error(y, calibrated) <= before
        assert calibrator.method == method

    multiclass = normalise_probabilities([[0.5, 0.3, 0.2], [0.2, 0.5, 0.3]])
    assert np.allclose(multiclass.sum(axis=1), 1.0)


def test_candidate_training_registers_complete_metadata_and_independent_markets() -> None:
    matches = make_matches("football", 120)
    record = intelligence.train_candidate(
        "football",
        "match_result",
        "logistic_regression",
        matches,
        min_eval_samples=20,
    )

    required_fields = [
        "model_id",
        "algorithm",
        "version",
        "sport",
        "markets",
        "dataset_version",
        "training_date",
        "training_duration_ms",
        "features_used",
        "hyperparameters",
        "validation_metrics",
        "calibration_metrics",
        "artifact_path",
        "status",
    ]
    assert all(field in record for field in required_fields)
    assert record["sport"] == "football"
    assert record["market"] == "match_result"
    assert record["status"] == registry.CHALLENGER
    assert record["dataset_version"].startswith("ds_")
    assert record["features_used"]
    assert record["training_duration_ms"] >= 0
    artifact = registry.resolve_artifact_path(record)
    assert artifact is not None and artifact.exists()
    metrics = record["validation_metrics"]
    for metric in ("log_loss", "brier_score", "accuracy", "precision", "recall", "f1", "calibration_error", "samples"):
        assert metrics.get(metric) is not None
    assert record["calibration_metrics"]["ece_after"] is not None
    assert record["promotion_recommendation"]["recommended"] is True
    assert record["promotion_recommendation"]["checks"]["sufficient_samples"] is True

    binary = intelligence.train_candidate("football", "btts", "xgboost", matches, min_eval_samples=20)
    assert binary["outcome_codes"] == ["yes", "no"]
    binary_metrics = binary["validation_metrics"]
    assert binary_metrics["log_loss"] is not None
    assert len(binary["validation_metrics"]) > 0

    totals = intelligence.train_candidate("basketball", "total_points", "ridge_regression", make_matches("basketball", 120), min_eval_samples=20)
    assert totals["market"] == "total_points"
    assert totals["task"] == "regression"
    assert totals["validation_metrics"]["mae"] is not None
    assert totals["validation_metrics"]["rmse"] is not None
    assert totals["validation_metrics"]["r2"] is not None
    assert totals["sport"] == "basketball"

    # Models are registered independently per sport and market.
    assert len({record["artifact_path"], binary["artifact_path"], totals["artifact_path"]}) == 3
    assert registry.list_models(sport="basketball", market="total_points")


def test_model_comparison_reports_required_metrics_and_ranks_by_loss() -> None:
    matches = make_matches("football", 100)
    # Attach reliable odds snapshots on the last rows so betting metrics can be evaluated.
    for index, match in enumerate(matches):
        if index % 2 == 0:
            match.features.market.available = True
            match.features.market.home_odds = 2.1
            match.features.market.draw_odds = 3.3
            match.features.market.away_odds = 3.4
            match.features.market.closing_home_odds = 2.0
            match.features.market.closing_draw_odds = 3.4
            match.features.market.closing_away_odds = 3.5

    comparison = intelligence.compare_algorithms(
        "football",
        "match_result",
        matches,
        ["xgboost", "logistic_regression", "random_forest", "ridge_regression"],
        folds=3,
    )
    assert comparison["samples"] == 100
    assert comparison["ranking"][0] in {"xgboost", "logistic_regression", "random_forest"}
    by_algorithm = {result["algorithm"]: result for result in comparison["algorithms"]}
    assert by_algorithm["ridge_regression"]["available"] is False
    for key in ("xgboost", "logistic_regression", "random_forest"):
        metrics = by_algorithm[key]["metrics"]
        assert metrics["samples"] > 0
        for metric in ("log_loss", "brier_score", "accuracy", "precision", "recall", "f1", "calibration_error"):
            assert metric in metrics
        assert by_algorithm[key]["rank"] >= 1

    betting = by_algorithm["xgboost"]["metrics"]["betting_metrics"]
    assert betting["available"] is True
    assert betting["evaluated_predictions"] > 0
    for key in ("roi", "yield", "max_drawdown", "clv"):
        assert key in betting

    regression = intelligence.compare_algorithms(
        "basketball",
        "total_points",
        make_matches("basketball", 100),
        ["ridge_regression", "linear_regression", "xgboost", "logistic_regression"],
        folds=3,
    )
    by_reg = {result["algorithm"]: result for result in regression["algorithms"]}
    assert by_reg["logistic_regression"]["available"] is False
    assert regression["ranking"]
    for key in ("ridge_regression", "linear_regression", "xgboost"):
        metrics = by_reg[key]["metrics"]
        for metric in ("mae", "rmse", "r2", "samples"):
            assert metric in metrics

    # Registry has stored the comparison for admin history.
    assert registry.list_comparisons()


def test_data_leakage_guards_dedupe_folds_and_separate_in_play_pipeline() -> None:
    matches = make_matches("football", 60)
    duplicate_free = prepare_matches(matches + [matches[0]])
    assert duplicate_free.removed_duplicates == 1

    conflicting = matches[0].model_copy(deep=True)
    conflicting.home_goals += 3
    with pytest.raises(LeakageError):
        prepare_matches([matches[0], conflicting])

    leaking = matches[0].model_copy(deep=True)
    leaking.prediction_timestamp = leaking.kickoff_at + timedelta(hours=1)
    with pytest.raises(LeakageError):
        prepare_matches([leaking])

    in_play = matches[0].model_copy(deep=True)
    in_play.features.fixture.pipeline = "in_play"
    in_play.features.fixture.event_timestamp = None
    with pytest.raises(LeakageError):
        prepare_matches([in_play])
    in_play.features.fixture.event_timestamp = in_play.kickoff_at + timedelta(minutes=30)
    prepared_in_play = prepare_matches([in_play])
    assert len(prepared_in_play.matches) == 1
    with pytest.raises(LeakageError):
        validate_prediction_request([matches[0].features, in_play.features], "pre_match")

    train, validation = chronological_split(matches, validation_fraction=0.2)
    assert max(match.kickoff_at for match in train) <= min(match.kickoff_at for match in validation)  # type: ignore[operator]
    train_ids = {match.fixture_id for match in train}
    validation_ids = {match.fixture_id for match in validation}
    assert train_ids.isdisjoint(validation_ids)

    for fold_train, fold_test in chronological_folds(matches, folds=4):
        assert max(match.kickoff_at for match in fold_train) <= min(match.kickoff_at for match in fold_test)  # type: ignore[operator]
        assert {m.fixture_id for m in fold_train}.isdisjoint({m.fixture_id for m in fold_test})

    with TestClient(app) as client:
        payload = {
            "fixtures": [matches[0].features.model_dump(mode="json")],
            "pipeline": "in_play",
        }
        payload["fixtures"][0]["fixture"]["pipeline"] = "in_play"
        payload["fixtures"][0]["fixture"]["event_timestamp"] = None
        response = client.post("/predict", json=payload)
        assert response.status_code == 422
        payload["fixtures"][0]["fixture"]["event_timestamp"] = (datetime(2025, 1, 1, tzinfo=UTC) + timedelta(minutes=20)).isoformat()
        response = client.post("/predict", json=payload)
        assert response.status_code == 422
        assert "separate" in response.json()["detail"].lower()

        # Repeated fixture ids in the training endpoint are deduplicated, and conflicting duplicates fail.
        response = client.post(
            "/intelligence/candidates",
            json={
                "sport": "basketball",
                "market": "total_points",
                "algorithms": ["ridge_regression"],
                "matches": [m.model_dump(mode="json") for m in make_matches("basketball", 30, seed=9)] + [make_matches("basketball", 30, seed=9)[0].model_dump(mode="json")],
                "min_eval_samples": 5,
            },
        )
        assert response.status_code == 200
        assert response.json()["trained"] == 1


def test_champion_challenger_promotion_approval_rollback_and_serving() -> None:
    legacy_matches = make_matches("basketball", 30, seed=1)
    matches = make_matches("basketball", 120, seed=2)

    with TestClient(app) as client:
        # Create the incumbent legacy XGBoost generic model through the preserved /train path.
        legacy_response = client.post(
            "/train",
            json={"sport": "basketball", "matches": [m.model_dump(mode="json") for m in legacy_matches], "notes": "pytest legacy dataset"},
        )
        assert legacy_response.status_code == 200
        legacy_bundle_path = Path(registry._settings().model_dir) / "model-basketball.joblib"
        assert legacy_bundle_path.exists()
        legacy_bytes = legacy_bundle_path.read_bytes()
        incumbent = registry.get_production("basketball", "match_result")
        assert incumbent is not None
        assert incumbent["model_type"] == "legacy_bundle"
        assert incumbent["algorithm"] == "xgboost"

        candidate_response = client.post(
            "/intelligence/candidates",
            json={
                "sport": "basketball",
                "market": "match_result",
                "algorithms": ["logistic_regression"],
                "matches": [m.model_dump(mode="json") for m in matches],
                "min_eval_samples": 20,
            },
        )
        assert candidate_response.status_code == 200
        candidate_summary = candidate_response.json()["results"][0]
        candidate_id = candidate_summary["model_id"]
        assert candidate_summary["promotion_recommendation"]["recommended"] is True

        # Admin approval is mandatory and the promotion gate is enforced.
        missing_approval = client.post("/intelligence/promote", json={"model_id": candidate_id, "approved_by": ""})
        assert missing_approval.status_code == 422
        promoted = client.post(
            "/intelligence/promote",
            json={"model_id": candidate_id, "approved_by": "admin@betly.test", "reason": "validated improvement"},
        )
        assert promoted.status_code == 200
        assert promoted.json()["model"]["status"] == "production"
        assert promoted.json()["model"]["approved_by"] == "admin@betly.test"
        assert registry.get_production("basketball", "match_result")["model_id"] == candidate_id
        assert legacy_bundle_path.read_bytes() == legacy_bytes

        # Serving uses the promoted calibrated model and outputs valid 100% probabilities.
        fixture = matches[0].features.model_copy(deep=True)
        fixture.fixture.fixture_id = 777001
        fixture.fixture.pipeline = "pre_match"
        prediction_response = client.post("/predict", json={"fixtures": [fixture.model_dump(mode="json")]})
        assert prediction_response.status_code == 200
        prediction = prediction_response.json()["predictions"][0]
        assert candidate_id in prediction["model_version"]
        match_market = next(market for market in prediction["markets"] if market["code"] == "match_result")
        outcomes = match_market["outcomes"]
        assert [outcome["code"] for outcome in outcomes] == ["home", "away"]
        assert sum(outcome["probability"] for outcome in outcomes) == pytest.approx(100.0, abs=0.05)

        # Immediate rollback restores the incumbent XGBoost production model.
        rollback = client.post(
            "/intelligence/rollback",
            json={"sport": "basketball", "market": "match_result", "rolled_back_by": "admin@betly.test", "reason": "rollback test"},
        )
        assert rollback.status_code == 200
        assert rollback.json()["model"]["model_id"] == incumbent["model_id"]
        assert rollback.json()["model"]["status"] == "production"
        assert registry.get_production("basketball", "match_result")["model_type"] == "legacy_bundle"


def test_challenger_with_insufficient_samples_cannot_be_promoted() -> None:
    matches = make_matches("football", 80, seed=4)
    with TestClient(app) as client:
        response = client.post(
            "/intelligence/candidates",
            json={
                "sport": "football",
                "market": "match_result",
                "algorithms": ["xgboost"],
                "matches": [m.model_dump(mode="json") for m in matches],
                "min_eval_samples": 500,
            },
        )
        assert response.status_code == 200
        result = response.json()["results"][0]
        assert result["promotion_recommendation"]["recommended"] is False
        assert "Insufficient" in result["promotion_recommendation"]["reasons"][0]

        rejected = client.post(
            "/intelligence/promote",
            json={"model_id": result["model_id"], "approved_by": "admin@betly.test"},
        )
        assert rejected.status_code == 422
        assert "cannot be promoted" in rejected.json()["detail"]

        rejection = client.post(
            "/intelligence/reject",
            json={"model_id": result["model_id"], "rejected_by": "admin@betly.test", "reason": "failed gate"},
        )
        assert rejection.status_code == 200
        assert rejection.json()["model"]["status"] == "deprecated"


def test_ensemble_engine_requires_validation_improvement_and_serves_probabilities() -> None:
    matches = make_matches("football", 120, seed=6)
    first = intelligence.train_candidate("football", "match_result", "xgboost", matches, min_eval_samples=20)
    second = intelligence.train_candidate("football", "match_result", "logistic_regression", matches, min_eval_samples=20)

    with TestClient(app) as client:
        response = client.post(
            "/intelligence/ensembles",
            json={
                "sport": "football",
                "market": "match_result",
                "name": "Football 1X2 blend",
                "method": "weighted_probability_average",
                "member_ids": [first["model_id"], second["model_id"]],
                "matches": [m.model_dump(mode="json") for m in matches],
                "min_eval_samples": 20,
            },
        )
        assert response.status_code == 200
        ensemble = response.json()["ensemble"]
        assert ensemble["model_type"] == "ensemble"
        assert set(ensemble["member_ids"]) == {first["model_id"], second["model_id"]}
        assert sum(ensemble["weights"]) == pytest.approx(1.0, abs=1e-6)
        assert sum(ensemble["member_weights"].values()) == pytest.approx(1.0, abs=1e-5)
        checks = ensemble["promotion_recommendation"]["checks"]
        assert checks["best_component_score"] is not None
        assert checks["ensemble_score"] is not None
        if ensemble["promotion_recommendation"]["recommended"]:
            assert checks["ensemble_score"] < checks["best_component_score"]
            assert ensemble["status"] == "challenger"
        else:
            assert ensemble["status"] == "trained"
            assert not ensemble["promotion_recommendation"]["recommended"]

        served = intelligence.predict_market_record(ensemble, matches[0].features)
        assert served["task"] == "classification"
        assert len(served["probabilities"]) == 3
        assert sum(served["probabilities"]) == pytest.approx(1.0, abs=1e-6)

        # Two near-identical models are highly correlated and must not be recommended.
        clone_a = intelligence.train_candidate("football", "match_result", "random_forest", matches, min_eval_samples=20)
        clone_b = intelligence.train_candidate("football", "match_result", "random_forest", matches, min_eval_samples=20)
        correlated = client.post(
            "/intelligence/ensembles",
            json={
                "sport": "football",
                "market": "match_result",
                "name": "Correlated forest blend",
                "method": "soft_voting",
                "member_ids": [clone_a["model_id"], clone_b["model_id"]],
                "matches": [m.model_dump(mode="json") for m in matches],
                "min_eval_samples": 20,
            },
        )
        assert correlated.status_code == 200
        correlated_body = correlated.json()["ensemble"]
        assert correlated_body["promotion_recommendation"]["checks"]["high_correlation"] is True
        assert correlated_body["promotion_recommendation"]["recommended"] is False
        assert correlated_body["status"] == "trained"

        # Stacking and meta-learning produce a usable ensemble artifact.
        stacked = client.post(
            "/intelligence/ensembles",
            json={
                "sport": "football",
                "market": "match_result",
                "name": "Stacked 1X2",
                "method": "stacking",
                "member_ids": [first["model_id"], second["model_id"]],
                "matches": [m.model_dump(mode="json") for m in matches],
                "min_eval_samples": 20,
            },
        )
        assert stacked.status_code == 200
        stacked_served = intelligence.predict_market_record(stacked.json()["ensemble"], matches[0].features)
        assert sum(stacked_served["probabilities"]) == pytest.approx(1.0, abs=1e-6)


def test_monitoring_drift_feedback_and_degradation_detection() -> None:
    matches = make_matches("football", 120, seed=8)
    candidate = intelligence.train_candidate("football", "match_result", "xgboost", matches, min_eval_samples=20)
    promoted = registry.promote_model(candidate["model_id"], approved_by="admin@betly.test")

    with TestClient(app) as client:
        fixture = matches[0].features.model_copy(deep=True)
        fixture.fixture.fixture_id = 888001
        prediction_response = client.post("/predict", json={"fixtures": [fixture.model_dump(mode="json")]})
        assert prediction_response.status_code == 200

        # Inject settled live feedback that is much worse than validation.
        feedback_rows = [
            {"accuracy": 0.25, "log_loss": 2.4, "brier_score": 1.1, "calibration_error": 0.2, "samples": 20, "settled_at": "2026-12-20T10:00:00Z"},
            {"accuracy": 0.20, "log_loss": 2.5, "brier_score": 1.2, "calibration_error": 0.22, "samples": 20, "settled_at": "2026-12-21T10:00:00Z"},
        ]
        feedback = client.post("/intelligence/feedback", json={"model_id": promoted["model_id"], "rows": feedback_rows})
        assert feedback.status_code == 200

        # Inject drifted feature observations compared with the training baseline.
        feature_names = promoted["features_used"]
        baseline = promoted["feature_baseline"]
        shifted = [float(baseline[name]["mean"]) + 25.0 for name in feature_names]
        for _ in range(15):
            record_observation("football", promoted["model_id"], feature_names, shifted)

        monitor = client.get("/intelligence/monitor")
        assert monitor.status_code == 200
        body = monitor.json()
        assert body["overview"]["production_models"] >= 1
        entry = next(item for item in body["monitoring"] if item["model_id"] == promoted["model_id"])
        assert entry["live_metrics"]["samples"] == 40
        assert entry["degradation"]["degraded"] is True
        assert entry["degradation"]["status"] == "degraded"
        assert entry["feature_drift"]["available"] is True
        assert entry["data_drift"]["available"] is True
        assert entry["data_drift"]["status"] in {"watch", "drift_detected"}
        assert body["deployments"]


def test_basketball_prediction_includes_team_markets_with_valid_probabilities() -> None:
    features = make_matches("basketball", 2, seed=33)[0].features
    features.market.available = True
    features.market.point_spread_line = -7.5
    features.market.points_total_line = 155.5
    features.market.home_team_points_line = 74.5
    with TestClient(app) as client:
        response = client.post(
            "/predict",
            json={"fixtures": [features.model_dump(mode="json")]},
        )

    assert response.status_code == 200
    prediction = response.json()["predictions"][0]
    markets = {market["code"]: market for market in prediction["markets"]}
    assert {"match_result", "point_spread", "total_points", "team_points"} <= markets.keys()
    for code in ("match_result", "point_spread", "total_points", "team_points"):
        outcomes = markets[code]["outcomes"]
        assert len(outcomes) >= 2
        assert sum(outcome["probability"] for outcome in outcomes) == pytest.approx(100.0, abs=0.05)
        assert all(0 < outcome["probability"] < 100 for outcome in outcomes)

    spread_labels = [outcome["label"] for outcome in markets["point_spread"]["outcomes"]]
    assert spread_labels == ["Home +7.5", "Away -7.5"]
    assert all(outcome["line"] == -7.5 for outcome in markets["point_spread"]["outcomes"])
    assert markets["total_points"]["outcomes"][0]["label"] == "Over 155.5"
    assert markets["total_points"]["outcomes"][0]["line"] == 155.5
    assert markets["team_points"]["outcomes"][0]["label"] == "Over 74.5"
    assert markets["team_points"]["outcomes"][0]["line"] == 74.5


def test_sequence_model_trains_registers_and_serves() -> None:
    matches = make_matches("football", 90, seed=17)
    record = intelligence.train_candidate(
        "football",
        "match_result",
        "lstm",
        matches,
        min_eval_samples=10,
    )
    assert record["algorithm"] == "lstm"
    assert record["status"] == registry.CHALLENGER
    assert record["validation_metrics"]["log_loss"] is not None
    assert registry.resolve_artifact_path(record).exists()
    assert record["promotion_recommendation"]["recommended"] is True
    registry.promote_model(record["model_id"], approved_by="admin@betly.test")

    served = intelligence.predict_market_record(record, matches[0].features)
    assert served["task"] == "classification"
    assert served["algorithm"] == "lstm"
    assert len(served["probabilities"]) == 3
    assert sum(served["probabilities"]) == pytest.approx(1.0, abs=1e-6)


def test_regression_market_is_served_through_predict_after_promotion() -> None:
    matches = make_matches("basketball", 120, seed=12)
    candidate = intelligence.train_candidate("basketball", "total_points", "ridge_regression", matches, min_eval_samples=20)
    assert candidate["task"] == "regression"
    assert candidate["promotion_recommendation"]["recommended"] is True
    registry.promote_model(candidate["model_id"], approved_by="admin@betly.test")

    fixture = matches[0].features.model_copy(deep=True)
    fixture.fixture.fixture_id = 991001
    fixture.fixture.pipeline = "pre_match"
    with TestClient(app) as client:
        response = client.post("/predict", json={"fixtures": [fixture.model_dump(mode="json")]})

    assert response.status_code == 200
    prediction = response.json()["predictions"][0]
    total_points = next(market for market in prediction["markets"] if market["code"] == "total_points")
    assert [outcome["code"] for outcome in total_points["outcomes"]] == ["over", "under"]
    assert sum(outcome["probability"] for outcome in total_points["outcomes"]) == pytest.approx(100.0, abs=0.05)
    assert all(0 <= outcome["probability"] <= 100 for outcome in total_points["outcomes"])
    assert "ridge_regression" in prediction["model_version"]


def test_hyperparameter_tuning_returns_best_configuration_without_touching_production() -> None:
    matches = make_matches("football", 100, seed=14)
    with TestClient(app) as client:
        response = client.post(
            "/intelligence/tune",
            json={
                "sport": "football",
                "market": "match_result",
                "algorithm": "logistic_regression",
                "matches": [m.model_dump(mode="json") for m in matches],
            },
        )

    assert response.status_code == 200
    tuning = response.json()["tuning"]
    assert tuning["algorithm"] == "logistic_regression"
    assert tuning["best_hyperparameters"]
    assert len(tuning["trials"]) >= 3
    assert all(trial["status"] == "completed" for trial in tuning["trials"])
    assert tuning["objective"] == "log_loss + brier_score"
    assert registry.get_production("football", "match_result") is None


def test_sport_specific_statistical_baselines_are_distinct_and_valid() -> None:
    from app.statistical_models import statistical_baseline

    baselines = {}
    for sport in ("basketball", "tennis", "rugby", "ice_hockey", "cricket"):
        features = make_matches(sport, 2, seed=21)[0].features
        baseline = statistical_baseline(features, sport)
        baselines[sport] = baseline
        assert baseline.probabilities.sum() == pytest.approx(1.0, abs=1e-9)
        assert (baseline.probabilities >= 0).all()
        assert baseline.expected_home > 0 and baseline.expected_away > 0
        assert baseline.model_name

    assert baselines["basketball"].model_name == "possession_efficiency"
    assert baselines["tennis"].model_name == "surface_adjusted_strength"
    assert baselines["rugby"].model_name == "team_strength_scoring_distribution"
    assert baselines["ice_hockey"].model_name == "goal_distribution_goalie_adjusted"
    assert baselines["cricket"].model_name == "innings_run_rate"
    assert len(baselines["basketball"].probabilities) == 2
    assert len(baselines["rugby"].probabilities) == 3
    assert len(baselines["cricket"].probabilities) == 3


def test_legacy_artifact_bootstrap_keeps_existing_xgboost_operational() -> None:
    matches = make_matches("tennis", 40, seed=5)
    legacy = TrainRequest(sport="tennis", matches=matches, notes="legacy bootstrap test")
    from app.model_store import train_model

    bundle = train_model(legacy)
    path = Path(registry._settings().model_dir) / "model-tennis.joblib"
    original = path.read_bytes()

    registry._BOOTSTRAP_CACHE.clear()
    registry.bootstrap_legacy_models(force=True)
    production = registry.get_production("tennis", "match_result")
    assert production is not None
    assert production["model_type"] == "legacy_bundle"
    assert production["is_incumbent"] is True
    assert production["status"] == "production"
    assert registry.resolve_artifact_path(production) == path
    assert path.read_bytes() == original
    assert production["version"] == bundle["version"]
    assert production["validation_metrics"] == bundle["metrics"]


def test_basketball_free_throws_and_first_half_total_markets_are_available() -> None:
    from app.features import (
        BASKETBALL_FREE_THROWS_FEATURE_NAMES,
        basketball_free_throws_feature_vector,
    )
    from app.sports import extract_target
    from app.statistical_models import basketball_market_predictions

    features = _features("basketball", 0.7, 0.4, 1201)
    payload = features.model_dump(mode="json")
    payload["league"]["avg_total_free_throws"] = 36.0
    payload["home"].update(
        {
            "free_throws_for": 180,
            "free_throws_against": 150,
            "free_throw_matches": 10,
            "recent_free_throws_for": 18.5,
        }
    )
    payload["away"].update(
        {
            "free_throws_for": 160,
            "free_throws_against": 170,
            "free_throw_matches": 10,
            "recent_free_throws_for": 16.0,
        }
    )
    enriched = FixtureFeatures.model_validate(payload)
    vector = basketball_free_throws_feature_vector(enriched)

    assert len(vector) == len(BASKETBALL_FREE_THROWS_FEATURE_NAMES)
    assert np.isfinite(vector).all()

    match = TrainingMatch(
        fixture_id=1301,
        kickoff_at=datetime(2026, 12, 1, tzinfo=UTC),
        features=enriched,
        home_goals=95,
        away_goals=88,
        ht_home_goals=48,
        ht_away_goals=42,
        stats={"total_free_throws": 37.0},
    )
    assert extract_target(match, "basketball", "total_free_throws") == 37.0
    assert extract_target(match, "basketball", "ht_total_points") == 90.0

    markets = {market.code: market for market in basketball_market_predictions(enriched, 0.8)}
    assert "total_free_throws" in markets
    assert "ht_total_points" in markets
    for code in ("total_free_throws", "ht_total_points"):
        assert [outcome.code for outcome in markets[code].outcomes] == ["over", "under"]
        assert sum(outcome.probability for outcome in markets[code].outcomes) == pytest.approx(100.0, abs=0.05)


def test_table_tennis_point_and_handicap_markets_use_rally_features() -> None:
    from app.features import TABLE_TENNIS_FEATURE_NAMES, table_tennis_feature_vector
    from app.sports import extract_target
    from app.statistical_models import statistical_baseline, table_tennis_market_predictions

    features = _features("table_tennis", 0.7, 0.4, 1401)
    payload = features.model_dump(mode="json")
    payload["league"]["avg_total_table_tennis_points"] = 74.7
    payload["home"].update(
        {
            "rally_points_for": 780,
            "rally_points_against": 690,
            "rally_matches": 10,
            "recent_rally_points_for": 80.2,
        }
    )
    payload["away"].update(
        {
            "rally_points_for": 710,
            "rally_points_against": 720,
            "rally_matches": 10,
            "recent_rally_points_for": 69.4,
        }
    )
    enriched = FixtureFeatures.model_validate(payload)
    vector = table_tennis_feature_vector(enriched)

    assert len(vector) == len(TABLE_TENNIS_FEATURE_NAMES)
    assert np.isfinite(vector).all()
    baseline = statistical_baseline(enriched, "table_tennis")
    assert baseline.model_name == "rally_point_strength"
    assert baseline.probabilities.sum() == pytest.approx(1.0, abs=1e-9)

    match = TrainingMatch(
        fixture_id=1401,
        kickoff_at=datetime(2026, 12, 1, tzinfo=UTC),
        features=enriched,
        home_goals=3,
        away_goals=1,
        stats={"total_points": 75.0, "point_margin": 9.0, "home_points": 42.0, "away_points": 33.0},
    )
    assert extract_target(match, "table_tennis", "total_points") == 75.0
    assert extract_target(match, "table_tennis", "point_spread") == 9.0
    assert extract_target(match, "table_tennis", "match_result") == 0

    markets = {market.code: market for market in table_tennis_market_predictions(enriched, 0.8)}
    assert set(markets) == {"total_points", "point_spread"}
    for code in ("total_points", "point_spread"):
        assert sum(outcome.probability for outcome in markets[code].outcomes) == pytest.approx(100.0, abs=0.05)
    assert [outcome.code for outcome in markets["point_spread"].outcomes] == ["home", "away"]


def test_table_tennis_first_game_total_fallback_uses_set_points() -> None:
    from app.statistical_models import table_tennis_market_predictions

    features = _features("table_tennis", 0.6, 0.5, 1501)
    payload = features.model_dump(mode="json")
    payload["league"]["avg_total_table_tennis_points"] = 74.7
    payload["league"]["avg_total_first_game_points"] = 19.2
    payload["home"].update(
        {
            "rally_points_for": 740,
            "rally_points_against": 710,
            "rally_matches": 10,
            "recent_rally_points_for": 74.0,
            "first_game_points_for": 205,
            "first_game_points_against": 185,
            "first_game_matches": 10,
            "recent_first_game_points_for": 20.5,
        }
    )
    payload["away"].update(
        {
            "rally_points_for": 720,
            "rally_points_against": 730,
            "rally_matches": 10,
            "recent_rally_points_for": 72.0,
            "first_game_points_for": 190,
            "first_game_points_against": 195,
            "first_game_matches": 10,
            "recent_first_game_points_for": 19.0,
        }
    )
    enriched = FixtureFeatures.model_validate(payload)
    markets = {market.code: market for market in table_tennis_market_predictions(enriched, 0.8)}

    assert "first_game_total_points" in markets
    first_game = markets["first_game_total_points"]
    assert [outcome.code for outcome in first_game.outcomes] == ["over", "under"]
    assert sum(outcome.probability for outcome in first_game.outcomes) == pytest.approx(100.0, abs=0.05)
    assert first_game.outcomes[0].line is not None and first_game.outcomes[0].line > 15
