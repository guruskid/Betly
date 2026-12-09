from __future__ import annotations

import logging
import os
from contextlib import asynccontextmanager
from typing import AsyncIterator

from fastapi import FastAPI, Header, HTTPException, status
from fastapi.middleware.cors import CORSMiddleware

from app.config import get_settings
from app.model_store import load_bundle, model_info, train_model
from app.predictor import predict_fixture
from app.schemas import (
    HealthResponse,
    ModelInfo,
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

    try:
        predictions = [predict_fixture(fixture, bundle) for fixture in request.fixtures]
    except Exception as exc:  # pragma: no cover - defensive path
        logger.exception("Prediction failed")
        raise HTTPException(status_code=status.HTTP_500_INTERNAL_SERVER_ERROR, detail=f"Prediction failed: {exc}") from exc

    return PredictResponse(predictions=predictions, model=model_info(bundle))


@app.post("/train", response_model=TrainResponse)
def train(request: TrainRequest, x_train_token: str | None = Header(default=None)) -> TrainResponse:
    expected_token = os.getenv("AI_ENGINE_TRAIN_TOKEN", "")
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
    experimental = int(bundle.get("samples", 0)) < settings.minimum_training_samples

    return TrainResponse(
        trained=True,
        samples=int(bundle.get("samples", 0)),
        version=str(bundle["version"]),
        metrics=metrics,  # type: ignore[arg-type]
        message=(
            "Model trained. Experimental flag remains on because the calibration sample is below the required threshold."
            if experimental
            else "Model trained and calibrated on sufficient historical data."
        ),
    )
