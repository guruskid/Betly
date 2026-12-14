from __future__ import annotations

from datetime import datetime
from typing import Literal

from pydantic import BaseModel, ConfigDict, Field


Confidence = Literal["high", "medium", "low"]


class TeamFeatures(BaseModel):
    """Rolling team features computed strictly from matches before kick-off."""

    model_config = ConfigDict(extra="ignore")

    matches: int = Field(default=0, ge=0)
    wins: int = Field(default=0, ge=0)
    draws: int = Field(default=0, ge=0)
    losses: int = Field(default=0, ge=0)
    goals_for: int = Field(default=0, ge=0)
    goals_against: int = Field(default=0, ge=0)
    goal_difference: int = Field(default=0)
    clean_sheets: int = Field(default=0, ge=0)
    failed_to_score: int = Field(default=0, ge=0)
    over_2_5: int = Field(default=0, ge=0)
    btts: int = Field(default=0, ge=0)
    home_matches: int = Field(default=0, ge=0)
    home_goals_for: int = Field(default=0, ge=0)
    home_goals_against: int = Field(default=0, ge=0)
    away_matches: int = Field(default=0, ge=0)
    away_goals_for: int = Field(default=0, ge=0)
    away_goals_against: int = Field(default=0, ge=0)
    home_wins: int = Field(default=0, ge=0)
    home_draws: int = Field(default=0, ge=0)
    home_losses: int = Field(default=0, ge=0)
    away_wins: int = Field(default=0, ge=0)
    away_draws: int = Field(default=0, ge=0)
    away_losses: int = Field(default=0, ge=0)
    xg_for: float | None = Field(default=None, ge=0)
    xg_against: float | None = Field(default=None, ge=0)
    shots: float | None = Field(default=None, ge=0)
    shots_on_target: float | None = Field(default=None, ge=0)
    corners_for: float | None = Field(default=None, ge=0)
    corners_against: float | None = Field(default=None, ge=0)
    cards_for: float | None = Field(default=None, ge=0)
    cards_against: float | None = Field(default=None, ge=0)
    possession: float | None = Field(default=None, ge=0, le=100)
    rest_days: int | None = Field(default=None, ge=0)
    injuries: int | None = Field(default=None, ge=0)
    standing_position: int | None = Field(default=None, ge=1)
    points_per_game: float | None = Field(default=None, ge=0)
    recent_points_per_game: float | None = Field(default=None, ge=0)
    recent_goals_for: float | None = Field(default=None, ge=0)
    recent_goals_against: float | None = Field(default=None, ge=0)
    home_points_per_game: float | None = Field(default=None, ge=0)
    away_points_per_game: float | None = Field(default=None, ge=0)
    home_win_rate: float | None = Field(default=None, ge=0, le=1)
    away_win_rate: float | None = Field(default=None, ge=0, le=1)
    lineup_available: bool = False
    starters: int = Field(default=0, ge=0)
    previous_starter_continuity: float | None = Field(default=None, ge=0, le=1)
    previous_starter_changes: int | None = Field(default=None, ge=0)
    key_starter_continuity: float | None = Field(default=None, ge=0, le=1)


class HeadToHead(BaseModel):
    matches: int = Field(default=0, ge=0)
    home_wins: int = Field(default=0, ge=0)
    draws: int = Field(default=0, ge=0)
    away_wins: int = Field(default=0, ge=0)
    avg_total_goals: float | None = Field(default=None, ge=0)
    avg_home_goals: float | None = Field(default=None, ge=0)
    avg_away_goals: float | None = Field(default=None, ge=0)


class LeagueContext(BaseModel):
    avg_home_goals: float = Field(default=1.62, gt=0, le=5)
    avg_away_goals: float = Field(default=1.32, gt=0, le=5)
    avg_total_goals: float = Field(default=2.94, gt=0, le=10)
    home_win_rate: float | None = Field(default=None, ge=0, le=1)
    draw_rate: float | None = Field(default=None, ge=0, le=1)
    over_2_5_rate: float | None = Field(default=None, ge=0, le=1)
    btts_rate: float | None = Field(default=None, ge=0, le=1)
    sample_size: int = Field(default=0, ge=0)


class MarketFeatures(BaseModel):
    available: bool = False
    home_probability: float | None = Field(default=None, ge=0, le=1)
    draw_probability: float | None = Field(default=None, ge=0, le=1)
    away_probability: float | None = Field(default=None, ge=0, le=1)
    over_2_5_probability: float | None = Field(default=None, ge=0, le=1)
    overround: float | None = Field(default=None, ge=0, le=10)


class FixtureContext(BaseModel):
    fixture_id: int
    home_team: str
    away_team: str
    league: str | None = None
    kickoff_at: datetime | None = None
    data_source: Literal["provider", "demo", "unknown"] = "unknown"


class FixtureFeatures(BaseModel):
    model_config = ConfigDict(extra="ignore")

    fixture: FixtureContext
    home: TeamFeatures = Field(default_factory=TeamFeatures)
    away: TeamFeatures = Field(default_factory=TeamFeatures)
    h2h: HeadToHead = Field(default_factory=HeadToHead)
    league: LeagueContext = Field(default_factory=LeagueContext)
    market: MarketFeatures = Field(default_factory=MarketFeatures)


class PredictRequest(BaseModel):
    fixtures: list[FixtureFeatures] = Field(min_length=1, max_length=50)


class OutcomePrediction(BaseModel):
    code: str
    label: str
    probability: float = Field(ge=0, le=100)
    confidence: Confidence
    explanation: str


class MarketPrediction(BaseModel):
    code: str
    name: str
    category: str
    outcomes: list[OutcomePrediction]


class FixturePrediction(BaseModel):
    fixture_id: int
    model_version: str
    experimental: bool
    data_quality: float
    expected_goals: dict[str, float]
    markets: list[MarketPrediction]


class PredictResponse(BaseModel):
    predictions: list[FixturePrediction]
    model: dict[str, object]


class TrainingMatch(BaseModel):
    fixture_id: int | None = None
    kickoff_at: datetime | None = None
    features: FixtureFeatures
    home_goals: int = Field(ge=0, le=15)
    away_goals: int = Field(ge=0, le=15)
    ht_home_goals: int | None = Field(default=None, ge=0, le=15)
    ht_away_goals: int | None = Field(default=None, ge=0, le=15)


class TrainRequest(BaseModel):
    matches: list[TrainingMatch] = Field(min_length=20)
    notes: str | None = None


class TrainResponse(BaseModel):
    trained: bool
    samples: int
    version: str
    metrics: dict[str, float | int | str | None]
    message: str


class BacktestRequest(BaseModel):
    matches: list[TrainingMatch] = Field(min_length=30)
    folds: int = Field(default=4, ge=2, le=8)


class BacktestFold(BaseModel):
    fold: int
    train_samples: int
    test_samples: int
    outcome_accuracy: float
    outcome_log_loss: float
    poisson_log_loss: float
    goals_mae: float
    poisson_goals_mae: float
    brier_score: float
    poisson_brier_score: float


class BacktestResponse(BaseModel):
    samples: int
    folds: list[BacktestFold]
    aggregate: dict[str, float | int]
    message: str


class ModelInfo(BaseModel):
    version: str
    trained: bool
    trained_at: str | None
    samples: int | None
    minimum_samples: int
    metrics: dict[str, float | int | str | None]
    experimental: bool


class HealthResponse(BaseModel):
    status: str
    service: str
    version: str
    model_loaded: bool
    model_version: str
