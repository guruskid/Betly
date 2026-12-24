from __future__ import annotations

import fcntl
import json
import logging
import os
import threading
import uuid
from contextlib import contextmanager
from datetime import UTC, datetime
from pathlib import Path
from typing import Any, Callable, Iterator

logger = logging.getLogger("betly.ai.registry")

REGISTERED = "registered"
TRAINING = "training"
TRAINED = "trained"
VALIDATING = "validating"
CHALLENGER = "challenger"
CHAMPION = "champion"
PRODUCTION = "production"
DEPRECATED = "deprecated"
FAILED = "failed"

MODEL_STATUSES = (
    REGISTERED,
    TRAINING,
    TRAINED,
    VALIDATING,
    CHALLENGER,
    CHAMPION,
    PRODUCTION,
    DEPRECATED,
    FAILED,
)

_LOCK = threading.RLock()
_BOOTSTRAP_CACHE: dict[str, str] = {}


def _now() -> str:
    return datetime.now(UTC).isoformat()


def _settings():
    from app.config import get_settings

    return get_settings()


def registry_path() -> Path:
    settings = _settings()
    path = Path(settings.model_dir)
    path.mkdir(parents=True, exist_ok=True)
    return path / "registry.json"


def _lock_path() -> Path:
    return registry_path().with_suffix(".lock")


def _empty_registry() -> dict[str, Any]:
    return {
        "schema_version": 1,
        "updated_at": _now(),
        "models": {},
        "champions": {},
        "deployments": [],
        "comparisons": [],
        "feedback": {},
        "deployment_sequence": 0,
    }


def _load_unlocked() -> dict[str, Any]:
    path = registry_path()
    if not path.exists():
        return _empty_registry()
    try:
        data = json.loads(path.read_text(encoding="utf-8"))
    except Exception:
        logger.exception("Registry file is unreadable; starting a fresh in-memory registry view")
        return _empty_registry()
    if not isinstance(data, dict) or not isinstance(data.get("models"), dict):
        return _empty_registry()
    base = _empty_registry()
    base.update(data)
    return base


def _write_unlocked(data: dict[str, Any]) -> None:
    path = registry_path()
    data["updated_at"] = _now()
    temporary = path.with_suffix(".tmp")
    temporary.write_text(json.dumps(data, indent=2, sort_keys=True, default=str), encoding="utf-8")
    os.replace(temporary, path)


@contextmanager
def _file_lock(exclusive: bool = False) -> Iterator[None]:
    with _LOCK:
        lock_path = _lock_path()
        lock_path.parent.mkdir(parents=True, exist_ok=True)
        with open(lock_path, "a+", encoding="utf-8") as handle:
            fcntl.flock(handle.fileno(), fcntl.LOCK_EX if exclusive else fcntl.LOCK_SH)
            try:
                yield
            finally:
                fcntl.flock(handle.fileno(), fcntl.LOCK_UN)


def _read_registry() -> dict[str, Any]:
    with _file_lock(exclusive=False):
        return _load_unlocked()


def _mutate_registry(mutator: Callable[[dict[str, Any]], Any]) -> Any:
    with _file_lock(exclusive=True):
        data = _load_unlocked()
        result = mutator(data)
        _write_unlocked(data)
        return result


def resolve_artifact_path(record: dict[str, Any]) -> Path | None:
    raw = record.get("artifact_path")
    if not raw:
        return None
    path = Path(str(raw))
    if path.is_absolute():
        return path
    settings = _settings()
    return Path(settings.model_dir) / path


def _relative_artifact_path(path: Path) -> str:
    try:
        return str(path.resolve().relative_to(Path(_settings().model_dir).resolve()))
    except Exception:
        return str(path)


def register_model(record: dict[str, Any]) -> dict[str, Any]:
    """Insert or update a model record. Existing unknown fields are preserved."""
    now = _now()

    def mutate(data: dict[str, Any]) -> dict[str, Any]:
        existing = data["models"].get(record["model_id"], {})
        merged = {**existing, **record}
        merged.setdefault("created_at", now)
        merged["updated_at"] = now
        merged.setdefault("status", REGISTERED)
        if isinstance(merged.get("artifact_path"), Path):
            merged["artifact_path"] = _relative_artifact_path(merged["artifact_path"])
        data["models"][merged["model_id"]] = merged
        return merged

    return _mutate_registry(mutate)


def get_model(model_id: str) -> dict[str, Any] | None:
    bootstrap_legacy_models()
    return _read_registry()["models"].get(model_id)


def list_models(
    sport: str | None = None,
    market: str | None = None,
    status: str | None = None,
    algorithm: str | None = None,
) -> list[dict[str, Any]]:
    bootstrap_legacy_models()
    models = list(_read_registry()["models"].values())
    filtered: list[dict[str, Any]] = []
    for record in models:
        if sport and record.get("sport") != sport:
            continue
        if market and record.get("market") != market and market not in (record.get("markets") or []):
            continue
        if status and record.get("status") != status:
            continue
        if algorithm and record.get("algorithm") != algorithm:
            continue
        filtered.append(record)
    filtered.sort(key=lambda item: (str(item.get("sport")), str(item.get("market")), str(item.get("created_at"))), reverse=False)
    return filtered


def set_status(model_id: str, status: str, metadata: dict[str, Any] | None = None) -> dict[str, Any]:
    if status not in MODEL_STATUSES:
        raise ValueError(f"Unknown model status '{status}'.")

    def mutate(data: dict[str, Any]) -> dict[str, Any]:
        record = data["models"].get(model_id)
        if record is None:
            raise ValueError(f"Model '{model_id}' is not registered.")
        record["status"] = status
        record["updated_at"] = _now()
        if metadata:
            record.setdefault("metadata", {}).update(metadata)
        return record

    return _mutate_registry(mutate)


def next_version(sport: str, market: str, algorithm: str) -> str:
    models = _read_registry()["models"].values()
    count = sum(
        1
        for record in models
        if record.get("sport") == sport
        and record.get("market") == market
        and record.get("algorithm") == algorithm
    )
    return f"{count + 1}.0.0"


def champion_key(sport: str, market: str) -> str:
    return f"{sport}:{market}"


def get_champion(sport: str, market: str) -> dict[str, Any] | None:
    bootstrap_legacy_models()
    data = _read_registry()
    model_id = data.get("champions", {}).get(champion_key(sport, market))
    if model_id and model_id in data["models"]:
        return data["models"][model_id]
    for record in data["models"].values():
        if record.get("sport") == sport and record.get("market") == market and record.get("status") == PRODUCTION:
            return record
    return None


def get_production(sport: str, market: str) -> dict[str, Any] | None:
    champion = get_champion(sport, market)
    if champion is not None and champion.get("status") == PRODUCTION:
        return champion
    return None


def promotion_recommendation(
    candidate: dict[str, Any],
    champion: dict[str, Any] | None,
    *,
    minimum_samples: int = 30,
) -> dict[str, Any]:
    """Gate promotion on validation quality, calibration and sample size.

    Accuracy alone (or short-term ROI alone) can never pass this gate. The
    primary loss/error metrics and calibration must not regress materially and
    a composite score must improve.
    """
    task = candidate.get("task", "classification")
    metrics = candidate.get("validation_metrics") or {}
    samples = int(metrics.get("samples", 0) or 0)
    reasons: list[str] = []
    checks: dict[str, Any] = {"minimum_samples": minimum_samples, "samples": samples}

    if samples < minimum_samples:
        reasons.append(
            f"Insufficient out-of-sample evaluation sample ({samples} < {minimum_samples}); no promotion."
        )
        checks["sufficient_samples"] = False
        return {
            "recommended": False,
            "reasons": reasons,
            "checks": checks,
            "evaluated_at": _now(),
        }

    checks["sufficient_samples"] = True
    if champion is None:
        reasons.append("No active champion exists for this sport and market.")
        checks["has_champion"] = False
        return {
            "recommended": True,
            "reasons": reasons + ["Candidate is the first validated model for this sport and market."],
            "checks": checks,
            "evaluated_at": _now(),
        }

    checks["has_champion"] = True
    champion_metrics = champion.get("validation_metrics") or {}
    candidate_calibration = candidate.get("calibration_metrics") or {}
    checks["calibration_method"] = candidate_calibration.get("method")

    if task == "regression":
        c_mae = _metric(metrics, "mae", "goals_mae")
        a_mae = _metric(champion_metrics, "mae", "goals_mae")
        c_rmse = _metric(metrics, "rmse")
        a_rmse = _metric(champion_metrics, "rmse")
        if c_mae is None or a_mae is None or c_rmse is None or a_rmse is None:
            reasons.append("Missing regression validation metrics on candidate or champion.")
            checks["metrics_complete"] = False
            return {"recommended": False, "reasons": reasons, "checks": checks, "evaluated_at": _now()}
        checks["metrics_complete"] = True
        candidate_score = c_mae + c_rmse
        champion_score = a_mae + a_rmse
        checks["candidate_score"] = round(candidate_score, 6)
        checks["champion_score"] = round(champion_score, 6)
        tolerance = 0.002 * max(1.0, abs(champion_score))
        no_material_regression = c_mae <= a_mae + tolerance and c_rmse <= a_rmse + tolerance
        improved = candidate_score < champion_score - 1e-6
        checks["no_material_regression"] = no_material_regression
        checks["improved_composite"] = improved
        if no_material_regression and improved:
            return {
                "recommended": True,
                "reasons": [
                    f"Candidate improved MAE+RMSE ({candidate_score:.4f} vs {champion_score:.4f}) with no material regression."
                ],
                "checks": checks,
                "evaluated_at": _now(),
            }
        reasons.append(
            f"Candidate did not beat champion on MAE+RMSE without regression ({candidate_score:.4f} vs {champion_score:.4f})."
        )
        return {"recommended": False, "reasons": reasons, "checks": checks, "evaluated_at": _now()}

    c_log = _metric(metrics, "log_loss", "outcome_log_loss", "served_outcome_log_loss")
    a_log = _metric(champion_metrics, "log_loss", "outcome_log_loss", "served_outcome_log_loss")
    c_brier = _metric(metrics, "brier_score")
    a_brier = _metric(champion_metrics, "brier_score")
    c_ece = _metric(metrics, "calibration_error", "ece_after")
    a_ece = _metric(champion_metrics, "calibration_error", "ece_after")
    if c_log is None or a_log is None or c_brier is None:
        reasons.append("Missing classification probability validation metrics on candidate or champion.")
        checks["metrics_complete"] = False
        return {"recommended": False, "reasons": reasons, "checks": checks, "evaluated_at": _now()}
    checks["metrics_complete"] = True
    tolerance = 0.002 * max(1.0, abs(a_log), abs(c_brier or 0.0))
    no_material_regression = c_log <= a_log + tolerance
    comparable_brier = a_brier is not None
    if comparable_brier:
        candidate_score = c_log + c_brier
        champion_score = a_log + a_brier  # type: ignore[operator]
        no_material_regression = no_material_regression and c_brier <= a_brier + tolerance  # type: ignore[operator]
    else:
        # An incumbent may predate Brier tracking (e.g. legacy generic
        # artifacts). Compare on probability log loss plus the candidate's own
        # calibration, never on accuracy alone.
        candidate_score = c_log
        champion_score = a_log
    checks["candidate_score"] = round(candidate_score, 6)
    checks["champion_score"] = round(champion_score, 6)
    if c_ece is not None and a_ece is not None:
        no_material_regression = no_material_regression and c_ece <= max(a_ece + 0.03, 0.05)
    improved = candidate_score < champion_score - 1e-6
    checks["no_material_regression"] = no_material_regression
    checks["improved_composite"] = improved
    checks["candidate_log_loss"] = c_log
    checks["champion_log_loss"] = a_log
    checks["candidate_brier_score"] = c_brier
    checks["champion_brier_score"] = a_brier
    checks["comparable_brier"] = comparable_brier

    if not no_material_regression:
        reasons.append(
            "Candidate materially regresses probability loss, Brier score or calibration versus the champion."
        )
        return {"recommended": False, "reasons": reasons, "checks": checks, "evaluated_at": _now()}

    if not improved:
        reasons.append(
            f"Candidate did not improve composite probability score ({candidate_score:.4f} vs {champion_score:.4f})."
        )
        return {"recommended": False, "reasons": reasons, "checks": checks, "evaluated_at": _now()}

    if c_ece is not None and c_ece > max(0.12, (a_ece or 0.0) + 0.05):
        reasons.append(f"Candidate calibration error is too high ({c_ece:.4f} vs champion {a_ece}).")
        return {"recommended": False, "reasons": reasons, "checks": checks, "evaluated_at": _now()}

    metric_label = "log loss + Brier" if comparable_brier else "log loss"
    return {
        "recommended": True,
        "reasons": [
            f"Candidate improved {metric_label} ({candidate_score:.4f} vs {champion_score:.4f}) "
            f"with acceptable calibration on {samples} out-of-sample predictions."
        ],
        "checks": checks,
        "evaluated_at": _now(),
    }


def _metric(metrics: dict[str, Any], *keys: str) -> float | None:
    for key in keys:
        value = metrics.get(key)
        if value is None:
            continue
        try:
            return float(value)
        except (TypeError, ValueError):
            continue
    return None


def promote_model(
    model_id: str,
    *,
    approved_by: str,
    reason: str | None = None,
) -> dict[str, Any]:
    if not approved_by or not approved_by.strip():
        raise ValueError("An authorized administrator must approve model promotion.")
    bootstrap_legacy_models()

    def mutate(data: dict[str, Any]) -> dict[str, Any]:
        record = data["models"].get(model_id)
        if record is None:
            raise ValueError(f"Model '{model_id}' is not registered.")
        if record.get("status") == PRODUCTION:
            return record
        recommendation = record.get("promotion_recommendation") or {}
        if not recommendation.get("recommended"):
            reasons = "; ".join(recommendation.get("reasons") or ["Promotion gate has not been satisfied."])
            raise ValueError(f"Model '{model_id}' cannot be promoted: {reasons}")
        artifact = resolve_artifact_path(record)
        if record.get("model_type") != "ensemble" and (artifact is None or not artifact.exists()):
            raise ValueError(f"Model artifact for '{model_id}' is missing.")
        if record.get("model_type") == "ensemble":
            for member in record.get("member_ids") or []:
                member_record = data["models"].get(member)
                if member_record is None:
                    raise ValueError(f"Ensemble member '{member}' is not registered.")
                member_artifact = resolve_artifact_path(member_record)
                if member_artifact is None or not member_artifact.exists():
                    raise ValueError(f"Ensemble member artifact for '{member}' is missing.")

        sport = str(record.get("sport"))
        market = str(record.get("market"))
        key = champion_key(sport, market)
        previous_id = data.get("champions", {}).get(key)
        if previous_id and previous_id in data["models"] and previous_id != model_id:
            previous = data["models"][previous_id]
            if previous.get("status") == PRODUCTION:
                previous["status"] = CHAMPION
                previous["is_champion"] = False
                previous["updated_at"] = _now()

        record["status"] = PRODUCTION
        record["is_champion"] = True
        record["promoted_at"] = _now()
        record["approved_by"] = approved_by.strip()
        record["promotion_reason"] = reason or "; ".join(recommendation.get("reasons") or [])
        record["previous_model_id"] = previous_id if previous_id != model_id else record.get("previous_model_id")
        record["updated_at"] = _now()

        data.setdefault("champions", {})[key] = model_id
        data["deployment_sequence"] = int(data.get("deployment_sequence", 0)) + 1
        data.setdefault("deployments", []).append(
            {
                "id": data["deployment_sequence"],
                "action": "promote",
                "sport": sport,
                "market": market,
                "model_id": model_id,
                "previous_model_id": previous_id if previous_id != model_id else None,
                "actor": approved_by.strip(),
                "reason": reason or record["promotion_reason"],
                "validation_metrics": record.get("validation_metrics") or {},
                "decided_at": _now(),
            }
        )
        return record

    return _mutate_registry(mutate)


def reject_model(model_id: str, *, rejected_by: str, reason: str | None = None) -> dict[str, Any]:
    if not rejected_by or not rejected_by.strip():
        raise ValueError("An authorized administrator must reject a challenger.")

    def mutate(data: dict[str, Any]) -> dict[str, Any]:
        record = data["models"].get(model_id)
        if record is None:
            raise ValueError(f"Model '{model_id}' is not registered.")
        if record.get("status") == PRODUCTION:
            raise ValueError("The active production model cannot be rejected; roll it back instead.")
        record["status"] = DEPRECATED
        record["rejected_by"] = rejected_by.strip()
        record["rejection_reason"] = reason
        record["updated_at"] = _now()
        data["deployment_sequence"] = int(data.get("deployment_sequence", 0)) + 1
        data.setdefault("deployments", []).append(
            {
                "id": data["deployment_sequence"],
                "action": "reject",
                "sport": record.get("sport"),
                "market": record.get("market"),
                "model_id": model_id,
                "previous_model_id": None,
                "actor": rejected_by.strip(),
                "reason": reason,
                "decided_at": _now(),
            }
        )
        return record

    return _mutate_registry(mutate)


def rollback_model(
    sport: str,
    market: str,
    *,
    rolled_back_by: str,
    reason: str | None = None,
    target_model_id: str | None = None,
) -> dict[str, Any]:
    if not rolled_back_by or not rolled_back_by.strip():
        raise ValueError("An authorized administrator must approve a rollback.")
    bootstrap_legacy_models()

    def mutate(data: dict[str, Any]) -> dict[str, Any]:
        key = champion_key(sport, market)
        current_id = data.get("champions", {}).get(key)
        current = data["models"].get(current_id) if current_id else None
        target_id = target_model_id

        if target_id is None and current_id:
            for deployment in reversed(data.get("deployments", [])):
                if (
                    deployment.get("action") == "promote"
                    and deployment.get("sport") == sport
                    and deployment.get("market") == market
                    and deployment.get("model_id") == current_id
                    and deployment.get("previous_model_id")
                ):
                    target_id = deployment["previous_model_id"]
                    break
            if target_id is None:
                candidates = [
                    record
                    for record in data["models"].values()
                    if record.get("sport") == sport
                    and record.get("market") == market
                    and record.get("model_id") != current_id
                    and record.get("status") in {CHAMPION, TRAINED, CHALLENGER}
                ]
                candidates.sort(key=lambda item: str(item.get("updated_at", "")), reverse=True)
                if candidates:
                    target_id = candidates[0]["model_id"]

        if not target_id:
            raise ValueError("No previous production model is available for rollback.")
        target = data["models"].get(target_id)
        if target is None:
            raise ValueError(f"Rollback target '{target_id}' is not registered.")
        artifact = resolve_artifact_path(target)
        if target.get("model_type") != "ensemble" and (artifact is None or not artifact.exists()):
            raise ValueError(f"Rollback target artifact for '{target_id}' is missing.")

        if current is not None and current_id != target_id:
            current["status"] = CHAMPION
            current["is_champion"] = False
            current["updated_at"] = _now()

        target["status"] = PRODUCTION
        target["is_champion"] = True
        target["restored_at"] = _now()
        target["updated_at"] = _now()
        data.setdefault("champions", {})[key] = target_id
        data["deployment_sequence"] = int(data.get("deployment_sequence", 0)) + 1
        data.setdefault("deployments", []).append(
            {
                "id": data["deployment_sequence"],
                "action": "rollback",
                "sport": sport,
                "market": market,
                "model_id": target_id,
                "previous_model_id": current_id,
                "actor": rolled_back_by.strip(),
                "reason": reason,
                "decided_at": _now(),
            }
        )
        return target

    return _mutate_registry(mutate)


def record_comparison(comparison: dict[str, Any]) -> dict[str, Any]:
    entry = {"id": "cmp_" + uuid.uuid4().hex[:12], "created_at": _now(), **comparison}

    def mutate(data: dict[str, Any]) -> dict[str, Any]:
        comparisons = data.setdefault("comparisons", [])
        comparisons.append(entry)
        if len(comparisons) > 100:
            del comparisons[:-100]
        return entry

    return _mutate_registry(mutate)


def list_comparisons(limit: int = 20) -> list[dict[str, Any]]:
    comparisons = _read_registry().get("comparisons", [])
    return list(reversed(comparisons[-max(1, limit) :]))


def record_feedback(model_id: str, rows: list[dict[str, Any]]) -> dict[str, Any]:
    """Store live settled-prediction observations for degradation monitoring."""
    if not rows:
        return {"model_id": model_id, "stored": 0}

    def mutate(data: dict[str, Any]) -> dict[str, Any]:
        bucket = data.setdefault("feedback", {}).setdefault(model_id, [])
        for row in rows:
            if not isinstance(row, dict):
                continue
            clean = {
                key: row.get(key)
                for key in (
                    "accuracy",
                    "log_loss",
                    "brier_score",
                    "calibration_error",
                    "mae",
                    "rmse",
                    "samples",
                    "settled_at",
                    "source",
                )
                if row.get(key) is not None
            }
            if clean:
                bucket.append(clean)
        if len(bucket) > 5000:
            del bucket[:-5000]
        return {"model_id": model_id, "stored": len(rows), "total": len(bucket)}

    return _mutate_registry(mutate)


def record_deployment_note(note: dict[str, Any]) -> None:
    def mutate(data: dict[str, Any]) -> None:
        data["deployment_sequence"] = int(data.get("deployment_sequence", 0)) + 1
        data.setdefault("deployments", []).append(
            {"id": data["deployment_sequence"], "decided_at": _now(), **note}
        )
        if len(data["deployments"]) > 1000:
            del data["deployments"][:-1000]

    _mutate_registry(mutate)


def list_deployments(limit: int = 100) -> list[dict[str, Any]]:
    deployments = _read_registry().get("deployments", [])
    return list(reversed(deployments[-max(1, limit) :]))


def overview() -> dict[str, Any]:
    bootstrap_legacy_models()
    data = _read_registry()
    models = list(data["models"].values())
    counts = {status: 0 for status in MODEL_STATUSES}
    production_by_sport: dict[str, list[dict[str, Any]]] = {}
    for record in models:
        status = str(record.get("status", REGISTERED))
        counts[status] = counts.get(status, 0) + 1
        if status == PRODUCTION:
            production_by_sport.setdefault(str(record.get("sport")), []).append(
                {
                    "model_id": record.get("model_id"),
                    "algorithm": record.get("algorithm"),
                    "market": record.get("market"),
                    "version": record.get("version"),
                    "is_ensemble": record.get("model_type") == "ensemble",
                }
            )
    return {
        "total_models": len(models),
        "models_training": counts.get(TRAINING, 0),
        "production_models": counts.get(PRODUCTION, 0),
        "champion_models": sum(1 for record in models if record.get("is_champion")),
        "challenger_models": counts.get(CHALLENGER, 0),
        "failed_models": counts.get(FAILED, 0),
        "deprecated_models": counts.get(DEPRECATED, 0),
        "status_counts": counts,
        "production_by_sport": production_by_sport,
        "deployments": len(data.get("deployments", [])),
        "comparisons": len(data.get("comparisons", [])),
        "updated_at": data.get("updated_at"),
    }


# ---------------------------------------------------------------------------
# Incumbent legacy XGBoost migration
# ---------------------------------------------------------------------------


def _legacy_artifact_exists(sport: str) -> Path | None:
    settings = _settings()
    path = settings.model_path_for(sport)
    if path.exists():
        return path
    return None


def bootstrap_legacy_models(force: bool = False) -> None:
    """Register existing XGBoost artifacts as incumbents without modifying them.

    Existing football and multi-sport artifacts stay at their original paths
    and keep serving until an approved challenger replaces them.
    """
    settings = _settings()
    cache_key = str(Path(settings.model_dir).resolve())
    signature_parts: list[str] = []
    sport_paths: dict[str, Path] = {}
    from app.sports import SPORTS

    for sport in SPORTS:
        path = _legacy_artifact_exists(sport)
        if path is not None:
            stat = path.stat()
            signature_parts.append(f"{sport}:{path}:{stat.st_mtime_ns}:{stat.st_size}")
            sport_paths[sport] = path
    signature = "|".join(signature_parts)
    if not force and _BOOTSTRAP_CACHE.get(cache_key) == signature:
        return

    loaded: dict[str, dict[str, Any]] = {}
    for sport, path in sport_paths.items():
        try:
            import joblib

            bundle = joblib.load(path)
            if isinstance(bundle, dict):
                loaded[sport] = bundle
        except Exception:
            logger.exception("Unable to inspect legacy artifact %s during registry bootstrap", path)

    def mutate(data: dict[str, Any]) -> None:
        now = _now()
        for sport, bundle in loaded.items():
            version = str(bundle.get("version", f"legacy-{sport}"))
            model_id = f"legacy:{sport}:{version}"
            path = sport_paths[sport]
            feature_names = bundle.get("feature_names") if isinstance(bundle.get("feature_names"), list) else []
            metrics = bundle.get("metrics") if isinstance(bundle.get("metrics"), dict) else {}
            existing = data["models"].get(model_id, {})
            key = champion_key(sport, "match_result")
            current_id = data.get("champions", {}).get(key)
            is_production = current_id is None or current_id == model_id
            if current_id is None:
                data.setdefault("champions", {})[key] = model_id
            record = {
                **existing,
                "model_id": model_id,
                "algorithm": "xgboost",
                "model_type": "legacy_bundle",
                "version": version,
                "sport": sport,
                "market": "match_result",
                "markets": ["match_result"],
                "task": "classification",
                "target_type": "classification",
                "outcome_codes": _legacy_outcome_codes(sport, bundle),
                "class_count": len(_legacy_outcome_codes(sport, bundle)),
                "dataset_version": f"legacy:{version}",
                "training_date": bundle.get("trained_at"),
                "training_duration_ms": existing.get("training_duration_ms"),
                "features_used": feature_names,
                "hyperparameters": existing.get("hyperparameters")
                or {
                    "n_estimators": 180 if sport == "football" else 80,
                    "max_depth": 2,
                    "learning_rate": 0.03 if sport == "football" else 0.05,
                    "source": "legacy artifact metadata",
                },
                "validation_metrics": metrics,
                "calibration_metrics": existing.get("calibration_metrics")
                or {
                    "method": "legacy_blend",
                    "ece_after": metrics.get("calibration_error"),
                    "brier_after": metrics.get("brier_score"),
                    "log_loss_after": metrics.get("outcome_log_loss"),
                },
                "artifact_path": _relative_artifact_path(path),
                "status": PRODUCTION if is_production and existing.get("status") != DEPRECATED else existing.get("status", CHAMPION),
                "is_champion": bool(is_production and existing.get("status") != DEPRECATED),
                "is_incumbent": True,
                "created_at": existing.get("created_at", now),
                "updated_at": now,
                "metadata": {
                    **existing.get("metadata", {}),
                    "legacy_schema_version": bundle.get("schema_version"),
                    "samples": bundle.get("samples"),
                    "blend_weights": {
                        "outcome_weight": bundle.get("outcome_weight"),
                        "goals_weight": bundle.get("goals_weight"),
                    },
                    "preserved_existing_artifact": True,
                },
            }
            data["models"][model_id] = record

    _mutate_registry(mutate)
    _BOOTSTRAP_CACHE[cache_key] = signature


def _legacy_outcome_codes(sport: str, bundle: dict[str, Any]) -> list[str]:
    from app.sports import SPORTS

    draw_allowed = SPORTS.get(sport).draw_allowed if sport in SPORTS else False
    if sport != "football":
        draw_allowed = bool(bundle.get("draw_allowed", draw_allowed))
    return ["home", "draw", "away"] if draw_allowed else ["home", "away"]


def register_legacy_training(sport: str, bundle: dict[str, Any], promoted: bool) -> dict[str, Any]:
    """Mirror a legacy `/train` result into the registry with version retention."""
    settings = _settings()
    version = str(bundle.get("version", f"legacy-{sport}"))
    path = settings.model_path_for(sport)
    backup = path.with_suffix(".backup")
    now = _now()
    metrics = bundle.get("metrics") if isinstance(bundle.get("metrics"), dict) else {}

    def mutate(data: dict[str, Any]) -> dict[str, Any]:
        key = champion_key(sport, "match_result")
        previous_id = data.get("champions", {}).get(key)
        existing_records = [
            record
            for record in data["models"].values()
            if record.get("sport") == sport
            and record.get("market") == "match_result"
            and record.get("model_type") == "legacy_bundle"
        ]
        existing_records.sort(key=lambda item: str(item.get("created_at", "")))
        previous = data["models"].get(previous_id) if previous_id else (existing_records[-1] if existing_records else None)

        if promoted and previous is not None and previous.get("artifact_path") and backup.exists():
            previous["artifact_path"] = _relative_artifact_path(backup)
            previous["updated_at"] = now

        if promoted:
            model_id = f"legacy:{sport}:{version}:{uuid.uuid4().hex[:6]}"
            data["deployment_sequence"] = int(data.get("deployment_sequence", 0)) + 1
            data.setdefault("deployments", []).append(
                {
                    "id": data["deployment_sequence"],
                    "action": "promote",
                    "sport": sport,
                    "market": "match_result",
                    "model_id": model_id,
                    "previous_model_id": previous.get("model_id") if previous else None,
                    "actor": "system:legacy-train",
                    "reason": bundle.get("promotion_reason") or "Legacy `/train` promotion gate passed.",
                    "validation_metrics": metrics,
                    "decided_at": now,
                }
            )
            if previous is not None and previous.get("status") == PRODUCTION:
                previous["status"] = CHAMPION
                previous["is_champion"] = False
            data.setdefault("champions", {})[key] = model_id
        artifact_to_store = path
        if not promoted:
            model_id = f"legacy:{sport}:{version}:candidate:{uuid.uuid4().hex[:6]}"
            try:
                import joblib

                candidate_path = Path(settings.model_dir) / "models" / sport / "match_result" / f"{model_id}.joblib"
                candidate_path.parent.mkdir(parents=True, exist_ok=True)
                temporary_candidate = candidate_path.with_suffix(".tmp")
                joblib.dump(bundle, temporary_candidate)
                temporary_candidate.replace(candidate_path)
                artifact_to_store = candidate_path
            except Exception:
                logger.exception("Unable to persist rejected legacy candidate artifact %s", model_id)

        outcome_codes = _legacy_outcome_codes(sport, bundle)
        record = {
            "model_id": model_id,
            "algorithm": "xgboost",
            "model_type": "legacy_bundle",
            "version": version,
            "sport": sport,
            "market": "match_result",
            "markets": ["match_result"],
            "task": "classification",
            "target_type": "classification",
            "outcome_codes": outcome_codes,
            "class_count": len(outcome_codes),
            "dataset_version": f"legacy:{version}:{uuid.uuid4().hex[:6]}",
            "training_date": bundle.get("trained_at"),
            "training_duration_ms": bundle.get("training_duration_ms"),
            "features_used": bundle.get("feature_names") if isinstance(bundle.get("feature_names"), list) else [],
            "hyperparameters": {"source": "legacy model_store", "algorithm": "xgboost"},
            "validation_metrics": metrics,
            "calibration_metrics": {
                "method": "legacy_blend",
                "ece_after": metrics.get("calibration_error"),
                "brier_after": metrics.get("brier_score"),
                "log_loss_after": metrics.get("outcome_log_loss"),
            },
            "artifact_path": _relative_artifact_path(artifact_to_store),
            "status": PRODUCTION if promoted else CHALLENGER,
            "is_champion": bool(promoted),
            "is_incumbent": bool(promoted),
            "promotion_recommendation": {
                "recommended": bool(promoted),
                "reasons": [str(bundle.get("promotion_reason") or "Legacy promotion decision.")],
                "evaluated_at": now,
            },
            "created_at": now,
            "updated_at": now,
            "metadata": {
                "samples": bundle.get("samples"),
                "blend_weights": {
                    "outcome_weight": bundle.get("outcome_weight"),
                    "goals_weight": bundle.get("goals_weight"),
                },
                "legacy_schema_version": bundle.get("schema_version"),
            },
        }
        data["models"][model_id] = record
        return record

    result = _mutate_registry(mutate)
    _BOOTSTRAP_CACHE.pop(str(Path(settings.model_dir).resolve()), None)
    return result
