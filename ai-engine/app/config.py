from __future__ import annotations

from functools import lru_cache
from pathlib import Path

from pydantic import Field
from pydantic_settings import BaseSettings, SettingsConfigDict


BASE_DIR = Path(__file__).resolve().parent.parent


class Settings(BaseSettings):
    model_config = SettingsConfigDict(env_prefix="AI_", env_file=".env", extra="ignore")

    app_name: str = "Betly AI Engine"
    version: str = "2.0.0"
    host: str = "127.0.0.1"
    port: int = 8100
    log_level: str = "info"

    model_dir: str = str(BASE_DIR / "artifacts")
    model_file: str = "model.joblib"
    minimum_training_samples: int = 300
    minimum_evaluation_samples: int = 30
    random_seed: int = 42

    high_confidence_floor: float = 70.0
    medium_confidence_floor: float = 45.0

    max_goals: int = 10
    dixon_coles_rho: float = -0.10

    allowed_origins: str = "http://localhost:8000,http://127.0.0.1:8000"

    # Shared secret used by Laravel for /train and /backtest. Empty means the
    # endpoints are unauthenticated, which is only acceptable on localhost.
    train_token: str = Field(default="", validation_alias="AI_ENGINE_TRAIN_TOKEN")

    @property
    def model_path(self) -> Path:
        return self.model_path_for("football")

    def model_path_for(self, sport: str = "football") -> Path:
        path = Path(self.model_dir)
        path.mkdir(parents=True, exist_ok=True)
        normalized = (sport or "football").strip().lower().replace("-", "_")
        if normalized == "football":
            return path / self.model_file
        return path / f"model-{normalized}.joblib"

    @property
    def origins(self) -> list[str]:
        return [origin.strip() for origin in self.allowed_origins.split(",") if origin.strip()]


@lru_cache
def get_settings() -> Settings:
    return Settings()


def reload_settings() -> Settings:
    get_settings.cache_clear()
    return get_settings()
