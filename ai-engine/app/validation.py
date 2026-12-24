from __future__ import annotations

import hashlib
import json
from dataclasses import dataclass
from datetime import UTC, datetime
from typing import Any, Iterable

from app.features import ordered_matches


class LeakageError(ValueError):
    """Raised when training/evaluation data could leak future information."""


@dataclass
class PreparedData:
    matches: list[Any]
    removed_duplicates: int
    removed_invalid: int
    duplicates_dropped: list[dict[str, Any]]


def _as_utc(value: datetime | None) -> datetime | None:
    if value is None:
        return None
    if value.tzinfo is None:
        return value.replace(tzinfo=UTC)
    return value.astimezone(UTC)


def match_kickoff(match: Any) -> datetime | None:
    raw = getattr(match, "kickoff_at", None)
    if raw is None:
        features = getattr(match, "features", None)
        fixture = getattr(features, "fixture", None)
        raw = getattr(fixture, "kickoff_at", None)
    return _as_utc(raw)


def _identity(match: Any) -> str:
    fixture_id = getattr(match, "fixture_id", None)
    if fixture_id is not None:
        return f"id:{fixture_id}"
    kickoff = match_kickoff(match)
    features = getattr(match, "features", None)
    fixture = getattr(features, "fixture", None)
    return "row:" + "|".join(
        [
            kickoff.isoformat() if kickoff else "",
            str(getattr(fixture, "home_team", "")),
            str(getattr(fixture, "away_team", "")),
            str(getattr(fixture, "sport", "")),
        ]
    )


def _signature(match: Any) -> tuple[Any, ...]:
    kickoff = match_kickoff(match)
    return (
        kickoff.isoformat() if kickoff else None,
        int(getattr(match, "home_goals", 0)),
        int(getattr(match, "away_goals", 0)),
        getattr(match, "ht_home_goals", None),
        getattr(match, "ht_away_goals", None),
    )


def prepare_matches(matches: Iterable[Any]) -> PreparedData:
    """Validate timestamps and remove duplicate rows before any split.

    Duplicate fixture identities with conflicting scores indicate a data
    pipeline bug, so they raise instead of silently poisoning both sides of a
    chronological split.
    """
    rows = list(matches)
    for match in rows:
        _validate_single_match(match)

    seen: dict[str, tuple[Any, ...]] = {}
    kept: list[Any] = []
    dropped: list[dict[str, Any]] = []
    removed_invalid = 0
    removed_duplicates = 0

    for match in rows:
        try:
            key = _identity(match)
        except Exception:
            removed_invalid += 1
            continue
        signature = _signature(match)
        if key in seen:
            previous = seen[key]
            if previous != signature:
                raise LeakageError(
                    f"Duplicate fixture identity '{key}' has conflicting records; fix the historical dataset first."
                )
            removed_duplicates += 1
            dropped.append({"identity": key, "reason": "duplicate"})
            continue
        seen[key] = signature
        kept.append(match)

    ordered = ordered_matches(kept)
    return PreparedData(
        matches=ordered,
        removed_duplicates=removed_duplicates,
        removed_invalid=removed_invalid,
        duplicates_dropped=dropped,
    )


def _validate_single_match(match: Any) -> None:
    kickoff = match_kickoff(match)
    prediction_timestamp = _as_utc(getattr(match, "prediction_timestamp", None))
    if prediction_timestamp is not None and kickoff is not None and prediction_timestamp > kickoff:
        raise LeakageError(
            "Prediction timestamp must not be after kick-off; this would leak the result into features."
        )

    features = getattr(match, "features", None)
    fixture = getattr(features, "fixture", None)
    pipeline = getattr(fixture, "pipeline", "pre_match")
    if pipeline == "in_play":
        event_timestamp = _as_utc(getattr(fixture, "event_timestamp", None))
        if event_timestamp is None:
            raise LeakageError("In-play training rows must timestamp every match event.")
        if kickoff is not None and event_timestamp < kickoff:
            raise LeakageError("In-play event timestamp cannot precede kick-off.")


def validate_prediction_request(fixtures: list[Any], pipeline: str = "pre_match") -> None:
    """Keep pre-match and in-play inference payloads separate."""
    for features in fixtures:
        fixture = getattr(features, "fixture", None)
        fixture_pipeline = getattr(fixture, "pipeline", "pre_match")
        if fixture_pipeline != pipeline:
            raise LeakageError(
                f"Fixture {getattr(fixture, 'fixture_id', '?')} belongs to the '{fixture_pipeline}' pipeline "
                f"but the request asked for '{pipeline}'."
            )
        if pipeline == "in_play":
            event_timestamp = _as_utc(getattr(fixture, "event_timestamp", None))
            if event_timestamp is None:
                raise LeakageError("In-play predictions require a timestamp on every event/statistic.")
            kickoff = _as_utc(getattr(fixture, "kickoff_at", None))
            if kickoff is not None and event_timestamp < kickoff:
                raise LeakageError("In-play event timestamp cannot precede kick-off.")


def chronological_split(
    matches: list[Any],
    validation_fraction: float = 0.2,
    min_train: int = 10,
    min_validation: int = 5,
) -> tuple[list[Any], list[Any]]:
    """Split ordered rows into past train and future validation windows."""
    if len(matches) < min_train + 1:
        raise LeakageError(f"At least {min_train + 1} rows are required for a chronological split.")
    validation_size = max(min_validation, int(round(len(matches) * validation_fraction)))
    validation_size = min(validation_size, max(1, len(matches) - min_train))
    split = len(matches) - validation_size
    if split < min_train or validation_size < 1:
        raise LeakageError("Dataset is too small for a leakage-safe chronological split.")
    train = matches[:split]
    validation = matches[split:]
    _assert_no_temporal_overlap(train, validation)
    return train, validation


def chronological_folds(
    matches: list[Any],
    folds: int = 4,
    min_train: int = 12,
) -> list[tuple[list[Any], list[Any]]]:
    """Expanding-window walk-forward folds. Every test row is in the future."""
    if folds < 1:
        raise ValueError("folds must be at least 1.")
    total = len(matches)
    if total < min_train + folds:
        raise LeakageError(
            f"At least {min_train + folds} rows are required for {folds} walk-forward fold(s)."
        )
    initial = max(min_train, int(round(total * 0.45)))
    initial = min(initial, total - folds)
    remaining = total - initial
    step = max(1, remaining // folds)
    windows: list[tuple[list[Any], list[Any]]] = []

    for index in range(folds):
        train_end = initial + index * step
        test_end = total if index == folds - 1 else min(total, train_end + step)
        if train_end >= total or train_end >= test_end:
            break
        train = matches[:train_end]
        test = matches[train_end:test_end]
        if len(train) < 5 or len(test) < 1:
            continue
        _assert_no_temporal_overlap(train, test)
        windows.append((train, test))

    if not windows:
        raise LeakageError("Not enough ordered data to build walk-forward folds.")
    return windows


def _assert_no_temporal_overlap(train: list[Any], test: list[Any]) -> None:
    train_ids = {_identity(match) for match in train}
    test_ids = {_identity(match) for match in test}
    overlap = train_ids & test_ids
    if overlap:
        raise LeakageError(f"Train/validation overlap detected for {len(overlap)} record(s).")

    train_times = [match_kickoff(match) for match in train if match_kickoff(match) is not None]
    test_times = [match_kickoff(match) for match in test if match_kickoff(match) is not None]
    if train_times and test_times and max(train_times) > min(test_times):
        raise LeakageError(
            "Chronological split violated: a validation match kicks off before a training match."
        )


def dataset_version(
    matches: list[Any],
    sport: str,
    market: str,
    feature_names: list[str] | None = None,
) -> str:
    digest = hashlib.sha256()
    digest.update(f"{sport}|{market}|{','.join(feature_names or [])}".encode())
    for match in matches:
        title = _identity(match)
        kickoff = match_kickoff(match)
        digest.update(
            json.dumps(
                [
                    title,
                    kickoff.isoformat() if kickoff else None,
                    getattr(match, "home_goals", None),
                    getattr(match, "away_goals", None),
                ],
                sort_keys=True,
            ).encode()
        )
    return "ds_" + digest.hexdigest()[:16]
