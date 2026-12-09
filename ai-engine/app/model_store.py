from __future__ import annotations

import threading
from datetime import UTC, datetime
from pathlib import Path

import joblib
import numpy as np
from sklearn.metrics import accuracy_score, log_loss, mean_absolute_error
from xgboost import XGBClassifier, XGBRegressor

from app.config import Settings, get_settings
from app.features import FEATURE_NAMES, feature_matrix, ordered_matches
from app.mathmodel import build_goal_model
from app.schemas import FixtureFeatures, TrainRequest, TrainingMatch


LOCK = threading.RLock()
_CACHE: dict[str, object] = {}


def _version(settings: Settings) -> str:
    return f"betly-xgb-{settings.version}"


def load_bundle(force: bool = False) -> dict[str, object] | None:
    settings = get_settings()
    path = settings.model_path

    with LOCK:
        if not path.exists():
            _CACHE.clear()
            return None

        mtime = path.stat().st_mtime
        if not force and _CACHE.get("path") == str(path) and _CACHE.get("mtime") == mtime:
            return _CACHE.get("bundle")  # type: ignore[return-value]

        try:
            bundle = joblib.load(path)
        except Exception:
            return None

        _CACHE.update({"path": str(path), "mtime": mtime, "bundle": bundle})
        return bundle


def model_info(bundle: dict[str, object] | None = None) -> dict[str, object]:
    settings = get_settings()
    bundle = bundle if bundle is not None else load_bundle()

    if bundle is None:
        return {
            "version": f"betly-poisson-{settings.version}",
            "trained": False,
            "trained_at": None,
            "samples": 0,
            "minimum_samples": settings.minimum_training_samples,
            "metrics": {},
            "experimental": True,
        }

    samples = int(bundle.get("samples", 0))
    return {
        "version": str(bundle.get("version", _version(settings))),
        "trained": True,
        "trained_at": bundle.get("trained_at"),
        "samples": samples,
        "minimum_samples": settings.minimum_training_samples,
        "metrics": bundle.get("metrics", {}),
        "experimental": samples < settings.minimum_training_samples or bool(bundle.get("demo_data")),
    }


def _outcome_label(home_goals: int, away_goals: int) -> int:
    if home_goals > away_goals:
        return 0
    if home_goals == away_goals:
        return 1
    return 2


def _poisson_baseline_probabilities(matches: list[TrainingMatch]) -> np.ndarray:
    probabilities = []
    for match in matches:
        model = build_goal_model(match.features)
        probabilities.append([model.home_probability, model.draw_probability, model.away_probability])

    return np.asarray(probabilities, dtype=float)


def train_model(request: TrainRequest) -> dict[str, object]:
    settings = get_settings()
    matches = ordered_matches(request.matches)
    if len(matches) < 20:
        raise ValueError("At least 20 historical matches are required to train.")

    x = feature_matrix(matches)
    y_outcome = np.asarray([_outcome_label(match.home_goals, match.away_goals) for match in matches], dtype=int)
    y_home = np.asarray([match.home_goals for match in matches], dtype=float)
    y_away = np.asarray([match.away_goals for match in matches], dtype=float)

    validation_size = max(10, int(round(len(matches) * 0.2)))
    validation_size = min(validation_size, len(matches) - 20)
    split = len(matches) - validation_size

    x_train, x_valid = x[:split], x[split:]
    y_out_train, y_out_valid = y_outcome[:split], y_outcome[split:]
    y_home_train, y_home_valid = y_home[:split], y_home[split:]
    y_away_train, y_away_valid = y_away[:split], y_away[split:]

    classifier = _make_classifier(settings)
    classifier.fit(x_train, y_out_train)

    home_regressor = _make_regressor(settings)
    home_regressor.fit(x_train, y_home_train)
    away_regressor = _make_regressor(settings)
    away_regressor.fit(x_train, y_away_train)

    ml_probabilities = _class_probabilities(classifier, x_valid)
    baseline_probabilities = _poisson_baseline_probabilities(matches[split:])
    ml_log_loss = float(log_loss(y_out_valid, ml_probabilities, labels=[0, 1, 2]))
    baseline_log_loss = float(log_loss(y_out_valid, baseline_probabilities, labels=[0, 1, 2]))
    ml_accuracy = float(accuracy_score(y_out_valid, ml_probabilities.argmax(axis=1)))

    ml_mae = float(
        (mean_absolute_error(y_home_valid, home_regressor.predict(x_valid)) + mean_absolute_error(y_away_valid, away_regressor.predict(x_valid))) / 2
    )
    baseline_goal_predictions = np.asarray(
        [[model.expected_home, model.expected_away] for model in (build_goal_model(match.features) for match in matches[split:])]
    )
    baseline_mae = float(
        (mean_absolute_error(y_home_valid, baseline_goal_predictions[:, 0]) + mean_absolute_error(y_away_valid, baseline_goal_predictions[:, 1])) / 2
    )

    outcome_weight = _blend_weight(baseline_log_loss, ml_log_loss)
    goals_weight = _blend_weight(baseline_mae, ml_mae)

    # Refit on the complete available history for production inference.
    classifier.fit(x, y_outcome)
    home_regressor.fit(x, y_home)
    away_regressor.fit(x, y_away)

    metrics = {
        "validation_samples": int(validation_size),
        "outcome_accuracy": round(ml_accuracy, 4),
        "outcome_log_loss": round(ml_log_loss, 4),
        "poisson_log_loss": round(baseline_log_loss, 4),
        "goals_mae": round(ml_mae, 4),
        "poisson_goals_mae": round(baseline_mae, 4),
        "outcome_blend_weight": round(outcome_weight, 4),
        "goals_blend_weight": round(goals_weight, 4),
    }

    bundle: dict[str, object] = {
        "version": _version(settings),
        "trained_at": datetime.now(UTC).isoformat(),
        "samples": len(matches),
        "feature_names": FEATURE_NAMES,
        "classifier": classifier,
        "home_regressor": home_regressor,
        "away_regressor": away_regressor,
        "outcome_weight": outcome_weight,
        "goals_weight": goals_weight,
        "metrics": metrics,
        "demo_data": bool(request.notes and "demo" in request.notes.lower()),
        "notes": request.notes,
    }

    path = settings.model_path
    temporary = path.with_suffix(".tmp")
    joblib.dump(bundle, temporary)
    temporary.replace(path)

    with LOCK:
        _CACHE.clear()

    return bundle


def _make_classifier(settings: Settings) -> XGBClassifier:
    return XGBClassifier(
        n_estimators=260,
        max_depth=3,
        learning_rate=0.05,
        subsample=0.9,
        colsample_bytree=0.9,
        reg_lambda=1.2,
        objective="multi:softprob",
        num_class=3,
        eval_metric="mlogloss",
        random_state=settings.random_seed,
        n_jobs=2,
        verbosity=0,
    )


def _make_regressor(settings: Settings) -> XGBRegressor:
    return XGBRegressor(
        n_estimators=220,
        max_depth=3,
        learning_rate=0.05,
        subsample=0.9,
        colsample_bytree=0.9,
        reg_lambda=1.2,
        objective="count:poisson",
        eval_metric="mae",
        random_state=settings.random_seed,
        n_jobs=2,
        verbosity=0,
    )


def _class_probabilities(classifier: XGBClassifier, x: np.ndarray) -> np.ndarray:
    raw = classifier.predict_proba(x)
    probabilities = np.zeros((len(x), 3), dtype=float)
    for index, class_label in enumerate(classifier.classes_):
        probabilities[:, int(class_label)] = raw[:, index]

    totals = probabilities.sum(axis=1, keepdims=True)
    return probabilities / np.where(totals > 0, totals, 1)


def _blend_weight(baseline_error: float, model_error: float) -> float:
    if baseline_error <= 0 or model_error >= baseline_error:
        return 0.0

    improvement = (baseline_error - model_error) / baseline_error
    return float(np.clip(improvement * 2.0, 0.0, 0.65))


def predict_with_bundle(features: FixtureFeatures, bundle: dict[str, object] | None) -> tuple[float, float, np.ndarray, str]:
    statistical = build_goal_model(features)
    if bundle is None:
        return (
            statistical.expected_home,
            statistical.expected_away,
            np.asarray([statistical.home_probability, statistical.draw_probability, statistical.away_probability]),
            f"betly-poisson-{get_settings().version}",
        )

    try:
        vector = feature_vector(features).reshape(1, -1)
        classifier: XGBClassifier = bundle["classifier"]  # type: ignore[assignment]
        home_regressor: XGBRegressor = bundle["home_regressor"]  # type: ignore[assignment]
        away_regressor: XGBRegressor = bundle["away_regressor"]  # type: ignore[assignment]
        ml_outcomes = _class_probabilities(classifier, vector)[0]
        ml_home = float(np.clip(home_regressor.predict(vector)[0], 0.15, 4.5))
        ml_away = float(np.clip(away_regressor.predict(vector)[0], 0.15, 4.5))
    except Exception:
        return (
            statistical.expected_home,
            statistical.expected_away,
            np.asarray([statistical.home_probability, statistical.draw_probability, statistical.away_probability]),
            str(bundle.get("version", "betly-poisson")),
        )

    goals_weight = float(bundle.get("goals_weight", 0.0))
    outcome_weight = float(bundle.get("outcome_weight", 0.0))
    expected_home = ((1 - goals_weight) * statistical.expected_home) + (goals_weight * ml_home)
    expected_away = ((1 - goals_weight) * statistical.expected_away) + (goals_weight * ml_away)
    blended_outcomes = ((1 - outcome_weight) * np.asarray([statistical.home_probability, statistical.draw_probability, statistical.away_probability])) + (
        outcome_weight * ml_outcomes
    )
    blended_outcomes = np.clip(blended_outcomes, 1e-6, 1)
    blended_outcomes = blended_outcomes / blended_outcomes.sum()

    return expected_home, expected_away, blended_outcomes, str(bundle.get("version", "betly-poisson"))
