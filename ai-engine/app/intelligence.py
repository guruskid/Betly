from __future__ import annotations

import logging
import math
import time
import uuid
from collections import OrderedDict
from dataclasses import dataclass
from datetime import UTC, datetime
from pathlib import Path
from typing import Any

import joblib
import numpy as np

from app.algorithms import (
    ALGORITHMS,
    AlgorithmUnavailable,
    FittedModel,
    algorithm_available,
    algorithm_catalog,
    algorithm_supports,
    compatible_algorithms,
    fit_model,
    normalize_algorithm,
)
from app.calibration import (
    Calibrator,
    betting_metrics,
    calibrate_and_evaluate,
    classification_metrics,
    normalise_probabilities,
    regression_metrics,
)
from app.features import (
    FEATURE_NAMES,
    GENERIC_FEATURE_NAMES,
    basketball_free_throws_feature_matrix,
    basketball_free_throws_feature_vector,
    feature_matrix,
    feature_vector,
    generic_feature_matrix,
    generic_feature_vector,
    table_tennis_feature_matrix,
    table_tennis_feature_vector,
)
from app.monitoring import (
    build_feature_baseline,
    feature_drift_report,
    recent_observations,
    record_observation,
)
from app import model_registry as registry
from app.schemas import FixtureFeatures, TrainingMatch
from app.sports import (
    SPORTS,
    MarketSpec,
    get_market,
    get_sport,
    market_summary,
    normalize_market,
    normalize_sport,
    outcomes_for,
)
from app.validation import (
    LeakageError,
    chronological_folds,
    chronological_split,
    dataset_version,
    prepare_matches,
)

logger = logging.getLogger("betly.ai.intelligence")

MAX_CACHED_ARTIFACTS = 4
_ARTIFACT_CACHE: OrderedDict[str, tuple[float, dict[str, Any]]] = OrderedDict()


@dataclass
class PreparedMarketData:
    sport: str
    market: str
    market_spec: MarketSpec
    task: str
    rows: list[Any]
    feature_names: list[str]
    x: np.ndarray
    y: np.ndarray
    class_count: int
    outcome_codes: list[str]
    dataset_version: str
    removed_duplicates: int
    skipped_missing_target: int
    feature_baseline: dict[str, dict[str, float]]


def _feature_tools(sport: str, market: str | None = None) -> tuple[list[str], Any, Any]:
    if sport == "football":
        return FEATURE_NAMES, feature_matrix, feature_vector
    if sport == "basketball" and market == "total_free_throws":
        from app.features import BASKETBALL_FREE_THROWS_FEATURE_NAMES

        return (
            BASKETBALL_FREE_THROWS_FEATURE_NAMES,
            basketball_free_throws_feature_matrix,
            basketball_free_throws_feature_vector,
        )
    if sport == "table_tennis":
        from app.features import (
            TABLE_TENNIS_FEATURE_NAMES,
            TABLE_TENNIS_FIRST_GAME_FEATURE_NAMES,
            table_tennis_feature_matrix,
            table_tennis_feature_vector,
            table_tennis_first_game_feature_matrix,
            table_tennis_first_game_feature_vector,
        )

        if market == "first_game_total_points":
            return (
                TABLE_TENNIS_FIRST_GAME_FEATURE_NAMES,
                table_tennis_first_game_feature_matrix,
                table_tennis_first_game_feature_vector,
            )

        return (
            TABLE_TENNIS_FEATURE_NAMES,
            table_tennis_feature_matrix,
            table_tennis_feature_vector,
        )
    return GENERIC_FEATURE_NAMES, generic_feature_matrix, generic_feature_vector


def _vector_for(sport: str, features: FixtureFeatures, market: str | None = None) -> np.ndarray:
    _, _, vector_fn = _feature_tools(sport, market)
    return vector_fn(features)


def prepare_market_data(
    matches: list[Any],
    sport: str,
    market: str,
) -> PreparedMarketData:
    sport_code = normalize_sport(sport)
    market_spec = get_market(sport_code, market)
    if not market_spec.trainable:
        reasons = ", ".join(market_spec.requires) or "statistical derivation"
        raise ValueError(
            f"Market '{market_spec.code}' for {sport_code} is not directly trainable "
            f"(requires: {reasons}). Use its derived/statistical prediction pipeline instead."
        )
    task = "regression" if market_spec.target_type == "regression" else "classification"
    feature_names, matrix_fn, _ = _feature_tools(sport_code, market_spec.code)

    prepared = prepare_matches(matches)
    rows: list[Any] = []
    targets: list[float | int] = []
    skipped = 0
    for match in prepared.matches:
        target = _extract_target(match, sport_code, market_spec.code)
        if target is None:
            skipped += 1
            continue
        if task == "classification":
            target_int = int(target)
            if outcome_codes_for(market_spec) and not (0 <= target_int < len(outcome_codes_for(market_spec))):
                skipped += 1
                continue
            targets.append(target_int)
        else:
            value = float(target)
            if not math.isfinite(value):
                skipped += 1
                continue
            targets.append(value)
        rows.append(match)

    if rows == []:
        raise ValueError(
            f"No historical rows have the data required to train {sport_code}/{market_spec.code}. "
            f"Requires: {', '.join(market_spec.requires) or 'settled scores'}."
        )

    x = matrix_fn(rows)
    if task == "classification":
        y = np.asarray(targets, dtype=int)
        class_count = len(outcome_codes_for(market_spec)) or (int(np.max(y)) + 1)
        outcome_codes = outcome_codes_for(market_spec) or [str(index) for index in range(class_count)]
    else:
        y = np.asarray(targets, dtype=float)
        class_count = 0
        outcome_codes = []

    version = dataset_version(rows, sport_code, market_spec.code, feature_names)
    return PreparedMarketData(
        sport=sport_code,
        market=market_spec.code,
        market_spec=market_spec,
        task=task,
        rows=rows,
        feature_names=feature_names,
        x=x,
        y=y,
        class_count=class_count,
        outcome_codes=outcome_codes,
        dataset_version=version,
        removed_duplicates=prepared.removed_duplicates,
        skipped_missing_target=skipped,
        feature_baseline=build_feature_baseline(feature_names, x),
    )


def _extract_target(match: Any, sport: str, market: str) -> float | int | None:
    from app.sports import extract_target

    return extract_target(match, sport, market)


def outcome_codes_for(market_spec: MarketSpec) -> list[str]:
    return [outcome.code for outcome in market_spec.outcomes]


def _artifact_path(sport: str, market: str, model_id: str) -> Path:
    settings = registry._settings()
    directory = Path(settings.model_dir) / "models" / sport / market
    directory.mkdir(parents=True, exist_ok=True)
    return directory / f"{model_id}.joblib"


def _relative_path(path: Path) -> str:
    try:
        return str(path.resolve().relative_to(Path(registry._settings().model_dir).resolve()))
    except Exception:
        return str(path)


def _save_payload(payload: dict[str, Any], path: Path) -> None:
    temporary = path.with_suffix(".tmp")
    joblib.dump(payload, temporary)
    temporary.replace(path)


def _load_payload(record: dict[str, Any]) -> dict[str, Any]:
    path = registry.resolve_artifact_path(record)
    if path is None or not path.exists():
        raise FileNotFoundError(f"Artifact for model '{record.get('model_id')}' is missing.")
    cache_key = str(path)
    mtime = path.stat().st_mtime
    with registry._LOCK:
        cached = _ARTIFACT_CACHE.get(cache_key)
        if cached is not None and cached[0] == mtime:
            _ARTIFACT_CACHE.move_to_end(cache_key)
            return cached[1]
    payload = joblib.load(path)
    if not isinstance(payload, dict):
        raise ValueError(f"Artifact for model '{record.get('model_id')}' is invalid.")
    with registry._LOCK:
        _ARTIFACT_CACHE[cache_key] = (mtime, payload)
        _ARTIFACT_CACHE.move_to_end(cache_key)
        while len(_ARTIFACT_CACHE) > MAX_CACHED_ARTIFACTS:
            _ARTIFACT_CACHE.popitem(last=False)
    return payload


def _trained_model_payload(
    model: FittedModel,
    calibrator: Calibrator | None,
    *,
    sport: str,
    market: str,
    algorithm: str,
    task: str,
    target_type: str,
    class_count: int,
    outcome_codes: list[str],
    feature_names: list[str],
    residual_std: float | None = None,
    target_mean: float | None = None,
    metadata: dict[str, Any] | None = None,
) -> dict[str, Any]:
    return {
        "kind": "market_model",
        "sport": sport,
        "market": market,
        "algorithm": algorithm,
        "task": task,
        "target_type": target_type,
        "class_count": class_count,
        "outcome_codes": outcome_codes,
        "feature_names": feature_names,
        "model": model,
        "calibrator": calibrator,
        "residual_std": residual_std,
        "target_mean": target_mean,
        "metadata": metadata or {},
    }


def _fit_columns(
    prepared: PreparedMarketData,
    rows_subset: list[Any],
    task: str,
) -> tuple[np.ndarray, np.ndarray]:
    row_position = {id(row): index for index, row in enumerate(prepared.rows)}
    indices = [row_position[id(row)] for row in rows_subset if id(row) in row_position]
    x = prepared.x[indices]
    y = prepared.y[indices]
    return x, y


def train_candidate(
    sport: str,
    market: str,
    algorithm: str,
    matches: list[Any],
    *,
    notes: str | None = None,
    hyperparameters: dict[str, Any] | None = None,
    calibration_method: str = "auto",
    min_eval_samples: int | None = None,
    dataset_version_override: str | None = None,
) -> dict[str, Any]:
    sport_code = normalize_sport(sport)
    market_spec = get_market(sport_code, market)
    market_code = market_spec.code
    task = "regression" if market_spec.target_type == "regression" else "classification"
    alg = normalize_algorithm(algorithm)
    if alg not in ALGORITHMS:
        raise ValueError(f"Unknown algorithm '{algorithm}'.")
    if not algorithm_supports(alg, task):
        raise ValueError(f"Algorithm '{alg}' does not support task '{task}' for {sport_code}/{market_code}.")
    if market_spec.compatible_families and ALGORITHMS[alg].family not in market_spec.compatible_families:
        raise ValueError(
            f"Algorithm '{alg}' ({ALGORITHMS[alg].family}) is not compatible with {sport_code}/{market_code}."
        )
    available, reason = algorithm_available(alg)
    if not available:
        raise AlgorithmUnavailable(reason or f"Algorithm '{alg}' is unavailable.")

    settings = registry._settings()
    model_id = f"ml-{sport_code}-{market_code}-{alg}-{uuid.uuid4().hex[:10]}"
    version = registry.next_version(sport_code, market_code, alg)
    now = datetime.now(UTC).isoformat()
    placeholder = {
        "model_id": model_id,
        "algorithm": alg,
        "model_type": "market_model",
        "version": version,
        "sport": sport_code,
        "market": market_code,
        "markets": [market_code],
        "task": task,
        "target_type": market_spec.target_type,
        "outcome_codes": outcome_codes_for(market_spec),
        "class_count": len(outcome_codes_for(market_spec)),
        "dataset_version": dataset_version_override or "pending",
        "training_date": now,
        "training_duration_ms": None,
        "features_used": [],
        "hyperparameters": hyperparameters or {},
        "validation_metrics": {},
        "calibration_metrics": {},
        "artifact_path": None,
        "status": registry.TRAINING,
        "is_champion": False,
        "is_incumbent": False,
        "promotion_recommendation": {"recommended": False, "reasons": ["Training is in progress."]},
        "created_at": now,
        "updated_at": now,
        "notes": notes,
    }
    registry.register_model(placeholder)
    started = time.perf_counter()

    try:
        prepared = prepare_market_data(matches, sport_code, market_code)
        minimum_rows = max(20, market_spec.minimum_samples)
        if len(prepared.rows) < minimum_rows:
            raise ValueError(
                f"Only {len(prepared.rows)} rows have the target for {sport_code}/{market_code}; "
                f"at least {minimum_rows} are required."
            )
        train_rows, validation_rows = chronological_split(
            prepared.rows,
            validation_fraction=0.2,
            min_train=max(10, min(20, len(prepared.rows) // 2)),
            min_validation=5,
        )
        x_train, y_train = _fit_columns(prepared, train_rows, task)
        x_valid, y_valid = _fit_columns(prepared, validation_rows, task)

        if task == "classification" and len(np.unique(y_train)) < 2:
            raise ValueError("Training split needs at least two classes for classification.")

        base_model = fit_model(
            alg,
            task,
            x_train,
            y_train,
            seed=settings.random_seed,
            hyperparameters=hyperparameters,
            feature_names=prepared.feature_names,
            class_count=prepared.class_count,
        )

        calibrator: Calibrator | None = None
        calibration_details: dict[str, Any] = {}
        residual_std: float | None = None
        target_mean: float | None = None

        if task == "classification":
            raw_probabilities = base_model.predict_proba(x_valid)
            calibrator, calibrated, calibration_details = calibrate_and_evaluate(
                y_valid, raw_probabilities, calibration_method
            )
            validation_metrics = classification_metrics(y_valid, calibrated)
            validation_metrics.update(
                {
                    "validation_samples": int(len(y_valid)),
                    "outcome_accuracy": validation_metrics.get("accuracy"),
                    "outcome_log_loss": validation_metrics.get("log_loss"),
                    "calibration_error": validation_metrics.get("calibration_error"),
                }
            )
            validation_metrics["betting_metrics"] = betting_metrics(
                validation_rows,
                y_valid,
                calibrated,
                prepared.outcome_codes,
            )
            # Refit on all history for production serving, keeping the
            # calibrator fitted on the held-out chronological window.
            production_model = fit_model(
                alg,
                task,
                prepared.x,
                prepared.y,
                seed=settings.random_seed,
                hyperparameters=hyperparameters,
                feature_names=prepared.feature_names,
                class_count=prepared.class_count,
            )
            calibration_record = {
                "method": calibrator.method,
                "ece_before": calibration_details.get("ece_before"),
                "ece_after": calibration_details.get("ece_after"),
                "brier_before": calibration_details.get("brier_before"),
                "brier_after": calibration_details.get("brier_after"),
                "log_loss_before": calibration_details.get("log_loss_before"),
                "log_loss_after": calibration_details.get("log_loss_after"),
                "samples": calibration_details.get("samples"),
            }
        else:
            validation_predictions = base_model.predict(x_valid)
            validation_metrics = regression_metrics(y_valid, validation_predictions)
            validation_metrics["validation_samples"] = int(len(y_valid))
            residual_std = max(1e-6, float(validation_metrics.get("rmse") or 1.0))
            target_mean = float(np.mean(prepared.y)) if len(prepared.y) else 0.0
            production_model = fit_model(
                alg,
                task,
                prepared.x,
                prepared.y,
                seed=settings.random_seed,
                hyperparameters=hyperparameters,
                feature_names=prepared.feature_names,
            )
            calibration_record = {"method": "not_applicable", "samples": int(len(y_valid))}

        artifact_path = _artifact_path(sport_code, market_code, model_id)
        payload = _trained_model_payload(
            production_model,
            calibrator,
            sport=sport_code,
            market=market_code,
            algorithm=alg,
            task=task,
            target_type=market_spec.target_type,
            class_count=prepared.class_count,
            outcome_codes=prepared.outcome_codes,
            feature_names=prepared.feature_names,
            residual_std=residual_std,
            target_mean=target_mean,
            metadata={"notes": notes, "calibration": calibration_record},
        )
        _save_payload(payload, artifact_path)

        champion = registry.get_champion(sport_code, market_code)
        pseudo = {
            "task": task,
            "validation_metrics": validation_metrics,
            "calibration_metrics": calibration_record,
        }
        recommendation = registry.promotion_recommendation(
            pseudo,
            champion,
            minimum_samples=int(min_eval_samples or getattr(settings, "minimum_evaluation_samples", 30)),
        )
        duration_ms = int((time.perf_counter() - started) * 1000)

        record = {
            **placeholder,
            "training_date": datetime.now(UTC).isoformat(),
            "training_duration_ms": duration_ms,
            "dataset_version": prepared.dataset_version,
            "features_used": prepared.feature_names,
            "feature_count": len(prepared.feature_names),
            "hyperparameters": production_model.hyperparameters,
            "validation_metrics": validation_metrics,
            "calibration_metrics": calibration_record,
            "artifact_path": _relative_path(artifact_path),
            "artifact_size_bytes": artifact_path.stat().st_size,
            "status": registry.CHALLENGER,
            "class_count": prepared.class_count,
            "outcome_codes": prepared.outcome_codes,
            "promotion_recommendation": recommendation,
            "dataset": {
                "samples": int(len(prepared.rows)),
                "train_samples": int(len(train_rows)),
                "validation_samples": int(len(validation_rows)),
                "removed_duplicates": prepared.removed_duplicates,
                "skipped_missing_target": prepared.skipped_missing_target,
            },
            "feature_baseline": prepared.feature_baseline,
            "residual_std": residual_std,
            "target_mean": target_mean,
            "updated_at": datetime.now(UTC).isoformat(),
        }
        saved = registry.register_model(record)
        registry.record_deployment_note(
            {
                "action": "register",
                "sport": sport_code,
                "market": market_code,
                "model_id": model_id,
                "actor": "system:training",
                "reason": notes or "Candidate trained and registered.",
                "validation_metrics": validation_metrics,
            }
        )
        return saved
    except Exception as exception:
        registry.set_status(
            model_id,
            registry.FAILED,
            {"error": str(exception), "failed_at": datetime.now(UTC).isoformat()},
        )
        raise


def default_algorithms(task: str) -> list[str]:
    if task == "regression":
        return ["xgboost", "ridge_regression", "random_forest"]
    return ["xgboost", "logistic_regression", "random_forest"]


def train_candidates(
    sport: str,
    market: str,
    matches: list[Any],
    algorithms: list[str] | None = None,
    *,
    notes: str | None = None,
    hyperparameters: dict[str, Any] | None = None,
    calibration_method: str = "auto",
    min_eval_samples: int | None = None,
) -> dict[str, Any]:
    sport_code = normalize_sport(sport)
    market_spec = get_market(sport_code, market)
    task = "regression" if market_spec.target_type == "regression" else "classification"
    requested = algorithms or default_algorithms(task)
    results: list[dict[str, Any]] = []
    errors: list[dict[str, Any]] = []

    for algorithm in requested:
        try:
            record = train_candidate(
                sport_code,
                market_spec.code,
                algorithm,
                matches,
                notes=notes,
                hyperparameters=hyperparameters,
                calibration_method=calibration_method,
                min_eval_samples=min_eval_samples,
            )
            results.append(
                {
                    "model_id": record["model_id"],
                    "algorithm": record["algorithm"],
                    "version": record["version"],
                    "status": record["status"],
                    "validation_metrics": record.get("validation_metrics", {}),
                    "calibration_metrics": record.get("calibration_metrics", {}),
                    "promotion_recommendation": record.get("promotion_recommendation", {}),
                }
            )
        except Exception as exception:
            errors.append({"algorithm": algorithm, "error": str(exception)})

    return {
        "sport": sport_code,
        "market": market_spec.code,
        "task": task,
        "results": results,
        "errors": errors,
        "trained": len(results),
    }


def compare_algorithms(
    sport: str,
    market: str,
    matches: list[Any],
    algorithms: list[str] | None = None,
    *,
    folds: int = 4,
    calibration_method: str = "auto",
) -> dict[str, Any]:
    sport_code = normalize_sport(sport)
    market_spec = get_market(sport_code, market)
    task = "regression" if market_spec.target_type == "regression" else "classification"
    requested = algorithms or compatible_algorithms(task, market_spec.compatible_families)
    prepared = prepare_market_data(matches, sport_code, market_spec.code)
    minimum_rows = max(20, market_spec.minimum_samples)
    if len(prepared.rows) < minimum_rows:
        raise ValueError(
            f"Only {len(prepared.rows)} rows have the target for {sport_code}/{market_spec.code}; "
            f"at least {minimum_rows} are required to compare algorithms."
        )
    fold_count = max(2, min(int(folds), 8, max(2, len(prepared.rows) // 12)))
    windows = chronological_folds(
        prepared.rows,
        folds=fold_count,
        min_train=max(8, min(15, len(prepared.rows) // 3)),
    )
    row_position = {id(row): index for index, row in enumerate(prepared.rows)}

    results: list[dict[str, Any]] = []
    for algorithm in requested:
        alg = normalize_algorithm(algorithm)
        available, reason = algorithm_available(alg)
        if alg not in ALGORITHMS or not algorithm_supports(alg, task):
            results.append(
                {
                    "algorithm": alg,
                    "available": False,
                    "error": reason or f"Algorithm not compatible with task '{task}'.",
                }
            )
            continue
        if not available:
            results.append({"algorithm": alg, "available": False, "error": reason})
            continue
        if market_spec.compatible_families and ALGORITHMS[alg].family not in market_spec.compatible_families:
            results.append(
                {
                    "algorithm": alg,
                    "available": False,
                    "error": f"Algorithm family '{ALGORITHMS[alg].family}' is not compatible with this market.",
                }
            )
            continue

        started = time.perf_counter()
        fold_metrics: list[dict[str, Any]] = []
        y_parts: list[np.ndarray] = []
        pred_parts: list[np.ndarray] = []
        test_rows: list[Any] = []
        error: str | None = None
        try:
            for fold_index, (train_rows, test_rows_fold) in enumerate(windows):
                train_indices = [row_position[id(row)] for row in train_rows]
                test_indices = [row_position[id(row)] for row in test_rows_fold]
                x_train, y_train = prepared.x[train_indices], prepared.y[train_indices]
                x_test, y_test = prepared.x[test_indices], prepared.y[test_indices]
                if task == "classification" and len(np.unique(y_train)) < 2:
                    continue
                model = fit_model(
                    alg,
                    task,
                    x_train,
                    y_train,
                    seed=registry._settings().random_seed,
                    feature_names=prepared.feature_names,
                    class_count=prepared.class_count,
                )
                if task == "classification":
                    predictions = model.predict_proba(x_test)
                    fold_metric = classification_metrics(y_test, predictions)
                else:
                    predictions = model.predict(x_test)
                    fold_metric = regression_metrics(y_test, predictions)
                fold_metric["fold"] = fold_index + 1
                fold_metric["train_samples"] = int(len(y_train))
                fold_metric["test_samples"] = int(len(y_test))
                fold_metrics.append(fold_metric)
                y_parts.append(np.asarray(y_test))
                pred_parts.append(np.asarray(predictions))
                test_rows.extend(test_rows_fold)
        except Exception as exception:
            error = str(exception)

        if error is not None or not fold_metrics:
            results.append(
                {
                    "algorithm": alg,
                    "available": True,
                    "error": error or "No valid walk-forward folds could be evaluated.",
                    "folds": fold_metrics,
                }
            )
            continue

        y_all = np.concatenate(y_parts)
        pred_all = np.vstack(pred_parts) if task == "classification" else np.concatenate(pred_parts)
        if task == "classification":
            metrics = classification_metrics(y_all, pred_all)
            if market_spec.code == "match_result":
                metrics["betting_metrics"] = betting_metrics(test_rows, y_all, pred_all, prepared.outcome_codes)
            else:
                metrics["betting_metrics"] = {
                    "available": False,
                    "reason": "Betting metrics are collected for match_result odds snapshots only.",
                    "evaluated_predictions": 0,
                }
            score = (
                float(metrics.get("log_loss") or 99.0) + float(metrics.get("brier_score") or 99.0),
                -float(metrics.get("accuracy") or 0.0),
            )
        else:
            metrics = regression_metrics(y_all, pred_all)
            score = (float(metrics.get("rmse") or 1e9) + float(metrics.get("mae") or 1e9),)

        results.append(
            {
                "algorithm": alg,
                "family": ALGORITHMS[alg].family,
                "available": True,
                "task": task,
                "metrics": metrics,
                "folds": fold_metrics,
                "duration_ms": int((time.perf_counter() - started) * 1000),
                "score": score,
            }
        )

    usable = [result for result in results if result.get("available") and result.get("error") is None]
    usable.sort(key=lambda item: item.get("score", (1e9,)))
    for rank, result in enumerate(usable, start=1):
        result["rank"] = rank
        result.pop("score", None)
    for result in results:
        result.pop("score", None)

    comparison = {
        "sport": sport_code,
        "market": market_spec.code,
        "task": task,
        "dataset_version": prepared.dataset_version,
        "samples": int(len(prepared.rows)),
        "folds": len(windows),
        "removed_duplicates": prepared.removed_duplicates,
        "skipped_missing_target": prepared.skipped_missing_target,
        "algorithms": results,
        "ranking": [result["algorithm"] for result in usable],
        "best_algorithm": usable[0]["algorithm"] if usable else None,
        "best_metrics": usable[0].get("metrics") if usable else None,
        "generated_at": datetime.now(UTC).isoformat(),
    }
    stored = registry.record_comparison(comparison)
    return stored


# ---------------------------------------------------------------------------
# Ensembles
# ---------------------------------------------------------------------------

ENSEMBLE_METHOD_ALIASES = {
    "weighted_probability_average": "weighted_probability_average",
    "weighted": "weighted_probability_average",
    "weighted_average": "weighted_probability_average",
    "weighted_probability": "weighted_probability_average",
    "soft_voting": "soft_voting",
    "soft_vote": "soft_voting",
    "stacking": "stacking",
    "stack": "stacking",
    "meta_learning": "meta_learning",
    "meta_learner": "meta_learning",
    "sport_specific": "sport_specific",
    "sport_specific_ensemble": "sport_specific",
}
ENSEMBLE_METHODS = tuple(sorted(set(ENSEMBLE_METHOD_ALIASES.values())))


def _normalise_ensemble_method(method: str) -> str:
    key = (method or "weighted_probability_average").strip().lower().replace("-", "_").replace(" ", "_")
    if key not in ENSEMBLE_METHOD_ALIASES:
        raise ValueError(f"Unsupported ensemble method '{method}'. Available: {', '.join(ENSEMBLE_METHODS)}.")
    return ENSEMBLE_METHOD_ALIASES[key]


def _member_outputs(
    member_payload: dict[str, Any],
    x: np.ndarray,
) -> np.ndarray:
    model: FittedModel = member_payload["model"]
    if member_payload.get("task") == "classification":
        probabilities = model.predict_proba(x)
        calibrator = member_payload.get("calibrator")
        if isinstance(calibrator, Calibrator):
            probabilities = calibrator.transform(probabilities)
        return normalise_probabilities(probabilities, int(member_payload.get("class_count") or probabilities.shape[1]))
    return model.predict(x).reshape(-1, 1)


def _optimise_weights(
    outputs: list[np.ndarray],
    y: np.ndarray,
    task: str,
    class_count: int,
) -> np.ndarray:
    from scipy.optimize import minimize

    member_count = len(outputs)
    equal = np.full(member_count, 1.0 / member_count, dtype=float)

    def combined(weights: np.ndarray) -> np.ndarray:
        stacked = np.stack([weights[index] * output for index, output in enumerate(outputs)])
        return stacked.sum(axis=0)

    def objective(weights: np.ndarray) -> float:
        weights = np.asarray(weights, dtype=float)
        if task == "classification":
            probabilities = normalise_probabilities(combined(weights), class_count)
            return float(-np.mean(np.log(np.clip(probabilities[np.arange(len(y)), y], 1e-9, 1.0))))
        predictions = combined(weights).reshape(-1)
        return float(np.mean((predictions - y) ** 2))

    try:
        result = minimize(
            objective,
            equal,
            method="SLSQP",
            bounds=[(0.0, 1.0)] * member_count,
            constraints={"type": "eq", "fun": lambda weights: float(np.sum(weights) - 1.0)},
            options={"maxiter": 100, "ftol": 1e-8},
        )
        weights = np.asarray(result.x, dtype=float) if result.success else equal
        weights = np.clip(weights, 0.0, 1.0)
        total = float(weights.sum())
        if total <= 0 or not np.isfinite(total):
            return equal
        return weights / total
    except Exception:
        logger.exception("Weight optimisation failed; falling back to equal weights")
        return equal


def _predict_component_single(
    record: dict[str, Any],
    payload: dict[str, Any],
    features: FixtureFeatures,
) -> tuple[np.ndarray | float, int]:
    model: FittedModel = payload["model"]
    sport_code = str(payload.get("sport") or record.get("sport"))
    market_code = str(payload.get("market") or record.get("market") or "")
    x = _vector_for(sport_code, features, market_code).reshape(1, -1)
    if payload.get("task") == "classification":
        probabilities = model.predict_proba(x)
        calibrator = payload.get("calibrator")
        if isinstance(calibrator, Calibrator):
            probabilities = calibrator.transform(probabilities)
        class_count = int(payload.get("class_count") or probabilities.shape[1])
        return normalise_probabilities(probabilities, class_count)[0], class_count
    return float(model.predict(x)[0]), 0


def create_ensemble(
    sport: str,
    market: str,
    name: str,
    method: str,
    member_ids: list[str],
    matches: list[Any],
    *,
    min_eval_samples: int | None = None,
) -> dict[str, Any]:
    sport_code = normalize_sport(sport)
    market_spec = get_market(sport_code, market)
    method_key = _normalise_ensemble_method(method)
    unique_members = list(dict.fromkeys(member_ids))
    if len(unique_members) < 2:
        raise ValueError("An ensemble requires at least two distinct member models.")
    members: list[dict[str, Any]] = []
    payloads: list[dict[str, Any]] = []
    for member_id in unique_members:
        record = registry.get_model(member_id)
        if record is None:
            raise ValueError(f"Ensemble member '{member_id}' is not registered.")
        if record.get("sport") != sport_code or record.get("market") != market_spec.code:
            raise ValueError(f"Ensemble member '{member_id}' belongs to a different sport or market.")
        if record.get("model_type") == "ensemble":
            raise ValueError("Nested ensembles are not supported; select base models only.")
        payload = _load_payload(record)
        if payload.get("task") != ("regression" if market_spec.target_type == "regression" else "classification"):
            raise ValueError(f"Ensemble member '{member_id}' does not match the market task.")
        members.append(record)
        payloads.append(payload)

    task = "regression" if market_spec.target_type == "regression" else "classification"
    prepared = prepare_market_data(matches, sport_code, market_spec.code)
    if len(prepared.rows) < 20:
        raise ValueError("At least 20 out-of-sample rows with targets are required to evaluate an ensemble.")
    feature_names = prepared.feature_names
    for payload in payloads:
        if payload.get("feature_names") != feature_names:
            raise ValueError("Ensemble members must share the current feature schema.")
    class_count = prepared.class_count
    outputs = [_member_outputs(payload, prepared.x) for payload in payloads]

    split = max(10, int(len(prepared.rows) * 0.55))
    split = min(split, len(prepared.rows) - 5)
    if split < 10:
        raise ValueError("Not enough rows for chronological ensemble weight fitting and validation.")
    fit_slice = slice(0, split)
    holdout_slice = slice(split, len(prepared.rows))
    y_fit = prepared.y[fit_slice]
    y_holdout = prepared.y[holdout_slice]

    meta_model: FittedModel | None = None
    weights: list[float] = [1.0 / len(outputs)] * len(outputs)
    meta_coefficients: dict[str, Any] | None = None

    if task == "classification":
        if method_key in {"stacking", "meta_learning"}:
            from sklearn.linear_model import LogisticRegression

            stacked_fit = _stack_classification(outputs, fit_slice)
            meta_estimator = LogisticRegression(C=0.5, max_iter=500)
            present = np.unique(y_fit)
            if len(present) < 2:
                raise ValueError("Meta-learner training split needs at least two outcome classes.")
            meta_estimator.fit(stacked_fit, y_fit)
            meta_model = FittedModel(
                algorithm=f"meta:{method_key}",
                task="classification",
                estimator=meta_estimator,
                class_count=class_count,
                feature_names=[],
                hyperparameters={"C": 0.5, "max_iter": 500},
                class_labels=list(range(class_count)),
            )
            stacked_holdout = _stack_classification(outputs, holdout_slice)
            ensemble_predictions = meta_model.predict_proba(stacked_holdout)
            coefficients = getattr(meta_estimator, "coef_", None)
            if coefficients is not None:
                contribution = _coefficient_contributions(np.abs(np.asarray(coefficients)), len(outputs), class_count)
                weights = [float(value) for value in contribution]
                meta_coefficients = {"coef": np.asarray(coefficients).tolist()}
        else:
            if method_key in {"soft_voting", "weighted_probability_average", "sport_specific"}:
                if method_key == "soft_voting":
                    weights = [1.0 / len(outputs)] * len(outputs)
                else:
                    weights = [float(value) for value in _optimise_weights(outputs, y_fit, task, class_count)]
            else:
                raise ValueError(f"Unsupported ensemble method '{method}'.")
            ensemble_predictions = _weighted_combine(outputs, weights, task, class_count)[holdout_slice]
    else:
        if method_key in {"stacking", "meta_learning"}:
            from sklearn.linear_model import Ridge

            stacked_fit = _stack_regression(outputs, fit_slice)
            meta_estimator = Ridge(alpha=1.0)
            meta_estimator.fit(stacked_fit, y_fit)
            meta_model = FittedModel(
                algorithm=f"meta:{method_key}",
                task="regression",
                estimator=meta_estimator,
                class_count=0,
                feature_names=[],
                hyperparameters={"alpha": 1.0},
            )
            stacked_holdout = _stack_regression(outputs, holdout_slice)
            ensemble_predictions = meta_model.predict(stacked_holdout)
            coefficients = getattr(meta_estimator, "coef_", None)
            if coefficients is not None:
                values = np.abs(np.asarray(coefficients, dtype=float)).reshape(len(outputs))
                total = float(values.sum()) or 1.0
                weights = [float(value / total) for value in values]
                meta_coefficients = {"coef": np.asarray(coefficients).tolist(), "intercept": float(meta_estimator.intercept_)}
        else:
            if method_key == "soft_voting":
                weights = [1.0 / len(outputs)] * len(outputs)
            else:
                weights = [float(value) for value in _optimise_weights(outputs, y_fit, task, class_count)]
            ensemble_predictions = _weighted_combine(outputs, weights, task, class_count)[holdout_slice]

    if task == "classification":
        ensemble_metrics = classification_metrics(y_holdout, ensemble_predictions)
        component_metrics: list[dict[str, Any]] = []
        for member, output in zip(members, outputs, strict=True):
            metrics = classification_metrics(y_holdout, output[holdout_slice])
            component_metrics.append(
                {
                    "model_id": member["model_id"],
                    "algorithm": member.get("algorithm"),
                    "metrics": metrics,
                    "score": float(metrics.get("log_loss") or 99.0) + float(metrics.get("brier_score") or 99.0),
                }
            )
        ensemble_score = float(ensemble_metrics.get("log_loss") or 99.0) + float(ensemble_metrics.get("brier_score") or 99.0)
        best_component = min(component_metrics, key=lambda item: item["score"])
        best_score = float(best_component["score"])
        best_metrics = best_component["metrics"]
        tolerance = 0.002 * max(1.0, abs(best_score))
        no_regression = (
            float(ensemble_metrics.get("log_loss") or 99.0) <= float(best_metrics.get("log_loss") or 99.0) + tolerance
            and float(ensemble_metrics.get("brier_score") or 99.0) <= float(best_metrics.get("brier_score") or 99.0) + tolerance
        )
        ece = float(ensemble_metrics.get("calibration_error") or 0.0)
        calibrated_ok = ece <= max(0.12, float(best_metrics.get("calibration_error") or 0.0) + 0.05)
        improved = ensemble_score < best_score - 1e-4 and no_regression and calibrated_ok
    else:
        ensemble_metrics = regression_metrics(y_holdout, ensemble_predictions)
        component_metrics = []
        for member, output in zip(members, outputs, strict=True):
            metrics = regression_metrics(y_holdout, output[holdout_slice].reshape(-1))
            component_metrics.append(
                {
                    "model_id": member["model_id"],
                    "algorithm": member.get("algorithm"),
                    "metrics": metrics,
                    "score": float(metrics.get("rmse") or 1e9) + float(metrics.get("mae") or 1e9),
                }
            )
        ensemble_score = float(ensemble_metrics.get("rmse") or 1e9) + float(ensemble_metrics.get("mae") or 1e9)
        best_component = min(component_metrics, key=lambda item: item["score"])
        best_score = float(best_component["score"])
        best_metrics = best_component["metrics"]
        tolerance = 0.002 * max(1.0, abs(best_score))
        no_regression = (
            float(ensemble_metrics.get("rmse") or 1e9) <= float(best_metrics.get("rmse") or 1e9) + tolerance
            and float(ensemble_metrics.get("mae") or 1e9) <= float(best_metrics.get("mae") or 1e9) + tolerance
        )
        improved = ensemble_score < best_score - 1e-4 and no_regression

    correlations = _member_correlations(outputs, holdout_slice)
    high_correlation = any(abs(value) >= 0.98 for value in correlations.values())
    evaluation_samples = int(len(y_holdout))
    minimum_samples = int(min_eval_samples or getattr(registry._settings(), "minimum_evaluation_samples", 30))
    reasons: list[str] = []
    if evaluation_samples < minimum_samples:
        reasons.append(
            f"Insufficient ensemble evaluation sample ({evaluation_samples} < {minimum_samples})."
        )
    if not improved:
        reasons.append(
            f"Ensemble did not improve on its best component ({ensemble_score:.4f} vs {best_score:.4f})."
        )
    if high_correlation and not improved:
        reasons.append("Members are highly correlated and combining them adds no validated improvement.")
    if high_correlation and improved:
        reasons.append("Members are highly correlated but the ensemble still improved out-of-sample.")

    component_gate = improved and evaluation_samples >= minimum_samples
    calibration_record = {
        "method": "native" if method_key in {"stacking", "meta_learning"} else "weighted_average",
        "ece_after": ensemble_metrics.get("calibration_error"),
        "brier_after": ensemble_metrics.get("brier_score"),
        "log_loss_after": ensemble_metrics.get("log_loss"),
        "samples": evaluation_samples,
    }
    champion = registry.get_champion(sport_code, market_spec.code)
    pseudo = {"task": task, "validation_metrics": ensemble_metrics, "calibration_metrics": calibration_record}
    champion_gate = registry.promotion_recommendation(pseudo, champion, minimum_samples=minimum_samples)
    recommended = bool(component_gate and champion_gate.get("recommended"))
    all_reasons = reasons + list(champion_gate.get("reasons") or [])
    if component_gate and champion_gate.get("recommended"):
        all_reasons = [f"Ensemble improved on best component ({ensemble_score:.4f} vs {best_score:.4f})."] + all_reasons

    model_id = f"ensemble-{sport_code}-{market_spec.code}-{method_key}-{uuid.uuid4().hex[:8]}"
    version = registry.next_version(sport_code, market_spec.code, f"ensemble:{method_key}")
    now = datetime.now(UTC).isoformat()
    artifact_path = _artifact_path(sport_code, market_spec.code, model_id)
    ensemble_payload = {
        "kind": "ensemble",
        "ensemble_method": method_key,
        "member_ids": unique_members,
        "weights": weights,
        "meta_model": meta_model,
        "task": task,
        "class_count": class_count,
        "outcome_codes": prepared.outcome_codes,
        "feature_names": feature_names,
        "sport": sport_code,
        "market": market_spec.code,
        "residual_std": (
            float(ensemble_metrics.get("rmse") or 1.0) if task == "regression" else None
        ),
    }
    _save_payload(ensemble_payload, artifact_path)

    member_weights = {
        member_id: round(float(weight), 6) for member_id, weight in zip(unique_members, weights, strict=True)
    }
    record = {
        "model_id": model_id,
        "algorithm": f"ensemble:{method_key}",
        "model_type": "ensemble",
        "ensemble_method": method_key,
        "name": name,
        "version": version,
        "sport": sport_code,
        "market": market_spec.code,
        "markets": [market_spec.code],
        "task": task,
        "target_type": market_spec.target_type,
        "class_count": class_count,
        "outcome_codes": prepared.outcome_codes,
        "member_ids": unique_members,
        "member_weights": member_weights,
        "weights": weights,
        "dataset_version": prepared.dataset_version,
        "training_date": now,
        "training_duration_ms": None,
        "features_used": feature_names,
        "hyperparameters": {
            "method": method_key,
            "members": unique_members,
            "weights": member_weights,
            "fit_samples": int(split),
            "evaluation_samples": evaluation_samples,
            **(meta_coefficients or {}),
        },
        "validation_metrics": ensemble_metrics,
        "calibration_metrics": calibration_record,
        "artifact_path": _relative_path(artifact_path),
        "status": registry.CHALLENGER if recommended else registry.TRAINED,
        "is_champion": False,
        "is_incumbent": False,
        "promotion_recommendation": {
            "recommended": recommended,
            "reasons": all_reasons,
            "checks": {
                **champion_gate.get("checks", {}),
                "component_gate": component_gate,
                "best_component_model_id": best_component["model_id"],
                "best_component_score": round(best_score, 6),
                "ensemble_score": round(ensemble_score, 6),
                "high_correlation": high_correlation,
                "component_scores": component_metrics,
                "correlations": correlations,
            },
            "evaluated_at": now,
        },
        "feature_baseline": prepared.feature_baseline,
        "metadata": {
            "component_metrics": component_metrics,
            "correlations": correlations,
            "high_correlation": high_correlation,
            "evaluation_samples": evaluation_samples,
            "fit_samples": int(split),
            "notes": "Members are combined only when chronological holdout validation proves improvement.",
        },
        "created_at": now,
        "updated_at": now,
    }
    saved = registry.register_model(record)
    registry.record_deployment_note(
        {
            "action": "register_ensemble",
            "sport": sport_code,
            "market": market_spec.code,
            "model_id": model_id,
            "actor": "system:ensemble",
            "reason": name,
            "validation_metrics": ensemble_metrics,
        }
    )
    return saved


def _weighted_combine(outputs: list[np.ndarray], weights: list[float], task: str, class_count: int) -> np.ndarray:
    combined = None
    for output, weight in zip(outputs, weights, strict=True):
        contribution = weight * output
        combined = contribution if combined is None else combined + contribution
    assert combined is not None
    if task == "classification":
        return normalise_probabilities(combined, class_count)
    return combined.reshape(-1)


def _stack_classification(outputs: list[np.ndarray], window: slice) -> np.ndarray:
    parts = []
    for output in outputs:
        probabilities = normalise_probabilities(output, output.shape[1])
        parts.append(probabilities[window])
    return np.hstack(parts)


def _stack_regression(outputs: list[np.ndarray], window: slice) -> np.ndarray:
    parts = [output[window].reshape(-1) for output in outputs]
    return np.vstack(parts).T


def _coefficient_contributions(coefficients: np.ndarray, member_count: int, class_count: int) -> np.ndarray:
    array = np.asarray(coefficients, dtype=float)
    if array.ndim == 1:
        array = array.reshape(1, -1)
    per_member = []
    for index in range(member_count):
        start = index * class_count
        end = start + class_count
        per_member.append(float(array[:, start:end].sum()))
    values = np.asarray(per_member, dtype=float)
    total = float(values.sum())
    if total <= 0 or not np.isfinite(total):
        return np.full(member_count, 1.0 / member_count)
    return values / total


def _member_correlations(outputs: list[np.ndarray], holdout: slice) -> dict[str, float]:
    correlations: dict[str, float] = {}
    flattened = [np.asarray(output[holdout], dtype=float).reshape(len(output[holdout]), -1) for output in outputs]
    for i in range(len(flattened)):
        for j in range(i + 1, len(flattened)):
            a = flattened[i].reshape(-1)
            b = flattened[j].reshape(-1)
            if len(a) < 2 or np.std(a) == 0 or np.std(b) == 0:
                value = 1.0 if np.allclose(a, b) else 0.0
            else:
                value = float(np.corrcoef(a, b)[0, 1])
            correlations[f"{i}-{j}"] = round(value, 4) if np.isfinite(value) else 0.0
    return correlations


# ---------------------------------------------------------------------------
# Serving helpers
# ---------------------------------------------------------------------------


def active_model_for_market(sport: str, market: str) -> dict[str, Any] | None:
    sport_code = normalize_sport(sport)
    market_code = normalize_market(market, sport_code)
    record = registry.get_production(sport_code, market_code)
    if record is None:
        return None
    if record.get("model_type") == "legacy_bundle":
        return record
    return record


def predict_market_record(
    record: dict[str, Any],
    features: FixtureFeatures,
) -> dict[str, Any]:
    """Produce a calibrated prediction for one market from a registered model."""
    sport_code = normalize_sport(str(record.get("sport") or "football"))
    market_spec = get_market(sport_code, str(record.get("market") or "match_result"))

    def regression_extras(predicted: float, residual_std: float) -> dict[str, float]:
        if sport_code == "basketball":
            from app.statistical_models import (
                basketball_free_throws_line,
                basketball_halftime_line,
                basketball_line,
                basketball_spread_line,
            )

            if market_spec.code == "point_spread":
                line = features.market.point_spread_line
                if line is None:
                    line = basketball_spread_line(predicted)
                return {"line": float(line)}
            if market_spec.code == "total_points":
                line = features.market.points_total_line
                if line is None:
                    line = basketball_line(predicted)
                return {"line": float(line)}
            if market_spec.code == "team_points":
                line = features.market.home_team_points_line
                if line is None:
                    line = basketball_line(predicted)
                return {"line": float(line)}
            if market_spec.code == "total_free_throws":
                line = features.market.free_throws_total_line
                if line is None:
                    line = basketball_free_throws_line(predicted)
                return {"line": float(line)}
            if market_spec.code == "ht_total_points":
                return {"line": float(basketball_halftime_line(predicted))}
        if sport_code == "table_tennis":
            from app.statistical_models import (
                table_tennis_first_game_line,
                table_tennis_handicap_line,
                table_tennis_total_line,
            )

            if market_spec.code == "total_points":
                return {"line": float(table_tennis_total_line(predicted))}
            if market_spec.code == "first_game_total_points":
                return {"line": float(table_tennis_first_game_line(predicted))}
            if market_spec.code == "point_spread":
                return {"line": float(table_tennis_handicap_line(predicted))}
        return {"line": float(market_spec.line if market_spec.line is not None else 0.0)}
    if record.get("model_type") == "ensemble":
        ensemble_payload = _load_payload(record)
        method = str(ensemble_payload.get("ensemble_method") or "weighted_probability_average")
        task = str(ensemble_payload.get("task") or "classification")
        class_count = int(ensemble_payload.get("class_count") or len(outcome_codes_for(market_spec)))
        member_ids = ensemble_payload.get("member_ids") or []
        member_records = [registry.get_model(str(member_id)) for member_id in member_ids]
        if any(member is None for member in member_records):
            raise ValueError("Ensemble member record is missing.")
        component_outputs: list[np.ndarray] = []
        for member, member_id in zip(member_records, member_ids, strict=True):
            member_payload = _load_payload(member)  # type: ignore[arg-type]
            output, member_classes = _predict_component_single(member, member_payload, features)
            if task == "classification":
                component_outputs.append(
                    np.asarray(output, dtype=float).reshape(1, -1)
                    if member_classes == class_count
                    else normalise_probabilities(np.asarray(output).reshape(1, -1), class_count)
                )
            else:
                component_outputs.append(np.asarray([[float(output)]]))
        if task == "classification":
            if method in {"stacking", "meta_learning"} and ensemble_payload.get("meta_model") is not None:
                stacked = np.hstack([output for output in component_outputs])
                probabilities = ensemble_payload["meta_model"].predict_proba(stacked)[0]
            else:
                weights = ensemble_payload.get("weights") or [1.0 / len(component_outputs)] * len(component_outputs)
                probabilities = _weighted_combine(component_outputs, list(weights), task, class_count)[0]
            return {
                "model_id": record.get("model_id"),
                "algorithm": record.get("algorithm"),
                "model_version": str(record.get("model_id") or record.get("version")),
                "task": "classification",
                "outcome_codes": outcome_codes_for(market_spec) or [str(index) for index in range(class_count)],
                "probabilities": [float(value) for value in normalise_probabilities(probabilities, class_count)[0]],
                "calibrated": True,
                "calibration_method": "ensemble",
            }
        if method in {"stacking", "meta_learning"} and ensemble_payload.get("meta_model") is not None:
            stacked = np.hstack([output for output in component_outputs])
            predicted = float(ensemble_payload["meta_model"].predict(stacked)[0])
        else:
            weights = ensemble_payload.get("weights") or [1.0 / len(component_outputs)] * len(component_outputs)
            predicted = float(sum(float(weight) * float(output[0, 0]) for weight, output in zip(weights, component_outputs)))
        return {
            "model_id": record.get("model_id"),
            "algorithm": record.get("algorithm"),
            "model_version": str(record.get("model_id") or record.get("version")),
            "task": "regression",
            "predicted_value": predicted,
            "residual_std": float(ensemble_payload.get("residual_std") or 1.0),
            "calibrated": False,
            "calibration_method": "not_applicable",
            **regression_extras(predicted, float(ensemble_payload.get("residual_std") or 1.0)),
        }

    payload = _load_payload(record)
    model: FittedModel = payload["model"]
    x = _vector_for(sport_code, features, str(record.get("market") or market_spec.code)).reshape(1, -1)
    if payload.get("task") == "classification":
        probabilities = model.predict_proba(x)
        calibrator = payload.get("calibrator")
        if isinstance(calibrator, Calibrator):
            probabilities = calibrator.transform(probabilities)
        class_count = int(payload.get("class_count") or probabilities.shape[1])
        probabilities = normalise_probabilities(probabilities, class_count)[0]
        return {
            "model_id": record.get("model_id"),
            "algorithm": record.get("algorithm"),
            "model_version": str(record.get("model_id") or record.get("version")),
            "task": "classification",
            "outcome_codes": list(payload.get("outcome_codes") or outcome_codes_for(market_spec)),
            "probabilities": [float(value) for value in probabilities],
            "calibrated": True,
            "calibration_method": (payload.get("calibrator").method if isinstance(payload.get("calibrator"), Calibrator) else "none"),
        }
    predicted = float(model.predict(x)[0])
    residual_std = float(payload.get("residual_std") or record.get("residual_std") or 1.0)
    return {
        "model_id": record.get("model_id"),
        "algorithm": record.get("algorithm"),
        "model_version": str(record.get("model_id") or record.get("version")),
        "task": "regression",
        "predicted_value": predicted,
        "residual_std": residual_std,
        "calibrated": False,
        "calibration_method": "not_applicable",
        **regression_extras(predicted, residual_std),
    }


def regression_market_probabilities(
    market_spec: MarketSpec,
    predicted_value: float,
    residual_std: float,
    line_override: float | None = None,
) -> tuple[list[tuple[str, str, float]], float]:
    """Derive two-sided probabilities from a regression prediction.

    Uses the validated residual standard deviation; this is a distributional
    projection, not a fabricated certainty.
    """
    line = float(line_override if line_override is not None else (market_spec.line if market_spec.line is not None else 0.0))
    std = max(float(residual_std or 1.0), 1e-6)
    serve_meta = market_spec.metadata or {}
    outcomes = tuple(serve_meta.get("serve_outcomes") or ("over", "under"))
    # P(X > line) for normal residual around predicted_value.
    z = (line - predicted_value) / (std * math.sqrt(2.0))
    over_probability = 0.5 * math.erfc(z)
    over_probability = float(np.clip(over_probability, 0.01, 0.99))
    if outcomes == ("home", "away"):
        from app.statistical_models import spread_labels

        first_code, first_label = "home", "Home Covers"
        second_code, second_label = "away", "Away Covers"
        if market_spec.code == "point_spread":
            first_label, second_label = spread_labels(line)
        # For spread markets, home covers when margin > line.
        first_probability = over_probability
    else:
        first_code, first_label = "over", f"Over {line:g}"
        second_code, second_label = "under", f"Under {line:g}"
        first_probability = over_probability
    return (
        [
            (first_code, first_label, round(first_probability * 100, 2)),
            (second_code, second_label, round((1.0 - first_probability) * 100, 2)),
        ],
        predicted_value,
    )


# ---------------------------------------------------------------------------
# Hyperparameter optimisation
# ---------------------------------------------------------------------------

PARAMETER_GRIDS: dict[str, list[dict[str, Any]]] = {
    "xgboost": [
        {"n_estimators": 80, "max_depth": 2, "learning_rate": 0.05},
        {"n_estimators": 140, "max_depth": 2, "learning_rate": 0.03},
        {"n_estimators": 120, "max_depth": 3, "learning_rate": 0.04},
        {"n_estimators": 160, "max_depth": 3, "learning_rate": 0.03, "min_child_weight": 8},
    ],
    "lightgbm": [
        {"n_estimators": 100, "max_depth": 3, "num_leaves": 7, "learning_rate": 0.05},
        {"n_estimators": 160, "max_depth": 4, "num_leaves": 15, "learning_rate": 0.03},
    ],
    "catboost": [
        {"iterations": 100, "depth": 3, "learning_rate": 0.05},
        {"iterations": 160, "depth": 4, "learning_rate": 0.03, "l2_leaf_reg": 8.0},
    ],
    "logistic_regression": [{"C": 0.1}, {"C": 0.5}, {"C": 1.0}, {"C": 2.0}],
    "linear_regression": [{}],
    "ridge_regression": [{"alpha": 0.1}, {"alpha": 1.0}, {"alpha": 5.0}, {"alpha": 20.0}],
    "lasso_regression": [{"alpha": 0.001}, {"alpha": 0.01}, {"alpha": 0.05}],
    "elastic_net": [
        {"alpha": 0.001, "l1_ratio": 0.3},
        {"alpha": 0.01, "l1_ratio": 0.5},
        {"alpha": 0.05, "l1_ratio": 0.7},
    ],
    "random_forest": [
        {"n_estimators": 80, "max_depth": 4, "min_samples_leaf": 3},
        {"n_estimators": 120, "max_depth": 6, "min_samples_leaf": 4},
        {"n_estimators": 140, "max_depth": 8, "min_samples_leaf": 2},
    ],
    "extra_trees": [
        {"n_estimators": 80, "max_depth": 4, "min_samples_leaf": 3},
        {"n_estimators": 120, "max_depth": 6, "min_samples_leaf": 4},
        {"n_estimators": 140, "max_depth": 8, "min_samples_leaf": 2},
    ],
    "mlp": [
        {"hidden_layer_sizes": [24], "alpha": 0.01, "max_iter": 250},
        {"hidden_layer_sizes": [48], "alpha": 0.05, "max_iter": 300},
    ],
    "deep_neural_network": [
        {"hidden_layer_sizes": [48, 24], "alpha": 0.01, "max_iter": 300},
        {"hidden_layer_sizes": [64, 32, 16], "alpha": 0.03, "max_iter": 350},
    ],
    "lstm": [
        {"hidden_size": 24, "num_layers": 1, "epochs": 20, "learning_rate": 0.01},
        {"hidden_size": 40, "num_layers": 1, "epochs": 30, "learning_rate": 0.005},
    ],
    "gru": [
        {"hidden_size": 24, "num_layers": 1, "epochs": 20, "learning_rate": 0.01},
        {"hidden_size": 40, "num_layers": 1, "epochs": 30, "learning_rate": 0.005},
    ],
    "transformer": [
        {"hidden_size": 32, "n_heads": 2, "num_layers": 1, "epochs": 20, "learning_rate": 0.01},
        {"hidden_size": 48, "n_heads": 4, "num_layers": 1, "epochs": 30, "learning_rate": 0.005},
    ],
}


def tune_hyperparameters(
    sport: str,
    market: str,
    algorithm: str,
    matches: list[Any],
) -> dict[str, Any]:
    """Deterministic chronological grid search for one algorithm.

    Tuning is read-only: it returns the best configuration and every trial
    result without touching the registry or overwriting production.
    """
    sport_code = normalize_sport(sport)
    market_spec = get_market(sport_code, market)
    task = "regression" if market_spec.target_type == "regression" else "classification"
    alg = normalize_algorithm(algorithm)
    available, reason = algorithm_available(alg)
    if alg not in ALGORITHMS or not algorithm_supports(alg, task):
        raise ValueError(f"Algorithm '{algorithm}' does not support task '{task}'.")
    if not available:
        raise AlgorithmUnavailable(reason or f"Algorithm '{alg}' is unavailable.")

    grid = PARAMETER_GRIDS.get(alg, [{}])
    prepared = prepare_market_data(matches, sport_code, market_spec.code)
    if len(prepared.rows) < max(20, market_spec.minimum_samples):
        raise ValueError(
            f"At least {max(20, market_spec.minimum_samples)} rows with the target are required to tune {market_spec.code}."
        )
    train_rows, validation_rows = chronological_split(
        prepared.rows,
        validation_fraction=0.2,
        min_train=max(10, min(20, len(prepared.rows) // 2)),
        min_validation=5,
    )
    x_train, y_train = _fit_columns(prepared, train_rows, task)
    x_valid, y_valid = _fit_columns(prepared, validation_rows, task)
    if task == "classification" and len(np.unique(y_train)) < 2:
        raise ValueError("Training split needs at least two classes for classification.")

    trials: list[dict[str, Any]] = []
    for index, config in enumerate(grid):
        started = time.perf_counter()
        try:
            model = fit_model(
                alg,
                task,
                x_train,
                y_train,
                seed=registry._settings().random_seed,
                hyperparameters=config,
                feature_names=prepared.feature_names,
                class_count=prepared.class_count,
            )
            if task == "classification":
                metrics = classification_metrics(y_valid, model.predict_proba(x_valid))
                score_value = float(metrics.get("log_loss") or 99.0) + float(metrics.get("brier_score") or 99.0)
            else:
                metrics = regression_metrics(y_valid, model.predict(x_valid))
                score_value = float(metrics.get("mae") or 1e9) + float(metrics.get("rmse") or 1e9)
            trials.append(
                {
                    "trial": index + 1,
                    "hyperparameters": config,
                    "score": round(score_value, 6),
                    "metrics": metrics,
                    "duration_ms": int((time.perf_counter() - started) * 1000),
                    "status": "completed",
                }
            )
        except Exception as exception:
            trials.append(
                {
                    "trial": index + 1,
                    "hyperparameters": config,
                    "score": None,
                    "metrics": {},
                    "duration_ms": int((time.perf_counter() - started) * 1000),
                    "status": "failed",
                    "error": str(exception),
                }
            )

    completed = [trial for trial in trials if trial["status"] == "completed" and trial["score"] is not None]
    completed.sort(key=lambda item: float(item["score"]))
    if not completed:
        raise ValueError("No hyperparameter configuration could be trained on this dataset.")
    best = completed[0]
    return {
        "sport": sport_code,
        "market": market_spec.code,
        "task": task,
        "algorithm": alg,
        "dataset_version": prepared.dataset_version,
        "samples": int(len(prepared.rows)),
        "evaluation_samples": int(len(validation_rows)),
        "best_hyperparameters": best["hyperparameters"],
        "best_score": best["score"],
        "best_metrics": best["metrics"],
        "trials": trials,
        "objective": "log_loss + brier_score" if task == "classification" else "mae + rmse",
        "generated_at": datetime.now(UTC).isoformat(),
    }


# ---------------------------------------------------------------------------
# Monitoring
# ---------------------------------------------------------------------------


def record_prediction(features: FixtureFeatures, model_id: str | None = None) -> None:
    try:
        sport_code = normalize_sport(features.fixture.sport)
        _, _, vector_fn = _feature_tools(sport_code)
        feature_names, _, _ = _feature_tools(sport_code)
        values = [float(value) for value in vector_fn(features)]
        record_observation(sport_code, model_id or "serving", feature_names, values)
    except Exception:
        logger.exception("Unable to record prediction observation for drift monitoring")


def monitoring_report() -> dict[str, Any]:
    registry.bootstrap_legacy_models()
    overview = registry.overview()
    models = registry.list_models()
    production = [record for record in models if record.get("status") == registry.PRODUCTION]
    challengers = [record for record in models if record.get("status") == registry.CHALLENGER]
    feedback_map = registry._read_registry().get("feedback", {})
    sport_observations: dict[str, list[dict[str, Any]]] = {}

    monitored: list[dict[str, Any]] = []
    for record in production:
        sport_code = str(record.get("sport") or "football")
        feature_names = list(record.get("features_used") or [])
        if sport_code not in sport_observations:
            sport_observations[sport_code] = recent_observations(sport_code, limit=400)
        drift = feature_drift_report(
            record.get("feature_baseline"),
            sport_observations[sport_code],
            feature_names,
        )
        rows = feedback_map.get(record.get("model_id"), [])
        live_metrics = _aggregate_feedback(rows)
        degradation = _degradation_status(record, live_metrics)
        monitored.append(
            {
                "model_id": record.get("model_id"),
                "algorithm": record.get("algorithm"),
                "version": record.get("version"),
                "sport": sport_code,
                "market": record.get("market"),
                "model_type": record.get("model_type"),
                "validation_metrics": record.get("validation_metrics") or {},
                "calibration_metrics": record.get("calibration_metrics") or {},
                "live_metrics": live_metrics,
                "degradation": degradation,
                "feature_drift": drift,
                "data_drift": {
                    "status": drift.get("status", "unavailable"),
                    "available": drift.get("available", False),
                    "observations": drift.get("sample_size", 0),
                },
            }
        )

    return {
        "overview": overview,
        "monitoring": monitored,
        "challengers": [
            {
                "model_id": record.get("model_id"),
                "algorithm": record.get("algorithm"),
                "sport": record.get("sport"),
                "market": record.get("market"),
                "version": record.get("version"),
                "validation_metrics": record.get("validation_metrics") or {},
                "promotion_recommendation": record.get("promotion_recommendation") or {},
            }
            for record in challengers
        ],
        "comparisons": registry.list_comparisons(20),
        "deployments": registry.list_deployments(50),
        "generated_at": datetime.now(UTC).isoformat(),
    }


def _aggregate_feedback(rows: list[dict[str, Any]]) -> dict[str, Any]:
    if not rows:
        return {
            "samples": 0,
            "accuracy": None,
            "log_loss": None,
            "brier_score": None,
            "calibration_error": None,
            "mae": None,
            "rmse": None,
            "settled_at": None,
        }
    total_samples = 0.0
    weighted: dict[str, float] = {key: 0.0 for key in ("accuracy", "log_loss", "brier_score", "calibration_error", "mae", "rmse")}
    present: dict[str, bool] = {key: False for key in weighted}
    latest = None
    for row in rows:
        weight = float(row.get("samples") or 1)
        total_samples += weight
        latest = row.get("settled_at") or latest
        for key in weighted:
            value = row.get(key)
            if value is None:
                continue
            try:
                weighted[key] += float(value) * weight
                present[key] = True
            except (TypeError, ValueError):
                continue
    result: dict[str, Any] = {"samples": int(total_samples), "settled_at": latest}
    for key, value in weighted.items():
        result[key] = round(value / total_samples, 4) if total_samples > 0 and present[key] else None
    return result


def _degradation_status(record: dict[str, Any], live: dict[str, Any]) -> dict[str, Any]:
    validation = record.get("validation_metrics") or {}
    task = record.get("task")
    status = "healthy"
    reasons: list[str] = []
    if int(live.get("samples") or 0) < 30:
        return {
            "status": "insufficient_live_samples",
            "degraded": False,
            "reasons": [f"Only {int(live.get('samples') or 0)} settled live predictions; at least 30 are required."],
        }

    if task == "regression":
        baseline = _first_metric(validation, "mae", "goals_mae")
        live_mae = live.get("mae")
        if baseline is not None and live_mae is not None and float(live_mae) > float(baseline) * 1.15 + 0.02:
            status = "degraded"
            reasons.append(f"Live MAE {live_mae} exceeds validation MAE {baseline}.")
    else:
        baseline_log = _first_metric(validation, "log_loss", "outcome_log_loss", "served_outcome_log_loss")
        baseline_brier = _first_metric(validation, "brier_score")
        live_log = live.get("log_loss")
        live_brier = live.get("brier_score")
        if baseline_log is not None and live_log is not None and float(live_log) > float(baseline_log) * 1.15 + 0.02:
            status = "degraded"
            reasons.append(f"Live log loss {live_log} exceeds validation log loss {baseline_log}.")
        if baseline_brier is not None and live_brier is not None and float(live_brier) > float(baseline_brier) * 1.15 + 0.02:
            status = "degraded"
            reasons.append(f"Live Brier score {live_brier} exceeds validation Brier score {baseline_brier}.")
        live_ece = live.get("calibration_error")
        if live_ece is not None and float(live_ece) > 0.12:
            if status != "degraded":
                status = "watch"
            reasons.append(f"Live calibration error {live_ece} is above 0.12.")

    if status != "degraded" and live.get("calibration_error") is not None and float(live.get("calibration_error")) > 0.08:
        status = "watch"
        reasons.append("Calibration error is above 0.08.")

    return {"status": status, "degraded": status == "degraded", "reasons": reasons}


def _first_metric(metrics: dict[str, Any], *keys: str) -> float | None:
    for key in keys:
        value = metrics.get(key)
        if value is not None:
            try:
                return float(value)
            except (TypeError, ValueError):
                continue
    return None
