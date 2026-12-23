from __future__ import annotations

import logging
import os
from contextlib import asynccontextmanager
from typing import AsyncIterator

from fastapi import FastAPI, Header, HTTPException, status
from fastapi.middleware.cors import CORSMiddleware

from app.config import get_settings
from app.analysis import analyse
from app.model_store import backtest_model, load_bundle, model_info, train_model
from app.mathmodel import build_goal_model, build_markets, data_quality
from app.ollama import OllamaClient
from app.predictor import predict_fixture
from app.schemas import (
    AnalysisRequest,
    AnalysisResponse,
    FixturePrediction,
    BacktestRequest,
    BacktestResponse,
    HealthResponse,
    ModelInfo,
    OllamaHealthResponse,
    PredictRequest,
    PredictResponse,
    TrainRequest,
    TrainResponse,
)


logging.basicConfig(
    level=os.getenv("AI_LOG_LEVEL", "info").upper(),
    format="%(asctime)s %(levelname)s %(name)s %(message)s",
)
logger = logging.getLogger("betly.ai")


@asynccontextmanager
async def lifespan(_: FastAPI) -> AsyncIterator[None]:
    bundle = load_bundle()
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
def model() -> ModelInfo:
    info = model_info()

    return ModelInfo(
        version=str(info["version"]),
        trained=bool(info["trained"]),
        trained_at=info["trained_at"] if isinstance(info["trained_at"], str) else None,
        samples=int(info["samples"]) if info["samples"] is not None else None,
        minimum_samples=int(settings.minimum_training_samples),
        metrics=info["metrics"],  # type: ignore[arg-type]
        experimental=bool(info["experimental"]),
    )


@app.post("/predict", response_model=PredictResponse)
def predict(request: PredictRequest) -> PredictResponse:
    bundle = load_bundle()

    predictions = []
    for fixture in request.fixtures:
        try:
            predictions.append(predict_fixture(fixture, bundle))
        except Exception:  # keep one malformed fixture from failing the whole batch
            logger.exception("Prediction failed for fixture %s; using statistical fallback", fixture.fixture.fixture_id)
            try:
                model = build_goal_model(fixture)
                quality = data_quality(fixture.home, fixture.away, fixture.h2h, fixture.league.sample_size)
                predictions.append(
                    FixturePrediction(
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
                )
            except Exception:
                logger.exception("Statistical fallback also failed for fixture %s", fixture.fixture.fixture_id)
                raise HTTPException(
                    status_code=status.HTTP_500_INTERNAL_SERVER_ERROR,
                    detail=f"Prediction failed for fixture {fixture.fixture.fixture_id}.",
                )

    return PredictResponse(predictions=predictions, model=model_info(bundle))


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
    expected_token = settings.train_token
    if expected_token and x_train_token != expected_token:
        raise HTTPException(status_code=status.HTTP_401_UNAUTHORIZED, detail="Invalid training token.")

    try:
        bundle = train_model(request)
    except ValueError as exc:
        raise HTTPException(status_code=status.HTTP_422_UNPROCESSABLE_ENTITY, detail=str(exc)) from exc
    except Exception as exc:  # pragma: no cover - defensive path
        logger.exception("Training failed")
        raise HTTPException(status_code=status.HTTP_500_INTERNAL_SERVER_ERROR, detail=f"Training failed: {exc}") from exc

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
