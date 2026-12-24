from __future__ import annotations

import logging
from dataclasses import dataclass, field
from typing import Any

import numpy as np

logger = logging.getLogger("betly.ai.calibration")


def normalise_probabilities(probs: np.ndarray, class_count: int | None = None) -> np.ndarray:
    array = np.asarray(probs, dtype=float)
    if array.ndim == 1:
        array = array.reshape(1, -1)
    if class_count is not None and array.shape[1] != class_count:
        padded = np.full((len(array), class_count), 1e-6, dtype=float)
        width = min(class_count, array.shape[1])
        padded[:, :width] = array[:, :width]
        array = padded
    array = np.clip(np.nan_to_num(array, nan=0.0, posinf=1e6, neginf=0.0), 1e-9, 1.0)
    totals = array.sum(axis=1, keepdims=True)
    return array / np.where(totals > 0, totals, 1.0)


def _logit(probabilities: np.ndarray) -> np.ndarray:
    clipped = np.clip(probabilities, 1e-5, 1.0 - 1e-5)
    return np.log(clipped / (1.0 - clipped))


def expected_calibration_error(y_true: np.ndarray, probs: np.ndarray, bins: int = 10) -> float:
    y_true = np.asarray(y_true, dtype=int)
    probabilities = normalise_probabilities(probs)
    confidence = probabilities.max(axis=1)
    predicted = probabilities.argmax(axis=1)
    correct = (predicted == y_true).astype(float)
    error = 0.0
    total = len(y_true)
    if total == 0:
        return 0.0

    for index in range(bins):
        lower = index / bins
        upper = (index + 1) / bins
        if index == bins - 1:
            mask = (confidence >= lower) & (confidence <= upper)
        else:
            mask = (confidence >= lower) & (confidence < upper)
        count = int(mask.sum())
        if count == 0:
            continue
        error += (count / total) * abs(float(correct[mask].mean()) - float(confidence[mask].mean()))
    return float(error)


def multiclass_brier(y_true: np.ndarray, probs: np.ndarray) -> float:
    y_true = np.asarray(y_true, dtype=int)
    probabilities = normalise_probabilities(probs)
    class_count = probabilities.shape[1]
    observed = np.eye(class_count, dtype=float)[np.clip(y_true, 0, class_count - 1)]
    return float(np.mean(np.sum((probabilities - observed) ** 2, axis=1)))


def _safe_float(value: Any, default: float = 0.0) -> float:
    try:
        numeric = float(value)
    except (TypeError, ValueError):
        return default
    if not np.isfinite(numeric):
        return default
    return numeric


def classification_metrics(y_true: np.ndarray, probs: np.ndarray) -> dict[str, float | int | None]:
    from sklearn.metrics import (
        accuracy_score,
        f1_score,
        log_loss,
        precision_score,
        recall_score,
        roc_auc_score,
    )

    y_true = np.asarray(y_true, dtype=int)
    probabilities = normalise_probabilities(probs)
    class_count = probabilities.shape[1]
    labels = list(range(class_count))
    metrics: dict[str, float | int | None] = {
        "samples": int(len(y_true)),
    }
    if len(y_true) == 0:
        return {
            **metrics,
            "accuracy": 0.0,
            "log_loss": None,
            "brier_score": None,
            "precision": 0.0,
            "recall": 0.0,
            "f1": 0.0,
            "roc_auc": None,
            "calibration_error": 0.0,
        }

    predicted = probabilities.argmax(axis=1)
    metrics["accuracy"] = round(_safe_float(accuracy_score(y_true, predicted)), 4)
    metrics["log_loss"] = round(_safe_float(log_loss(y_true, probabilities, labels=labels)), 4)
    metrics["brier_score"] = round(multiclass_brier(y_true, probabilities), 4)
    metrics["precision"] = round(
        _safe_float(precision_score(y_true, predicted, labels=labels, average="macro", zero_division=0)), 4
    )
    metrics["recall"] = round(
        _safe_float(recall_score(y_true, predicted, labels=labels, average="macro", zero_division=0)), 4
    )
    metrics["f1"] = round(
        _safe_float(f1_score(y_true, predicted, labels=labels, average="macro", zero_division=0)), 4
    )
    metrics["calibration_error"] = round(expected_calibration_error(y_true, probabilities), 4)

    roc_auc: float | None = None
    present = set(int(value) for value in np.unique(y_true))
    try:
        if class_count == 2:
            if len(present) == 2:
                roc_auc = float(roc_auc_score(y_true, probabilities[:, 1]))
        elif len(present) == class_count:
            roc_auc = float(roc_auc_score(y_true, probabilities, multi_class="ovr", labels=labels))
    except (ValueError, TypeError):
        roc_auc = None
    metrics["roc_auc"] = round(roc_auc, 4) if roc_auc is not None else None
    return metrics


def regression_metrics(y_true: np.ndarray, predictions: np.ndarray) -> dict[str, float | int | None]:
    from sklearn.metrics import mean_absolute_error, mean_squared_error, r2_score

    y_true = np.asarray(y_true, dtype=float)
    predictions = np.asarray(predictions, dtype=float)
    if len(y_true) == 0:
        return {"samples": 0, "mae": None, "rmse": None, "r2": None}

    rmse = float(np.sqrt(mean_squared_error(y_true, predictions)))
    r2 = float(r2_score(y_true, predictions)) if len(y_true) >= 2 and np.var(y_true) > 0 else 0.0
    return {
        "samples": int(len(y_true)),
        "mae": round(_safe_float(mean_absolute_error(y_true, predictions)), 4),
        "rmse": round(_safe_float(rmse), 4),
        "r2": round(_safe_float(r2), 4),
    }


def _odds_for_outcome(match: Any, outcome_code: str) -> float | None:
    market = getattr(getattr(match, "features", None), "market", None)
    if market is None:
        return None
    attr = f"{outcome_code}_odds"
    value = getattr(market, attr, None)
    if value is None:
        return None
    try:
        numeric = float(value)
    except (TypeError, ValueError):
        return None
    return numeric if numeric > 1.0 else None


def _closing_odds_for_outcome(match: Any, outcome_code: str) -> float | None:
    market = getattr(getattr(match, "features", None), "market", None)
    if market is None:
        return None
    attr = f"closing_{outcome_code}_odds"
    value = getattr(market, attr, None)
    if value is None:
        return None
    try:
        numeric = float(value)
    except (TypeError, ValueError):
        return None
    return numeric if numeric > 1.0 else None


def betting_metrics(
    matches: list[Any],
    y_true: np.ndarray,
    probs: np.ndarray,
    outcome_codes: list[str],
) -> dict[str, Any]:
    """Evaluate a flat-stake strategy only where reliable odds exist.

    Returns an explicit unavailable marker rather than inventing odds when the
    historical snapshot does not carry prices for the settled outcome.
    """
    y_true = np.asarray(y_true, dtype=int)
    probabilities = normalise_probabilities(probs)
    if len(matches) == 0 or len(outcome_codes) == 0:
        return {"available": False, "reason": "No evaluated rows for betting metrics.", "evaluated_predictions": 0}

    evaluated = 0
    profit_total = 0.0
    equity = 0.0
    peak = 0.0
    max_drawdown = 0.0
    clv_values: list[float] = []

    for index, match in enumerate(matches):
        if index >= len(y_true):
            break
        pick_index = int(np.argmax(probabilities[index]))
        if pick_index >= len(outcome_codes):
            continue
        outcome_code = outcome_codes[pick_index]
        odds = _odds_for_outcome(match, outcome_code)
        if odds is None:
            continue
        won = pick_index == int(y_true[index])
        profit = (odds - 1.0) if won else -1.0
        evaluated += 1
        profit_total += profit
        equity += profit
        peak = max(peak, equity)
        max_drawdown = max(max_drawdown, peak - equity)

        closing = _closing_odds_for_outcome(match, outcome_code)
        if closing is not None:
            clv_values.append((1.0 / odds) - (1.0 / closing))

    if evaluated == 0:
        return {
            "available": False,
            "reason": "Reliable historical odds snapshots were not available.",
            "evaluated_predictions": 0,
        }

    roi = (profit_total / evaluated) * 100.0
    return {
        "available": True,
        "evaluated_predictions": evaluated,
        "roi": round(roi, 4),
        "yield": round(roi, 4),
        "max_drawdown": round(max_drawdown, 4),
        "clv": round(float(np.mean(clv_values)), 4) if clv_values else None,
        "profit_units": round(profit_total, 4),
    }


@dataclass
class Calibrator:
    """Probability calibrator fitted on out-of-sample validation predictions."""

    method: str = "identity"
    class_count: int = 0
    models: list[Any] = field(default_factory=list)
    temperature: float = 1.0
    fitted: bool = False
    metadata: dict[str, Any] = field(default_factory=dict)

    def transform(self, probs: np.ndarray) -> np.ndarray:
        probabilities = normalise_probabilities(probs, self.class_count or None)
        if not self.fitted or self.method == "identity" or self.method == "none":
            return probabilities
        try:
            if self.method == "temperature":
                logits = np.log(np.clip(probabilities, 1e-9, 1.0)) / max(self.temperature, 1e-3)
                logits = logits - logits.max(axis=1, keepdims=True)
                exponent = np.exp(logits)
                return exponent / exponent.sum(axis=1, keepdims=True)
            if self.method in {"platt", "sigmoid", "isotonic"}:
                calibrated = np.zeros_like(probabilities, dtype=float)
                for index in range(probabilities.shape[1]):
                    model = self.models[index] if index < len(self.models) else None
                    if model is None:
                        calibrated[:, index] = probabilities[:, index]
                        continue
                    if self.method == "isotonic":
                        calibrated[:, index] = np.asarray(model.predict(probabilities[:, index]), dtype=float)
                    else:
                        logits = _logit(probabilities[:, index]).reshape(-1, 1)
                        calibrated[:, index] = np.asarray(model.predict_proba(logits)[:, 1], dtype=float)
                return normalise_probabilities(calibrated, self.class_count or probabilities.shape[1])
        except Exception:
            logger.exception("Probability calibration transform failed; using raw probabilities")
        return probabilities


def fit_calibrator(
    y_true: np.ndarray,
    probs: np.ndarray,
    method: str = "auto",
) -> Calibrator:
    from sklearn.isotonic import IsotonicRegression
    from sklearn.linear_model import LogisticRegression

    y_true = np.asarray(y_true, dtype=int)
    probabilities = normalise_probabilities(probs)
    class_count = probabilities.shape[1]
    requested = (method or "auto").strip().lower()
    if requested in {"none", "identity", ""}:
        return Calibrator(method="identity", class_count=class_count)
    if requested == "auto":
        requested = "isotonic" if len(y_true) >= 200 else "platt"
    if len(y_true) < 10:
        return Calibrator(method="identity", class_count=class_count, metadata={"reason": "Too few validation rows for calibration."})

    if requested in {"platt", "sigmoid"}:
        models: list[Any] = []
        for index in range(class_count):
            target = (y_true == index).astype(int)
            if len(np.unique(target)) < 2:
                models.append(None)
                continue
            classifier = LogisticRegression(C=1.0, solver="lbfgs", max_iter=500)
            classifier.fit(_logit(probabilities[:, index]).reshape(-1, 1), target)
            models.append(classifier)
        return Calibrator(method="platt", class_count=class_count, models=models, fitted=True)

    if requested == "isotonic":
        models = []
        for index in range(class_count):
            target = (y_true == index).astype(float)
            if len(np.unique(target)) < 2:
                models.append(None)
                continue
            isotonic = IsotonicRegression(out_of_bounds="clip", y_min=0.0, y_max=1.0)
            isotonic.fit(probabilities[:, index], target)
            models.append(isotonic)
        return Calibrator(method="isotonic", class_count=class_count, models=models, fitted=True)

    if requested == "temperature":
        from scipy.optimize import minimize_scalar

        def loss(temperature: float) -> float:
            logits = np.log(np.clip(probabilities, 1e-9, 1.0)) / max(temperature, 1e-3)
            logits -= logits.max(axis=1, keepdims=True)
            exponent = np.exp(logits)
            scaled = exponent / exponent.sum(axis=1, keepdims=True)
            return float(-np.mean(np.log(np.clip(scaled[np.arange(len(y_true)), y_true], 1e-9, 1.0))))

        result = minimize_scalar(loss, bounds=(0.2, 5.0), method="bounded")
        temperature = float(result.x) if result.success else 1.0
        return Calibrator(method="temperature", class_count=class_count, temperature=temperature, fitted=True)

    raise ValueError(f"Unsupported calibration method '{method}'.")


def calibrate_and_evaluate(
    y_true: np.ndarray,
    probs: np.ndarray,
    method: str = "auto",
) -> tuple[Calibrator, np.ndarray, dict[str, Any]]:
    calibrator = fit_calibrator(y_true, probs, method)
    calibrated = calibrator.transform(probs)
    if len(np.asarray(probs).shape) == 2 and np.asarray(probs).shape[1] > 1:
        before = classification_metrics(y_true, probs)
        after = classification_metrics(y_true, calibrated)
        details = {
            "method": calibrator.method,
            "samples": int(len(y_true)),
            "before": before,
            "after": after,
            "ece_before": before["calibration_error"],
            "ece_after": after["calibration_error"],
            "brier_before": before["brier_score"],
            "brier_after": after["brier_score"],
            "log_loss_before": before["log_loss"],
            "log_loss_after": after["log_loss"],
        }
    else:
        details = {"method": calibrator.method, "samples": int(len(y_true)), "before": {}, "after": {}}
    return calibrator, calibrated, details
