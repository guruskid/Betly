from __future__ import annotations

import fcntl
import json
import math
import threading
from datetime import UTC, datetime
from pathlib import Path
from typing import Any

_LOCK = threading.RLock()
MAX_OBSERVATIONS = 1500


def _settings():
    from app.config import get_settings

    return get_settings()


def _monitoring_dir() -> Path:
    path = Path(_settings().model_dir) / "monitoring"
    path.mkdir(parents=True, exist_ok=True)
    return path


def record_observation(sport: str, model_id: str, feature_names: list[str], values: list[float]) -> None:
    """Keep a bounded rolling window of feature vectors for drift detection."""
    if not values:
        return
    clean = []
    for value in values:
        try:
            numeric = float(value)
        except (TypeError, ValueError):
            numeric = 0.0
        clean.append(round(numeric if math.isfinite(numeric) else 0.0, 5))

    entry = {
        "timestamp": datetime.now(UTC).isoformat(),
        "sport": sport,
        "model_id": model_id,
        "features": feature_names,
        "values": clean,
    }
    path = _monitoring_dir() / f"observations-{sport}.jsonl"
    with _LOCK:
        with open(path, "a+", encoding="utf-8") as handle:
            fcntl.flock(handle.fileno(), fcntl.LOCK_EX)
            try:
                handle.seek(0)
                lines = [line for line in handle.read().splitlines() if line.strip()]
                lines.append(json.dumps(entry, separators=(",", ":")))
                if len(lines) > MAX_OBSERVATIONS:
                    lines = lines[-MAX_OBSERVATIONS:]
                    handle.seek(0)
                    handle.truncate()
                    handle.write("\n".join(lines) + "\n")
                else:
                    handle.seek(0, 2)
                    handle.write(json.dumps(entry, separators=(",", ":")) + "\n")
            finally:
                fcntl.flock(handle.fileno(), fcntl.LOCK_UN)


def recent_observations(sport: str | None = None, limit: int = 400) -> list[dict[str, Any]]:
    directory = _monitoring_dir()
    files = [directory / f"observations-{sport}.jsonl"] if sport else sorted(directory.glob("observations-*.jsonl"))
    rows: list[dict[str, Any]] = []
    for path in files:
        if not path.exists():
            continue
        try:
            content = path.read_text(encoding="utf-8").splitlines()
        except Exception:
            continue
        for line in content[-max(1, limit) :]:
            try:
                parsed = json.loads(line)
                if isinstance(parsed, dict):
                    rows.append(parsed)
            except Exception:
                continue
    rows.sort(key=lambda item: str(item.get("timestamp", "")))
    return rows[-max(1, limit) :]


def _quantiles(values: list[float]) -> dict[str, float]:
    if not values:
        return {"mean": 0.0, "std": 0.0, "p10": 0.0, "p50": 0.0, "p90": 0.0, "min": 0.0, "max": 0.0}
    ordered = sorted(values)
    count = len(ordered)

    def quantile(fraction: float) -> float:
        position = fraction * (count - 1)
        lower = int(math.floor(position))
        upper = int(math.ceil(position))
        if lower == upper:
            return float(ordered[lower])
        weight = position - lower
        return float(ordered[lower] * (1 - weight) + ordered[upper] * weight)

    mean = sum(ordered) / count
    variance = sum((value - mean) ** 2 for value in ordered) / max(1, count - 1)
    return {
        "mean": round(mean, 5),
        "std": round(math.sqrt(variance), 5),
        "p10": round(quantile(0.10), 5),
        "p50": round(quantile(0.50), 5),
        "p90": round(quantile(0.90), 5),
        "min": round(float(ordered[0]), 5),
        "max": round(float(ordered[-1]), 5),
    }


def build_feature_baseline(feature_names: list[str], matrix: Any) -> dict[str, dict[str, float]]:
    import numpy as np

    array = np.asarray(matrix, dtype=float)
    baseline: dict[str, dict[str, float]] = {}
    for index, name in enumerate(feature_names):
        if index >= array.shape[1]:
            break
        baseline[name] = _quantiles([float(value) for value in array[:, index]])
    return baseline


def _psi(current: list[float], baseline: dict[str, float]) -> float:
    if not current:
        return 0.0
    p10 = float(baseline.get("p10", 0.0))
    p50 = float(baseline.get("p50", 0.0))
    p90 = float(baseline.get("p90", 0.0))
    expected = [0.10, 0.40, 0.40, 0.10]
    counts = [0, 0, 0, 0]
    for value in current:
        if value <= p10:
            counts[0] += 1
        elif value <= p50:
            counts[1] += 1
        elif value <= p90:
            counts[2] += 1
        else:
            counts[3] += 1
    total = len(current)
    psi = 0.0
    for count, expected_share in zip(counts, expected):
        actual_share = max(count / total, 1e-4)
        psi += (actual_share - expected_share) * math.log(actual_share / expected_share)
    return float(psi)


def feature_drift_report(
    baseline: dict[str, dict[str, float]] | None,
    observations: list[dict[str, Any]],
    feature_names: list[str],
) -> dict[str, Any]:
    """Compare rolling prediction inputs with the training feature baseline."""
    if not baseline:
        return {"available": False, "reason": "No training feature baseline.", "features": [], "max_psi": None, "max_z_shift": None}

    matched = []
    for observation in observations:
        names = observation.get("features") or []
        values = observation.get("values") or []
        if not isinstance(names, list) or not isinstance(values, list):
            continue
        if names == feature_names:
            matched.append([float(value) for value in values])

    if len(matched) < 5:
        return {
            "available": False,
            "reason": "Fewer than five recent observations for drift comparison.",
            "features": [],
            "max_psi": None,
            "max_z_shift": None,
            "sample_size": len(matched),
        }

    features: list[dict[str, Any]] = []
    max_psi = 0.0
    max_z = 0.0
    for index, name in enumerate(feature_names):
        base = baseline.get(name)
        if not base:
            continue
        current = [row[index] for row in matched if index < len(row)]
        if not current:
            continue
        recent = _quantiles(current)
        std = max(float(base.get("std", 0.0)), 1e-6)
        z_shift = abs(float(recent["mean"]) - float(base.get("mean", 0.0))) / std
        psi = _psi(current, base)
        max_psi = max(max_psi, psi)
        max_z = max(max_z, z_shift)
        if psi >= 0.25 or z_shift >= 2.5:
            features.append(
                {
                    "feature": name,
                    "psi": round(psi, 4),
                    "z_shift": round(z_shift, 4),
                    "baseline_mean": float(base.get("mean", 0.0)),
                    "recent_mean": recent["mean"],
                    "severity": "high" if psi >= 0.4 or z_shift >= 4.0 else "moderate",
                }
            )

    features.sort(key=lambda item: item["psi"], reverse=True)
    status = "stable"
    if max_psi >= 0.4 or max_z >= 4.0:
        status = "drift_detected"
    elif max_psi >= 0.25 or max_z >= 2.5:
        status = "watch"
    return {
        "available": True,
        "status": status,
        "sample_size": len(matched),
        "max_psi": round(max_psi, 4),
        "max_z_shift": round(max_z, 4),
        "features": features[:15],
    }


def observation_count(sport: str | None = None) -> int:
    return len(recent_observations(sport, limit=MAX_OBSERVATIONS))
