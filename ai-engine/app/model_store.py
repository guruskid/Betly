from __future__ import annotations

import logging
import shutil
import threading
from dataclasses import dataclass
from datetime import UTC, datetime
from pathlib import Path

import joblib
import numpy as np
from sklearn.metrics import accuracy_score, log_loss, mean_absolute_error
from xgboost import XGBClassifier, XGBRegressor

from app.config import Settings, get_settings
from app.features import (
    FEATURE_NAMES,
    GENERIC_FEATURE_NAMES,
    feature_matrix,
    feature_vector,
    generic_feature_matrix,
    generic_feature_vector,
    ordered_matches,
)
from app.mathmodel import build_goal_model, confidence_for, data_quality
from app.schemas import (
    BacktestFold,
    BacktestRequest,
    FixtureFeatures,
    FixturePrediction,
    MarketPrediction,
    OutcomePrediction,
    TrainRequest,
    TrainingMatch,
)


LOCK = threading.RLock()
_CACHE: dict[str, object] = {}
logger = logging.getLogger("betly.ai.model")


def _version(settings: Settings, sport: str = "football") -> str:
    normalized = (sport or "football").strip().lower().replace("-", "_")
    if normalized == "football":
        return f"betly-xgb-{settings.version}"
    return f"betly-{normalized}-{settings.version}"


def _baseline_version(settings: Settings, sport: str = "football") -> str:
    normalized = (sport or "football").strip().lower().replace("-", "_")
    if normalized == "football":
        return f"betly-poisson-{settings.version}"
    return f"betly-sport-{normalized}-{settings.version}"


def load_bundle(force: bool = False, sport: str = "football") -> dict[str, object] | None:
    settings = get_settings()
    path = settings.model_path_for(sport)

    with LOCK:
        if not path.exists():
            _CACHE.clear()
            return None

        mtime = path.stat().st_mtime
        if not force and _CACHE.get("path") == str(path) and _CACHE.get("mtime") == mtime:
            return _CACHE.get("bundle")  # type: ignore[return-value]

        backup = path.with_suffix(".backup")
        try:
            bundle = joblib.load(path)
        except Exception:
            if not backup.exists():
                return None
            try:
                bundle = joblib.load(backup)
                mtime = backup.stat().st_mtime
            except Exception:
                return None

        _CACHE.update({"path": str(path), "mtime": mtime, "bundle": bundle})
        return bundle


def model_info(bundle: dict[str, object] | None = None, sport: str = "football") -> dict[str, object]:
    settings = get_settings()
    bundle = bundle if bundle is not None else load_bundle(sport=sport)

    if bundle is None:
        return {
            "version": _baseline_version(settings, sport),
            "trained": False,
            "trained_at": None,
            "samples": 0,
            "minimum_samples": settings.minimum_training_samples,
            "metrics": {},
            "experimental": True,
        }

    expected_features = GENERIC_FEATURE_NAMES if sport != "football" else FEATURE_NAMES
    if bundle.get("feature_names") != expected_features:
        return {
            "version": _baseline_version(settings, sport),
            "trained": False,
            "trained_at": bundle.get("trained_at"),
            "samples": int(bundle.get("samples", 0)),
            "minimum_samples": settings.minimum_training_samples,
            "metrics": bundle.get("metrics", {}),
            "experimental": True,
            "fallback_reason": "model_feature_schema_mismatch",
        }

    samples = int(bundle.get("samples", 0))
    ml_active = float(bundle.get("outcome_weight", 0.0)) > 0 or float(bundle.get("goals_weight", 0.0)) > 0
    return {
        "version": str(bundle.get("version", _version(settings, sport))),
        "trained": True,
        "trained_at": bundle.get("trained_at"),
        "samples": samples,
        "minimum_samples": settings.minimum_training_samples,
        "metrics": bundle.get("metrics", {}),
        "experimental": samples < settings.minimum_training_samples
        or bool(bundle.get("demo_data"))
        or not ml_active,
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


def _multiclass_brier(actual: np.ndarray, probabilities: np.ndarray) -> float:
    observed = np.eye(3, dtype=float)[actual]
    return float(np.mean(np.sum((probabilities - observed) ** 2, axis=1)))


def backtest_model(request: BacktestRequest) -> dict[str, object]:
    """Walk-forward evaluation: train on the past, test on the next block.

    This is deliberately separate from training. It never writes an artifact and
    reports per-fold metrics so a good average cannot hide one bad season.
    """
    settings = get_settings()
    matches = ordered_matches(request.matches)

    if len(matches) < 30:
        raise ValueError("At least 30 historical matches are required for a backtest.")

    initial = max(20, int(round(len(matches) * 0.5)))
    remaining = len(matches) - initial
    fold_count = max(1, min(request.folds, remaining // 5))
    step = max(1, remaining // fold_count)

    folds: list[BacktestFold] = []
    weighted: dict[str, float] = {
        "outcome_accuracy": 0.0,
        "outcome_log_loss": 0.0,
        "poisson_log_loss": 0.0,
        "goals_mae": 0.0,
        "poisson_goals_mae": 0.0,
        "brier_score": 0.0,
        "poisson_brier_score": 0.0,
    }
    total_test = 0

    for index in range(fold_count):
        train_end = initial + index * step
        test_end = len(matches) if index == fold_count - 1 else min(len(matches), train_end + step)
        train = matches[:train_end]
        test = matches[train_end:test_end]

        if len(train) < 10 or len(test) < 1:
            continue

        x_train = feature_matrix(train)
        x_test = feature_matrix(test)
        y_out_train = np.asarray([_outcome_label(m.home_goals, m.away_goals) for m in train], dtype=int)
        y_out_test = np.asarray([_outcome_label(m.home_goals, m.away_goals) for m in test], dtype=int)
        y_home_train = np.asarray([m.home_goals for m in train], dtype=float)
        y_away_train = np.asarray([m.away_goals for m in train], dtype=float)
        y_home_test = np.asarray([m.home_goals for m in test], dtype=float)
        y_away_test = np.asarray([m.away_goals for m in test], dtype=float)

        if len(np.unique(y_out_train)) < 2:
            continue

        classifier = _make_classifier(settings)
        classifier.fit(x_train, y_out_train)
        home_regressor = _make_regressor(settings)
        home_regressor.fit(x_train, y_home_train)
        away_regressor = _make_regressor(settings)
        away_regressor.fit(x_train, y_away_train)

        ml_probabilities = _class_probabilities(classifier, x_test)
        baseline_probabilities = _poisson_baseline_probabilities(test)
        ml_log_loss = float(log_loss(y_out_test, ml_probabilities, labels=[0, 1, 2]))
        baseline_log_loss = float(log_loss(y_out_test, baseline_probabilities, labels=[0, 1, 2]))
        accuracy = float(accuracy_score(y_out_test, ml_probabilities.argmax(axis=1)))
        ml_mae = float(
            (
                mean_absolute_error(y_home_test, home_regressor.predict(x_test))
                + mean_absolute_error(y_away_test, away_regressor.predict(x_test))
            )
            / 2
        )
        baseline_goals = np.asarray(
            [[model.expected_home, model.expected_away] for model in (build_goal_model(m.features) for m in test)]
        )
        baseline_mae = float(
            (
                mean_absolute_error(y_home_test, baseline_goals[:, 0])
                + mean_absolute_error(y_away_test, baseline_goals[:, 1])
            )
            / 2
        )
        ml_brier = _multiclass_brier(y_out_test, ml_probabilities)
        baseline_brier = _multiclass_brier(y_out_test, baseline_probabilities)

        folds.append(
            BacktestFold(
                fold=index + 1,
                train_samples=len(train),
                test_samples=len(test),
                outcome_accuracy=round(accuracy, 4),
                outcome_log_loss=round(ml_log_loss, 4),
                poisson_log_loss=round(baseline_log_loss, 4),
                goals_mae=round(ml_mae, 4),
                poisson_goals_mae=round(baseline_mae, 4),
                brier_score=round(ml_brier, 4),
                poisson_brier_score=round(baseline_brier, 4),
            )
        )
        weighted["outcome_accuracy"] += accuracy * len(test)
        weighted["outcome_log_loss"] += ml_log_loss * len(test)
        weighted["poisson_log_loss"] += baseline_log_loss * len(test)
        weighted["goals_mae"] += ml_mae * len(test)
        weighted["poisson_goals_mae"] += baseline_mae * len(test)
        weighted["brier_score"] += ml_brier * len(test)
        weighted["poisson_brier_score"] += baseline_brier * len(test)
        total_test += len(test)

    if not folds or total_test == 0:
        raise ValueError("Not enough data to build a valid walk-forward backtest.")

    aggregate = {key: round(value / total_test, 4) for key, value in weighted.items()}
    aggregate["test_samples"] = total_test

    return {
        "samples": len(matches),
        "folds": folds,
        "aggregate": aggregate,
        "message": f"Walk-forward backtest complete across {len(folds)} fold(s).",
    }


def train_model(request: TrainRequest) -> dict[str, object]:
    sport = (request.sport or "football").strip().lower().replace("-", "_")
    if sport != "football":
        return train_generic_model(request, sport)

    settings = get_settings()
    matches = ordered_matches(request.matches)
    if len(matches) < 20:
        raise ValueError("At least 20 historical matches are required to train.")

    x = feature_matrix(matches)
    y_outcome = np.asarray([_outcome_label(match.home_goals, match.away_goals) for match in matches], dtype=int)
    y_home = np.asarray([match.home_goals for match in matches], dtype=float)
    y_away = np.asarray([match.away_goals for match in matches], dtype=float)

    # Keep a meaningful chronological validation window even for the smallest
    # allowed dataset (20 matches). Also guarantee at least 10 training rows.
    validation_size = max(5, int(round(len(matches) * 0.2)))
    validation_size = min(validation_size, max(5, len(matches) - 10))
    split = max(10, len(matches) - validation_size)
    validation_size = len(matches) - split

    if validation_size < 1:
        raise ValueError("At least 21 historical matches are required for a validation sample.")

    x_train, x_valid = x[:split], x[split:]
    y_out_train, y_out_valid = y_outcome[:split], y_outcome[split:]
    y_home_train, y_home_valid = y_home[:split], y_home[split:]
    y_away_train, y_away_valid = y_away[:split], y_away[split:]

    if len(np.unique(y_out_train)) < 2:
        raise ValueError("Training data needs at least two full-time outcome classes.")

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

    ml_home_predictions = np.asarray(home_regressor.predict(x_valid), dtype=float)
    ml_away_predictions = np.asarray(away_regressor.predict(x_valid), dtype=float)
    ml_mae = float(
        (mean_absolute_error(y_home_valid, ml_home_predictions) + mean_absolute_error(y_away_valid, ml_away_predictions)) / 2
    )
    baseline_goal_predictions = np.asarray(
        [[model.expected_home, model.expected_away] for model in (build_goal_model(match.features) for match in matches[split:])]
    )
    baseline_mae = float(
        (mean_absolute_error(y_home_valid, baseline_goal_predictions[:, 0]) + mean_absolute_error(y_away_valid, baseline_goal_predictions[:, 1])) / 2
    )
    ml_brier = _multiclass_brier(y_out_valid, ml_probabilities)
    baseline_brier = _multiclass_brier(y_out_valid, baseline_probabilities)

    outcome_weight = _blend_weight(baseline_log_loss, ml_log_loss)
    goals_weight = _blend_weight(baseline_mae, ml_mae)

    # A single tail split is noisy. When there is enough history, derive the
    # production blend from a 3-fold walk-forward test instead. The ML layer is
    # only allowed to contribute when it improves across time, not one lucky run.
    walk_forward_metrics: dict[str, float] = {}
    if len(matches) >= 90:
        walk_forward = backtest_model(BacktestRequest(matches=matches, folds=3))
        aggregate = walk_forward["aggregate"]
        outcome_weight = _blend_weight(
            float(aggregate["poisson_log_loss"]),
            float(aggregate["outcome_log_loss"]),
        )
        goals_weight = _blend_weight(
            float(aggregate["poisson_goals_mae"]),
            float(aggregate["goals_mae"]),
        )
        walk_forward_metrics = {
            "walk_forward_test_samples": int(aggregate["test_samples"]),
            "walk_forward_outcome_log_loss": float(aggregate["outcome_log_loss"]),
            "walk_forward_poisson_log_loss": float(aggregate["poisson_log_loss"]),
            "walk_forward_goals_mae": float(aggregate["goals_mae"]),
            "walk_forward_poisson_goals_mae": float(aggregate["poisson_goals_mae"]),
        }

    candidate_served_metrics = _served_validation_metrics(
        ((1 - outcome_weight) * baseline_probabilities) + (outcome_weight * ml_probabilities),
        ((1 - goals_weight) * baseline_goal_predictions[:, 0]) + (goals_weight * ml_home_predictions),
        ((1 - goals_weight) * baseline_goal_predictions[:, 1]) + (goals_weight * ml_away_predictions),
        y_out_valid,
        y_home_valid,
        y_away_valid,
    )

    active_bundle = load_bundle(force=True)
    active_validation_metrics = _active_bundle_validation_metrics(active_bundle)
    candidate_validation_metrics = {
        "outcome_log_loss": round(ml_log_loss, 4),
        "goals_mae": round(ml_mae, 4),
    }
    promoted, promotion_reason = should_promote_candidate(
        candidate_validation_metrics,
        active_validation_metrics,
    )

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
        "brier_score": round(ml_brier, 4),
        "poisson_brier_score": round(baseline_brier, 4),
        "outcome_blend_weight": round(outcome_weight, 4),
        "goals_blend_weight": round(goals_weight, 4),
        "ml_active": 1 if outcome_weight > 0 or goals_weight > 0 else 0,
        "served_outcome_log_loss": round(candidate_served_metrics["outcome_log_loss"], 4),
        "served_goals_mae": round(candidate_served_metrics["goals_mae"], 4),
        **{key: round(value, 4) for key, value in walk_forward_metrics.items()},
    }

    active_version = (
        str(active_bundle.get("version", _version(settings))) if active_bundle is not None else None
    )
    bundle: dict[str, object] = {
        "version": _version(settings),
        "sport": "football",
        "trained_at": datetime.now(UTC).isoformat(),
        "samples": len(matches),
        "feature_names": FEATURE_NAMES,
        "feature_count": len(FEATURE_NAMES),
        "schema_version": 2,
        "classifier": classifier,
        "home_regressor": home_regressor,
        "away_regressor": away_regressor,
        "outcome_weight": outcome_weight,
        "goals_weight": goals_weight,
        "metrics": metrics,
        "demo_data": bool(request.notes and "demo" in request.notes.lower()),
        "notes": request.notes,
        "promoted": promoted,
        "active_version": str(_version(settings)) if promoted else active_version,
        "promotion_reason": promotion_reason,
        "comparison_metrics": {
            "candidate": candidate_validation_metrics,
            "active": active_validation_metrics,
        },
    }

    if not promoted:
        return bundle

    path = settings.model_path
    backup = path.with_suffix(".backup")
    temporary = path.with_suffix(".tmp")
    joblib.dump(bundle, temporary)

    # Keep the last working artifact. If a write is interrupted, the engine can
    # still load the previous model instead of dropping to statistical-only mode.
    if path.exists():
        shutil.copy2(path, backup)

    temporary.replace(path)

    with LOCK:
        _CACHE.clear()

    return bundle


def _make_classifier(settings: Settings) -> XGBClassifier:
    return XGBClassifier(
        n_estimators=180,
        max_depth=2,
        learning_rate=0.03,
        subsample=0.8,
        colsample_bytree=0.8,
        min_child_weight=5,
        reg_lambda=3.0,
        reg_alpha=0.5,
        objective="multi:softprob",
        num_class=3,
        eval_metric="mlogloss",
        random_state=settings.random_seed,
        n_jobs=2,
        verbosity=0,
    )


def _make_regressor(settings: Settings) -> XGBRegressor:
    return XGBRegressor(
        n_estimators=160,
        max_depth=2,
        learning_rate=0.03,
        subsample=0.8,
        colsample_bytree=0.8,
        min_child_weight=5,
        reg_lambda=2.5,
        reg_alpha=0.3,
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


def _served_validation_metrics(
    outcomes: np.ndarray,
    home_goals: np.ndarray,
    away_goals: np.ndarray,
    y_outcome: np.ndarray,
    y_home: np.ndarray,
    y_away: np.ndarray,
) -> dict[str, float]:
    """Score a bundled model the way production serves it: blended output."""
    totals = outcomes.sum(axis=1, keepdims=True)
    normalised = np.clip(outcomes / np.where(totals > 0, totals, 1), 1e-6, 1)
    normalised = normalised / normalised.sum(axis=1, keepdims=True)

    return {
        "outcome_log_loss": float(log_loss(y_outcome, normalised, labels=[0, 1, 2])),
        "goals_mae": float(
            (mean_absolute_error(y_home, home_goals) + mean_absolute_error(y_away, away_goals)) / 2
        ),
    }


def _active_bundle_validation_metrics(bundle: dict[str, object] | None) -> dict[str, float] | None:
    """Use the active artifact's own out-of-sample validation scores.

    Re-running the active model on the candidate's validation slice would leak
    labels: the active artifact was trained on data that includes most of that
    slice. Both stored and candidate metrics are computed out-of-sample at
    their respective training time on the latest chronological slice.
    """
    if bundle is None or bundle.get("feature_names") != FEATURE_NAMES:
        return None

    metrics = bundle.get("metrics")
    if not isinstance(metrics, dict):
        return None

    try:
        return {
            "outcome_log_loss": float(metrics["outcome_log_loss"]),
            "goals_mae": float(metrics["goals_mae"]),
        }
    except (KeyError, TypeError, ValueError):
        return None


# A candidate within this margin of the active model is treated as equivalent;
# the fresh artifact can then replace the old one to keep training and serving
# feature definitions aligned, provided at least one metric improved.
PROMOTION_TIE_TOLERANCE = 0.002


def should_promote_candidate(
    candidate: dict[str, float],
    active: dict[str, float] | None,
) -> tuple[bool, str]:
    """Promotion gate: keep the active artifact unless the candidate is better.

    The candidate must not materially regress either outcome log loss or goal
    MAE. It is promoted when its combined served score improves, or when it is
    within a small noise margin while improving at least one metric (which
    allows a fresh artifact with corrected features to replace a stale one).
    """
    if active is None:
        return True, "No active model artifact was present; candidate promoted."

    candidate_score = candidate["outcome_log_loss"] + candidate["goals_mae"]
    active_score = active["outcome_log_loss"] + active["goals_mae"]
    outcome_delta = candidate["outcome_log_loss"] - active["outcome_log_loss"]
    goals_delta = candidate["goals_mae"] - active["goals_mae"]
    no_material_regression = (
        outcome_delta <= PROMOTION_TIE_TOLERANCE and goals_delta <= PROMOTION_TIE_TOLERANCE
    )

    if candidate_score < active_score - 1e-6 and no_material_regression:
        return (
            True,
            f"Candidate promoted: validation score {candidate_score:.4f} vs active {active_score:.4f}.",
        )

    improved_one = outcome_delta < -1e-5 or goals_delta < -1e-5
    if (
        no_material_regression
        and improved_one
        and candidate_score <= active_score + PROMOTION_TIE_TOLERANCE
    ):
        return (
            True,
            f"Candidate promoted within tolerance: validation score {candidate_score:.4f} vs active "
            f"{active_score:.4f} (outcome delta {outcome_delta:+.4f}, goals delta {goals_delta:+.4f}).",
        )

    return (
        False,
        f"Candidate not promoted: validation score {candidate_score:.4f} vs active {active_score:.4f} "
        f"(outcome delta {outcome_delta:+.4f}, goals delta {goals_delta:+.4f}).",
    )


DRAW_SUPPORTED_SPORTS = {"rugby", "cricket"}
GENERIC_DEFAULTS: dict[str, tuple[float, ...]] = {
    "boxing": (0.50, 0.50),
    "darts": (0.50, 0.50),
    "basketball": (0.53, 0.47),
    "tennis": (0.50, 0.50),
    "ice_hockey": (0.53, 0.47),
    "rugby": (0.46, 0.06, 0.48),
    "cricket": (0.48, 0.04, 0.48),
}


def _supports_draw(sport: str) -> bool:
    return sport in DRAW_SUPPORTED_SPORTS


def _generic_outcome_index(home_score: int, away_score: int, draw_allowed: bool) -> int:
    if home_score > away_score:
        return 0
    if home_score == away_score:
        return 1 if draw_allowed else 0
    return 2 if draw_allowed else 1


def _team_strength(team: object, venue_win_rate: float | None) -> float:
    matches = int(getattr(team, "matches", 0) or 0)
    if matches <= 0:
        return 0.5
    wins = int(getattr(team, "wins", 0) or 0)
    win_rate = wins / matches
    recent = getattr(team, "recent_points_per_game", None)
    recent_rate = float(recent) / 3.0 if recent is not None else win_rate
    venue = venue_win_rate if venue_win_rate is not None else win_rate
    raw = (0.55 * win_rate) + (0.35 * recent_rate) + (0.10 * venue)
    weight = min(1.0, matches / 8.0)
    return 0.5 + ((raw - 0.5) * weight)


def _generic_baseline(features: FixtureFeatures, sport: str) -> np.ndarray:
    from app.statistical_models import statistical_baseline

    baseline = statistical_baseline(features, sport)
    values = np.asarray(baseline.probabilities, dtype=float)
    totals = values.sum()
    if totals <= 0:
        return np.full(len(values), 1.0 / len(values))
    return values / totals


def _classifier_probabilities_for_classes(
    classifier: XGBClassifier,
    x: np.ndarray,
    class_count: int,
) -> np.ndarray:
    raw = classifier.predict_proba(x)
    probabilities = np.full((len(x), class_count), 1e-6, dtype=float)

    for index, class_label in enumerate(classifier.classes_):
        target = int(class_label)
        if 0 <= target < class_count:
            probabilities[:, target] = raw[:, index]

    totals = probabilities.sum(axis=1, keepdims=True)
    return probabilities / np.where(totals > 0, totals, 1)


def train_generic_model(request: TrainRequest, sport: str) -> dict[str, object]:
    """Train a sport-specific outcome classifier for non-football sports.

    The model reads the same rolling team-form feature contract as football
    but predicts only the match-result market. Sports without draws use two
    classes; rugby and cricket keep the draw class.
    """
    settings = get_settings()
    draw_allowed = _supports_draw(sport)
    class_count = 3 if draw_allowed else 2
    matches = [
        match
        for match in ordered_matches(request.matches)
        if draw_allowed or match.home_goals != match.away_goals
    ]

    if len(matches) < 20:
        raise ValueError("At least 20 historical matches are required to train.")

    x = generic_feature_matrix(matches)
    y = np.asarray(
        [_generic_outcome_index(match.home_goals, match.away_goals, draw_allowed) for match in matches],
        dtype=int,
    )

    validation_size = max(5, int(round(len(matches) * 0.2)))
    validation_size = min(validation_size, max(5, len(matches) - 10))
    split = max(10, len(matches) - validation_size)

    if split >= len(matches):
        raise ValueError("At least 21 historical matches are required for a validation sample.")

    x_train, x_valid = x[:split], x[split:]
    y_out_train, y_out_valid = y[:split], y[split:]

    if len(np.unique(y_out_train)) < 2:
        raise ValueError("Training data needs at least two full-time outcome classes.")

    classifier = _make_generic_classifier(settings, class_count)
    classifier.fit(x_train, y_out_train)
    ml_probabilities = _classifier_probabilities_for_classes(classifier, x_valid, class_count)

    train_counts = np.bincount(y_out_train, minlength=class_count).astype(float) + 1.0
    train_rates = train_counts / train_counts.sum()
    baseline_probabilities = np.tile(train_rates, (len(x_valid), 1))
    labels = list(range(class_count))
    ml_log_loss = float(log_loss(y_out_valid, ml_probabilities, labels=labels))
    baseline_log_loss = float(log_loss(y_out_valid, baseline_probabilities, labels=labels))
    outcome_weight = _blend_weight(baseline_log_loss, ml_log_loss)
    ml_accuracy = float(accuracy_score(y_out_valid, ml_probabilities.argmax(axis=1)))

    classifier.fit(x, y)

    candidate_metrics = {"outcome_log_loss": round(ml_log_loss, 4)}
    active_bundle = load_bundle(force=True, sport=sport)
    active_metrics = None

    if isinstance(active_bundle, dict) and isinstance(active_bundle.get("metrics"), dict):
        try:
            active_metrics = {
                "outcome_log_loss": float(active_bundle["metrics"]["outcome_log_loss"]),
            }
        except (KeyError, TypeError, ValueError):
            active_metrics = None

    if active_metrics is None or candidate_metrics["outcome_log_loss"] <= active_metrics["outcome_log_loss"] + PROMOTION_TIE_TOLERANCE:
        promoted = True
        promotion_reason = (
            "No active model artifact was present; candidate promoted."
            if active_metrics is None
            else f"Candidate promoted: validation log loss {candidate_metrics['outcome_log_loss']:.4f} vs active {active_metrics['outcome_log_loss']:.4f}."
        )
    else:
        promoted = False
        promotion_reason = (
            f"Candidate not promoted: validation log loss {candidate_metrics['outcome_log_loss']:.4f} "
            f"vs active {active_metrics['outcome_log_loss']:.4f}."
        )

    active_version = str(active_bundle.get("version", _version(settings, sport))) if active_bundle is not None else None
    metrics = {
        "validation_samples": int(len(x_valid)),
        "outcome_accuracy": round(ml_accuracy, 4),
        "outcome_log_loss": round(ml_log_loss, 4),
        "baseline_log_loss": round(baseline_log_loss, 4),
        "outcome_blend_weight": round(outcome_weight, 4),
        "ml_active": 1 if outcome_weight > 0 else 0,
    }

    bundle: dict[str, object] = {
        "version": _version(settings, sport),
        "sport": sport,
        "model_type": "generic_outcome",
        "draw_allowed": draw_allowed,
        "trained_at": datetime.now(UTC).isoformat(),
        "samples": len(matches),
        "feature_names": GENERIC_FEATURE_NAMES,
        "feature_count": len(GENERIC_FEATURE_NAMES),
        "schema_version": 3,
        "classifier": classifier,
        "outcome_weight": outcome_weight,
        "baseline_rates": [float(value) for value in train_rates],
        "metrics": metrics,
        "demo_data": bool(request.notes and "demo" in request.notes.lower()),
        "notes": request.notes,
        "promoted": promoted,
        "active_version": str(_version(settings, sport)) if promoted else active_version,
        "promotion_reason": promotion_reason,
        "comparison_metrics": {
            "candidate": candidate_metrics,
            "active": active_metrics,
        },
    }

    if not promoted:
        return bundle

    path = settings.model_path_for(sport)
    backup = path.with_suffix(".backup")
    temporary = path.with_suffix(".tmp")
    joblib.dump(bundle, temporary)

    if path.exists():
        shutil.copy2(path, backup)

    temporary.replace(path)

    with LOCK:
        _CACHE.clear()

    return bundle


def _make_generic_classifier(settings: Settings, class_count: int) -> XGBClassifier:
    return XGBClassifier(
        n_estimators=80,
        max_depth=2,
        learning_rate=0.05,
        subsample=0.8,
        colsample_bytree=0.8,
        min_child_weight=5,
        reg_lambda=5.0,
        reg_alpha=1.0,
        objective="multi:softprob",
        num_class=class_count,
        eval_metric="mlogloss",
        random_state=settings.random_seed,
        n_jobs=2,
        verbosity=0,
    )


def predict_other_sport(
    features: FixtureFeatures,
    bundle: dict[str, object] | None,
    sport: str,
) -> FixturePrediction:
    """Predict a match-result market for a non-football sport."""
    settings = get_settings()
    normalized = (sport or "football").strip().lower().replace("-", "_")
    draw_allowed = _supports_draw(normalized)
    baseline = _generic_baseline(features, normalized)
    class_count = len(baseline)
    blended = baseline.copy()
    version = _baseline_version(settings, normalized)
    ml_active = False

    if isinstance(bundle, dict) and bundle.get("feature_names") == GENERIC_FEATURE_NAMES:
        try:
            classifier = bundle["classifier"]
            vector = generic_feature_vector(features).reshape(1, -1)
            ml_probability = _classifier_probabilities_for_classes(classifier, vector, class_count)[0]
            weight = float(bundle.get("outcome_weight", 0.0))
            if weight > 0:
                blended = ((1 - weight) * baseline) + (weight * ml_probability)
                ml_active = True
            blended = np.clip(blended, 1e-6, 1)
            blended = blended / blended.sum()
            version = str(bundle.get("version", version))
        except Exception:
            logger.exception("Falling back to generic baseline for fixture %s", features.fixture.fixture_id)
            blended = baseline.copy()
            version = _baseline_version(settings, normalized)
            ml_active = False

    quality = data_quality(features.home, features.away, features.h2h, features.league.sample_size)
    if (
        normalized in {"boxing", "darts", "tennis"}
        and features.market.available
        and (
            (
                features.market.home_probability is not None
                and features.market.away_probability is not None
            )
            or (
                normalized == "darts"
                and features.market.first_leg_checkout_under_probability is not None
            )
        )
    ):
        # The de-vigged market is real probability data even though historical
        # combat/darts/player records are not imported at every level yet; keep
        # it below the "high confidence" band but publishable on the board.
        quality = max(quality, 0.35)
    percentages = [round(float(value) * 100, 2) for value in blended]
    difference = round(100.0 - sum(percentages), 2)
    percentages[-1] = round(percentages[-1] + difference, 2)

    codes_and_labels = [("home", "Home Win")]
    if draw_allowed:
        codes_and_labels.append(("draw", "Draw"))
    codes_and_labels.append(("away", "Away Win"))

    outcomes: list[OutcomePrediction] = []
    for (code, label), probability in zip(codes_and_labels, percentages, strict=True):
        if len(codes_and_labels) == 2:
            if probability >= 58.0 and quality >= 0.4:
                confidence = "high"
            elif probability >= 50.5 and quality >= 0.3:
                confidence = "medium"
            else:
                confidence = "low"
        else:
            confidence = confidence_for(probability, len(codes_and_labels), quality)

        outcomes.append(
            OutcomePrediction(
                code=code,
                label=label,
                probability=round(probability, 2),
                confidence=confidence,
                explanation=(
                    (
                        f"{label} is {probability:.1f}% from the de-vigged boxing market prior; "
                        f"historical boxing results are not yet imported for a fight-record model."
                    )
                    if normalized == "boxing"
                    else (
                        f"{label} is {probability:.1f}% from recent results, home/away form and "
                        f"the {features.fixture.league or 'competition'} baseline."
                    )
                ),
            )
        )

    experimental = (
        bundle is None
        or bool(model_info(bundle, sport=normalized).get("experimental", True))
        or features.fixture.data_source == "demo"
        or not ml_active
    )

    home_average = round(features.home.goals_for / max(1, features.home.matches), 2)
    away_average = round(features.away.goals_for / max(1, features.away.matches), 2)

    markets = [
        MarketPrediction(
            code="match_result",
            name="Match Result",
            category="result",
            outcomes=outcomes,
        )
    ]

    if normalized == "basketball":
        from app.statistical_models import basketball_market_predictions

        markets.extend(basketball_market_predictions(features, quality))

    if normalized == "tennis":
        from app.statistical_models import tennis_market_predictions

        markets.extend(tennis_market_predictions(features, quality, float(blended[0])))

    if normalized == "table_tennis":
        from app.statistical_models import table_tennis_market_predictions

        markets.extend(table_tennis_market_predictions(features, quality))

    if normalized == "boxing":
        from app.statistical_models import boxing_market_predictions

        markets.extend(boxing_market_predictions(features, quality))

    if normalized == "rugby":
        from app.statistical_models import rugby_market_predictions

        markets.extend(rugby_market_predictions(features, quality, [float(value) for value in blended]))

    if normalized == "cricket":
        from app.statistical_models import cricket_market_predictions

        markets.extend(cricket_market_predictions(features, quality, [float(value) for value in blended]))

    if normalized == "ice_hockey":
        from app.statistical_models import ice_hockey_market_predictions

        markets.extend(ice_hockey_market_predictions(features, quality))

    if normalized == "darts":
        from app.statistical_models import darts_market_predictions

        markets.extend(darts_market_predictions(features, quality))

    return FixturePrediction(
        fixture_id=features.fixture.fixture_id,
        model_version=version,
        experimental=experimental,
        data_quality=quality,
        expected_goals={
            "home": home_average,
            "away": away_average,
            "total": round(home_average + away_average, 2),
        },
        markets=markets,
    )


def predict_with_bundle(
    features: FixtureFeatures,
    bundle: dict[str, object] | None,
) -> tuple[float, float, np.ndarray, str, bool]:
    components = prediction_components(features, bundle)

    return (
        components.expected_home,
        components.expected_away,
        components.blended_outcomes,
        components.version,
        components.ml_active,
    )


@dataclass
class PredictionComponents:
    """Statistical, machine-learning and blended output kept separately.

    The ensemble is what gets served, but the analysis layer needs the
    disagreement between the two mathematical sources. Keeping the components
    together avoids training the same model twice per request.
    """

    expected_home: float
    expected_away: float
    statistical_expected_home: float
    statistical_expected_away: float
    statistical_outcomes: np.ndarray
    ml_outcomes: np.ndarray | None
    ml_expected_home: float | None
    ml_expected_away: float | None
    blended_outcomes: np.ndarray
    version: str
    ml_active: bool


def prediction_components(
    features: FixtureFeatures,
    bundle: dict[str, object] | None,
) -> PredictionComponents:
    statistical = build_goal_model(features)
    statistical_outcomes = np.asarray(
        [statistical.home_probability, statistical.draw_probability, statistical.away_probability]
    )
    statistical_version = f"betly-poisson-{get_settings().version}"

    if bundle is None:
        return PredictionComponents(
            expected_home=statistical.expected_home,
            expected_away=statistical.expected_away,
            statistical_expected_home=statistical.expected_home,
            statistical_expected_away=statistical.expected_away,
            statistical_outcomes=statistical_outcomes,
            ml_outcomes=None,
            ml_expected_home=None,
            ml_expected_away=None,
            blended_outcomes=statistical_outcomes,
            version=statistical_version,
            ml_active=False,
        )

    try:
        expected_features = bundle.get("feature_names")
        if not isinstance(expected_features, list) or expected_features != FEATURE_NAMES:
            raise ValueError("Model feature schema does not match this engine version.")

        vector = feature_vector(features).reshape(1, -1)
        classifier: XGBClassifier = bundle["classifier"]  # type: ignore[assignment]
        home_regressor: XGBRegressor = bundle["home_regressor"]  # type: ignore[assignment]
        away_regressor: XGBRegressor = bundle["away_regressor"]  # type: ignore[assignment]
        ml_outcomes = _class_probabilities(classifier, vector)[0]
        ml_home = float(np.clip(home_regressor.predict(vector)[0], 0.15, 4.5))
        ml_away = float(np.clip(away_regressor.predict(vector)[0], 0.15, 4.5))
    except Exception:
        # A broken artifact or a programming error in the blend path must not
        # fail the whole request, but it must be visible in the service logs.
        # A silent fallback previously hid a missing import and every fixture
        # was scored by the Poisson baseline despite a trained model.
        logger.exception("Falling back to the statistical baseline for fixture %s", features.fixture.fixture_id)
        return PredictionComponents(
            expected_home=statistical.expected_home,
            expected_away=statistical.expected_away,
            statistical_expected_home=statistical.expected_home,
            statistical_expected_away=statistical.expected_away,
            statistical_outcomes=statistical_outcomes,
            ml_outcomes=None,
            ml_expected_home=None,
            ml_expected_away=None,
            blended_outcomes=statistical_outcomes,
            version=statistical_version,
            ml_active=False,
        )

    goals_weight = float(bundle.get("goals_weight", 0.0))
    outcome_weight = float(bundle.get("outcome_weight", 0.0))
    expected_home = ((1 - goals_weight) * statistical.expected_home) + (goals_weight * ml_home)
    expected_away = ((1 - goals_weight) * statistical.expected_away) + (goals_weight * ml_away)
    blended_outcomes = ((1 - outcome_weight) * statistical_outcomes) + (outcome_weight * ml_outcomes)
    blended_outcomes = np.clip(blended_outcomes, 1e-6, 1)
    blended_outcomes = blended_outcomes / blended_outcomes.sum()

    ml_active = outcome_weight > 0 or goals_weight > 0

    return PredictionComponents(
        expected_home=expected_home,
        expected_away=expected_away,
        statistical_expected_home=statistical.expected_home,
        statistical_expected_away=statistical.expected_away,
        statistical_outcomes=statistical_outcomes,
        ml_outcomes=np.asarray(ml_outcomes, dtype=float),
        ml_expected_home=ml_home,
        ml_expected_away=ml_away,
        blended_outcomes=blended_outcomes,
        version=str(bundle.get("version", "betly-poisson")) if ml_active else statistical_version,
        ml_active=ml_active,
    )
