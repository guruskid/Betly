from __future__ import annotations

import logging
import os
from contextlib import asynccontextmanager
from typing import AsyncIterator

from fastapi import FastAPI, Header, HTTPException, Query, status
from fastapi.middleware.cors import CORSMiddleware

from app.config import get_settings
from app.analysis import analyse
from app.algorithms import AlgorithmUnavailable, algorithm_catalog, normalize_algorithm
from app.intelligence import (
    create_ensemble,
    compare_algorithms,
    monitoring_report,
    predict_market_record,
    record_prediction,
    regression_market_probabilities,
    train_candidates,
    tune_hyperparameters,
)
from app import model_registry as registry
from app.model_store import (
    backtest_model,
    load_bundle,
    model_info,
    predict_other_sport,
    train_model,
)
from app.mathmodel import build_goal_model, build_markets, confidence_for, data_quality
from app.ollama import OllamaClient
from app.predictor import predict_fixture
from app.schemas import (
    AnalysisRequest,
    AnalysisResponse,
    BacktestRequest,
    BacktestResponse,
    CandidateTrainingRequest,
    CompareRequest,
    EnsembleRequest,
    FeedbackRequest,
    FixtureFeatures,
    FixturePrediction,
    HealthResponse,
    MarketPrediction,
    ModelInfo,
    OllamaHealthResponse,
    OutcomePrediction,
    PredictRequest,
    PredictResponse,
    PromoteRequest,
    RejectRequest,
    RollbackRequest,
    TrainRequest,
    TrainResponse,
    TuneRequest,
)
from app.sports import get_market, market_summary, sports_overview
from app.validation import LeakageError, validate_prediction_request


logging.basicConfig(
    level=os.getenv("AI_LOG_LEVEL", "info").upper(),
    format="%(asctime)s %(levelname)s %(name)s %(message)s",
)
logger = logging.getLogger("betly.ai")


@asynccontextmanager
async def lifespan(_: FastAPI) -> AsyncIterator[None]:
    bundle = load_bundle()
    try:
        registry.bootstrap_legacy_models(force=True)
    except Exception:  # registry bootstrap must never block engine startup
        logger.exception("Model registry bootstrap failed")
    logger.info("AI engine ready (model loaded: %s)", bundle is not None)
    yield


settings = get_settings()
app = FastAPI(
    title=settings.app_name,
    version=settings.version,
    description="Statistical football prediction engine: Dixon-Coles Poisson matrix with XGBoost calibration.",
    lifespan=lifespan,
)

app.add_middleware(
    CORSMiddleware,
    allow_origins=settings.origins,
    allow_credentials=False,
    allow_methods=["GET", "POST"],
    allow_headers=["Content-Type", "X-Train-Token"],
)


@app.get("/health", response_model=HealthResponse)
def health() -> HealthResponse:
    bundle = load_bundle()

    return HealthResponse(
        status="ok",
        service=settings.app_name,
        version=settings.version,
        model_loaded=bundle is not None,
        model_version=str(model_info(bundle)["version"]),
    )


@app.get("/model", response_model=ModelInfo)
def model(sport: str = "football") -> ModelInfo:
    normalized = (sport or "football").strip().lower().replace("-", "_")
    info = model_info(sport=normalized)

    return ModelInfo(
        version=str(info["version"]),
        trained=bool(info["trained"]),
        trained_at=info["trained_at"] if isinstance(info["trained_at"], str) else None,
        samples=int(info["samples"]) if info["samples"] is not None else None,
        minimum_samples=int(settings.minimum_training_samples),
        metrics=info["metrics"],  # type: ignore[arg-type]
        experimental=bool(info["experimental"]),
    )


def _require_train_token(x_train_token: str | None) -> None:
    expected_token = settings.train_token
    if expected_token and x_train_token != expected_token:
        raise HTTPException(status_code=status.HTTP_401_UNAUTHORIZED, detail="Invalid training token.")


def _percentages(probabilities: list[float]) -> list[float]:
    values = [max(0.0, float(value)) for value in probabilities]
    total = sum(values)
    if total <= 0:
        values = [1.0 / max(1, len(values))] * len(values)
    else:
        values = [value / total for value in values]
    percentages = [round(value * 100.0, 2) for value in values]
    if percentages:
        percentages[-1] = round(percentages[-1] + (100.0 - sum(percentages)), 2)
    return percentages


def _classified_market(
    market_spec,
    payload: dict[str, object],
    quality: float,
) -> MarketPrediction:
    codes = [str(code) for code in (payload.get("outcome_codes") or [])]
    probabilities = [float(value) for value in (payload.get("probabilities") or [])]
    by_code = {code: probabilities[index] for index, code in enumerate(codes) if index < len(probabilities)}
    ordered = [max(0.0, by_code.get(outcome.code, 0.0)) for outcome in market_spec.outcomes]
    if sum(ordered) <= 0:
        ordered = [1.0 / max(1, len(market_spec.outcomes))] * len(market_spec.outcomes)
    total = sum(ordered)
    ordered = [value / total for value in ordered]
    percentages = _percentages(ordered)
    outcomes = []
    algorithm = payload.get("algorithm") or "model"
    version = payload.get("model_version") or "unknown"
    for outcome, probability in zip(market_spec.outcomes, percentages, strict=True):
        outcomes.append(
            OutcomePrediction(
                code=outcome.code,
                label=outcome.label,
                probability=probability,
                confidence=confidence_for(probability, len(market_spec.outcomes), quality),
                explanation=(
                    f"{outcome.label} is {probability:.1f}% from the calibrated {algorithm} model "
                    f"(v{version}); probabilities are normalised to 100%."
                ),
            )
        )
    return MarketPrediction(
        code=market_spec.code,
        name=market_spec.name,
        category=market_spec.category,
        outcomes=outcomes,
    )


def _regression_market(
    market_spec,
    payload: dict[str, object],
    quality: float,
) -> MarketPrediction:
    predicted = float(payload.get("predicted_value") or 0.0)
    residual_std = float(payload.get("residual_std") or 1.0)
    line_value = payload.get("line")
    line_override = float(line_value) if isinstance(line_value, (int, float)) else None
    rows, _ = regression_market_probabilities(market_spec, predicted, residual_std, line_override)
    raw = [row[2] for row in rows]
    percentages = _percentages([value / 100.0 for value in raw])
    outcomes = []
    algorithm = payload.get("algorithm") or "model"
    version = payload.get("model_version") or "unknown"
    line = line_override if line_override is not None else market_spec.line
    for (code, label, _), probability in zip(rows, percentages, strict=True):
        outcomes.append(
            OutcomePrediction(
                code=code,
                label=label,
                probability=probability,
                confidence=confidence_for(probability, len(rows), quality),
                explanation=(
                    f"{label} is {probability:.1f}% around a predicted value of {predicted:.2f} "
                    f"(line {line if line is not None else 0:g}, residual std {residual_std:.2f}) "
                    f"from the {algorithm} model (v{version})."
                ),
                line=line,
                predicted_value=round(float(predicted), 4),
                residual_std=round(float(residual_std), 4),
            )
        )
    return MarketPrediction(
        code=market_spec.code,
        name=market_spec.name,
        category=market_spec.category,
        outcomes=outcomes,
    )


def _apply_registered_markets(
    prediction: FixturePrediction,
    features: FixtureFeatures,
    sport: str,
) -> FixturePrediction:
    try:
        production = registry.list_models(sport=sport, status=registry.PRODUCTION)
    except Exception:
        logger.exception("Unable to read production model registry for %s", sport)
        return prediction
    if not production:
        return prediction

    markets = list(prediction.markets)
    quality = float(prediction.data_quality)
    model_version = prediction.model_version
    experimental = prediction.experimental
    for record in production:
        market_code = str(record.get("market") or "match_result")
        if record.get("model_type") == "legacy_bundle":
            # The legacy artifact is already served by the existing pipeline.
            continue
        try:
            market_spec = get_market(sport, market_code)
            payload = predict_market_record(record, features)
            if payload.get("task") == "classification":
                replacement = _classified_market(market_spec, payload, quality)
            else:
                replacement = _regression_market(market_spec, payload, quality)
        except Exception:
            logger.exception(
                "Production model %s failed for market %s; keeping fallback prediction",
                record.get("model_id"),
                market_code,
            )
            continue

        existing_index = next((i for i, market in enumerate(markets) if market.code == market_code), None)
        if existing_index is None:
            markets.append(replacement)
        else:
            markets[existing_index] = replacement
        if payload.get("model_version"):
            model_version = str(payload["model_version"])
        dataset = record.get("dataset") or {}
        if int(dataset.get("samples") or 0) >= settings.minimum_training_samples:
            experimental = False

    if markets != list(prediction.markets):
        return prediction.model_copy(update={"markets": markets, "model_version": model_version, "experimental": experimental})
    return prediction


@app.post("/predict", response_model=PredictResponse)
def predict(request: PredictRequest) -> PredictResponse:
    try:
        validate_prediction_request(request.fixtures, request.pipeline)
    except LeakageError as exc:
        raise HTTPException(status_code=status.HTTP_422_UNPROCESSABLE_ENTITY, detail=str(exc)) from exc
    if request.pipeline == "in_play":
        raise HTTPException(
            status_code=status.HTTP_422_UNPROCESSABLE_ENTITY,
            detail="The in-play pipeline is kept separate from pre-match models; no in-play production model is active.",
        )

    bundles: dict[str, dict[str, object] | None] = {"football": load_bundle(sport="football")}
    football_bundle = bundles["football"]
    predictions = []

    for fixture in request.fixtures:
        sport = (fixture.fixture.sport or "football").strip().lower().replace("-", "_")
        prediction: FixturePrediction

        if sport != "football":
            if sport not in bundles:
                bundles[sport] = load_bundle(sport=sport)
            try:
                prediction = predict_other_sport(fixture, bundles[sport], sport)
            except Exception:
                logger.exception("Prediction failed for %s fixture %s; using generic baseline", sport, fixture.fixture.fixture_id)
                prediction = predict_other_sport(fixture, None, sport)
        else:
            try:
                prediction = predict_fixture(fixture, football_bundle)
            except Exception:  # keep one malformed fixture from failing the whole batch
                logger.exception("Prediction failed for fixture %s; using statistical fallback", fixture.fixture.fixture_id)
                try:
                    model = build_goal_model(fixture)
                    quality = data_quality(fixture.home, fixture.away, fixture.h2h, fixture.league.sample_size)
                    prediction = FixturePrediction(
                        fixture_id=fixture.fixture.fixture_id,
                        model_version=model_info(None)["version"],
                        experimental=True,
                        data_quality=quality,
                        expected_goals={
                            "home": round(model.expected_home, 2),
                            "away": round(model.expected_away, 2),
                            "total": round(model.expected_home + model.expected_away, 2),
                        },
                        markets=build_markets(fixture, model, quality),
                    )
                except Exception:
                    logger.exception("Statistical fallback also failed for fixture %s", fixture.fixture.fixture_id)
                    raise HTTPException(
                        status_code=status.HTTP_500_INTERNAL_SERVER_ERROR,
                        detail=f"Prediction failed for fixture {fixture.fixture.fixture_id}.",
                    )

        prediction = _apply_registered_markets(prediction, fixture, sport)
        try:
            record_prediction(fixture, prediction.model_version)
        except Exception:
            logger.exception("Unable to record monitoring observation")
        predictions.append(prediction)

    return PredictResponse(predictions=predictions, model=model_info(football_bundle))


@app.get("/ai/health", response_model=OllamaHealthResponse)
async def ai_health() -> OllamaHealthResponse:
    """Local health probe for the optional Qwen analysis layer."""

    health = await OllamaClient().health()

    return OllamaHealthResponse(**health.model_dump())


@app.post("/analysis", response_model=AnalysisResponse)
async def analysis(request: AnalysisRequest) -> AnalysisResponse:
    """Review a verified fixture. Never blocks the /predict path.

    The response is always a validated analysis object. When Ollama is
    disabled, unreachable or returns unusable JSON, a deterministic analysis
    built from the same evidence is returned with a non-LLM source.
    """

    return await analyse(request)


@app.post("/backtest", response_model=BacktestResponse)
def backtest(request: BacktestRequest, x_train_token: str | None = Header(default=None)) -> BacktestResponse:
    expected_token = settings.train_token
    if expected_token and x_train_token != expected_token:
        raise HTTPException(status_code=status.HTTP_401_UNAUTHORIZED, detail="Invalid training token.")

    try:
        result = backtest_model(request)
    except ValueError as exc:
        raise HTTPException(status_code=status.HTTP_422_UNPROCESSABLE_ENTITY, detail=str(exc)) from exc
    except Exception as exc:  # pragma: no cover - defensive path
        logger.exception("Backtest failed")
        raise HTTPException(status_code=status.HTTP_500_INTERNAL_SERVER_ERROR, detail=f"Backtest failed: {exc}") from exc

    return BacktestResponse(**result)


@app.post("/train", response_model=TrainResponse)
def train(request: TrainRequest, x_train_token: str | None = Header(default=None)) -> TrainResponse:
    _require_train_token(x_train_token)

    try:
        bundle = train_model(request)
    except ValueError as exc:
        raise HTTPException(status_code=status.HTTP_422_UNPROCESSABLE_ENTITY, detail=str(exc)) from exc
    except Exception as exc:  # pragma: no cover - defensive path
        logger.exception("Training failed")
        raise HTTPException(status_code=status.HTTP_500_INTERNAL_SERVER_ERROR, detail=f"Training failed: {exc}") from exc

    try:
        sport = (request.sport or "football").strip().lower().replace("-", "_")
        registry.register_legacy_training(sport, bundle, bool(bundle.get("promoted", True)))
    except Exception:
        # Registry mirroring must never break the proven legacy training path.
        logger.exception("Unable to mirror legacy training result into registry")

    metrics = bundle.get("metrics", {})
    promoted = bool(bundle.get("promoted", True))
    active_version = bundle.get("active_version")
    promotion_reason = bundle.get("promotion_reason")
    experimental = int(bundle.get("samples", 0)) < settings.minimum_training_samples
    ml_active = float(bundle.get("outcome_weight", 0.0)) > 0 or float(bundle.get("goals_weight", 0.0)) > 0

    if not promoted:
        message = (
            f"Candidate evaluated but not promoted; active model remains {active_version}. "
            f"{promotion_reason or 'The active model scored better on validation.'}"
        )
    elif experimental:
        message = "Model trained. Experimental flag remains on because the calibration sample is below the required threshold."
    elif ml_active:
        message = "Model trained and the XGBoost layer is active."
    else:
        message = "Model evaluated. Walk-forward validation selected the statistical baseline; the artifact is retained for future retraining."

    return TrainResponse(
        trained=True,
        samples=int(bundle.get("samples", 0)),
        version=str(bundle["version"]),
        metrics=metrics,  # type: ignore[arg-type]
        message=message,
        promoted=promoted,
        active_version=str(active_version) if active_version is not None else str(bundle["version"]),
        promotion_reason=str(promotion_reason) if promotion_reason is not None else None,
    )


@app.get("/intelligence/overview")
def intelligence_overview() -> dict[str, object]:
    return {
        "overview": registry.overview(),
        "sports": sports_overview(),
        "algorithms": algorithm_catalog(),
    }


@app.get("/intelligence/sports")
def intelligence_sports() -> dict[str, object]:
    return sports_overview()


@app.get("/intelligence/algorithms")
def intelligence_algorithms() -> dict[str, object]:
    return {"algorithms": algorithm_catalog()}


@app.get("/intelligence/registry")
def intelligence_registry(
    sport: str | None = None,
    market: str | None = None,
    status_filter: str | None = Query(default=None, alias="status"),
    algorithm: str | None = None,
) -> dict[str, object]:
    models = registry.list_models(sport=sport, market=market, status=status_filter, algorithm=algorithm)
    return {
        "models": models,
        "count": len(models),
        "overview": registry.overview(),
        "generated_at": registry._now(),
    }


@app.get("/intelligence/model/{model_id}")
def intelligence_model(model_id: str) -> dict[str, object]:
    record = registry.get_model(model_id)
    if record is None:
        raise HTTPException(status_code=status.HTTP_404_NOT_FOUND, detail=f"Model '{model_id}' was not found.")
    return {"model": record}


@app.post("/intelligence/compare")
def intelligence_compare(request: CompareRequest, x_train_token: str | None = Header(default=None)) -> dict[str, object]:
    _require_train_token(x_train_token)
    try:
        comparison = compare_algorithms(
            request.sport,
            request.market,
            request.matches,
            request.algorithms,
            folds=request.folds,
            calibration_method=request.calibration_method,
        )
    except ValueError as exc:
        raise HTTPException(status_code=status.HTTP_422_UNPROCESSABLE_ENTITY, detail=str(exc)) from exc
    except Exception as exc:
        logger.exception("Model comparison failed")
        raise HTTPException(status_code=status.HTTP_500_INTERNAL_SERVER_ERROR, detail=f"Model comparison failed: {exc}") from exc
    return {"comparison": comparison}


@app.post("/intelligence/candidates")
def intelligence_candidates(
    request: CandidateTrainingRequest,
    x_train_token: str | None = Header(default=None),
) -> dict[str, object]:
    _require_train_token(x_train_token)
    try:
        result = train_candidates(
            request.sport,
            request.market,
            request.matches,
            request.algorithms,
            notes=request.notes,
            hyperparameters=request.hyperparameters,
            calibration_method=request.calibration_method,
            min_eval_samples=request.min_eval_samples,
        )
    except ValueError as exc:
        raise HTTPException(status_code=status.HTTP_422_UNPROCESSABLE_ENTITY, detail=str(exc)) from exc
    except Exception as exc:
        logger.exception("Candidate training failed")
        raise HTTPException(status_code=status.HTTP_500_INTERNAL_SERVER_ERROR, detail=f"Candidate training failed: {exc}") from exc
    return result


@app.post("/intelligence/tune")
def intelligence_tune(request: TuneRequest, x_train_token: str | None = Header(default=None)) -> dict[str, object]:
    _require_train_token(x_train_token)
    try:
        result = tune_hyperparameters(request.sport, request.market, request.algorithm, request.matches)
    except (ValueError, AlgorithmUnavailable) as exc:
        raise HTTPException(status_code=status.HTTP_422_UNPROCESSABLE_ENTITY, detail=str(exc)) from exc
    except Exception as exc:
        logger.exception("Hyperparameter tuning failed")
        raise HTTPException(status_code=status.HTTP_500_INTERNAL_SERVER_ERROR, detail=f"Hyperparameter tuning failed: {exc}") from exc
    return {"tuning": result}


@app.get("/intelligence/ensembles")
def intelligence_ensembles(sport: str | None = None, market: str | None = None) -> dict[str, object]:
    models = [
        record
        for record in registry.list_models(sport=sport, market=market)
        if record.get("model_type") == "ensemble"
    ]
    return {"ensembles": models, "count": len(models)}


@app.post("/intelligence/ensembles")
def intelligence_create_ensemble(
    request: EnsembleRequest,
    x_train_token: str | None = Header(default=None),
) -> dict[str, object]:
    _require_train_token(x_train_token)
    try:
        record = create_ensemble(
            request.sport,
            request.market,
            request.name,
            request.method,
            request.member_ids,
            request.matches,
            min_eval_samples=request.min_eval_samples,
        )
    except (ValueError, AlgorithmUnavailable) as exc:
        raise HTTPException(status_code=status.HTTP_422_UNPROCESSABLE_ENTITY, detail=str(exc)) from exc
    except Exception as exc:
        logger.exception("Ensemble creation failed")
        raise HTTPException(status_code=status.HTTP_500_INTERNAL_SERVER_ERROR, detail=f"Ensemble creation failed: {exc}") from exc
    return {"ensemble": record}


@app.post("/intelligence/promote")
def intelligence_promote(request: PromoteRequest, x_train_token: str | None = Header(default=None)) -> dict[str, object]:
    _require_train_token(x_train_token)
    try:
        record = registry.promote_model(request.model_id, approved_by=request.approved_by, reason=request.reason)
    except ValueError as exc:
        raise HTTPException(status_code=status.HTTP_422_UNPROCESSABLE_ENTITY, detail=str(exc)) from exc
    return {"model": record, "overview": registry.overview()}


@app.post("/intelligence/reject")
def intelligence_reject(request: RejectRequest, x_train_token: str | None = Header(default=None)) -> dict[str, object]:
    _require_train_token(x_train_token)
    try:
        record = registry.reject_model(request.model_id, rejected_by=request.rejected_by, reason=request.reason)
    except ValueError as exc:
        raise HTTPException(status_code=status.HTTP_422_UNPROCESSABLE_ENTITY, detail=str(exc)) from exc
    return {"model": record}


@app.post("/intelligence/rollback")
def intelligence_rollback(request: RollbackRequest, x_train_token: str | None = Header(default=None)) -> dict[str, object]:
    _require_train_token(x_train_token)
    try:
        record = registry.rollback_model(
            request.sport,
            request.market,
            rolled_back_by=request.rolled_back_by,
            reason=request.reason,
            target_model_id=request.target_model_id,
        )
    except ValueError as exc:
        raise HTTPException(status_code=status.HTTP_422_UNPROCESSABLE_ENTITY, detail=str(exc)) from exc
    return {"model": record, "overview": registry.overview()}


@app.get("/intelligence/deployments")
def intelligence_deployments(limit: int = 100) -> dict[str, object]:
    deployments = registry.list_deployments(max(1, min(500, limit)))
    return {"deployments": deployments, "count": len(deployments)}


@app.get("/intelligence/comparisons")
def intelligence_comparisons(limit: int = 20) -> dict[str, object]:
    comparisons = registry.list_comparisons(max(1, min(100, limit)))
    return {"comparisons": comparisons, "count": len(comparisons)}


@app.get("/intelligence/monitor")
def intelligence_monitor() -> dict[str, object]:
    return monitoring_report()


@app.post("/intelligence/feedback")
def intelligence_feedback(request: FeedbackRequest, x_train_token: str | None = Header(default=None)) -> dict[str, object]:
    _require_train_token(x_train_token)
    try:
        result = registry.record_feedback(request.model_id, request.rows)
    except ValueError as exc:
        raise HTTPException(status_code=status.HTTP_422_UNPROCESSABLE_ENTITY, detail=str(exc)) from exc
    return {"result": result}
