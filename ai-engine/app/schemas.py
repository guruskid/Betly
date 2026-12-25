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
    free_throws_for: float | None = Field(default=None, ge=0)
    free_throws_against: float | None = Field(default=None, ge=0)
    free_throw_matches: int = Field(default=0, ge=0)
    recent_free_throws_for: float | None = Field(default=None, ge=0)
    rally_points_for: float | None = Field(default=None, ge=0)
    rally_points_against: float | None = Field(default=None, ge=0)
    rally_matches: int = Field(default=0, ge=0)
    recent_rally_points_for: float | None = Field(default=None, ge=0)
    first_game_points_for: float | None = Field(default=None, ge=0)
    first_game_points_against: float | None = Field(default=None, ge=0)
    first_game_matches: int = Field(default=0, ge=0)
    recent_first_game_points_for: float | None = Field(default=None, ge=0)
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
    avg_home_goals: float = Field(default=1.62, ge=0, le=1000)
    avg_away_goals: float = Field(default=1.32, ge=0, le=1000)
    avg_total_goals: float = Field(default=2.94, ge=0, le=2000)
    home_win_rate: float | None = Field(default=None, ge=0, le=1)
    draw_rate: float | None = Field(default=None, ge=0, le=1)
    over_2_5_rate: float | None = Field(default=None, ge=0, le=1)
    btts_rate: float | None = Field(default=None, ge=0, le=1)
    avg_total_free_throws: float | None = Field(default=None, ge=0, le=300)
    avg_total_table_tennis_points: float | None = Field(default=None, ge=0, le=500)
    avg_total_first_game_points: float | None = Field(default=None, ge=0, le=100)
    sample_size: int = Field(default=0, ge=0)


class MarketFeatures(BaseModel):
    available: bool = False
    home_probability: float | None = Field(default=None, ge=0, le=1)
    draw_probability: float | None = Field(default=None, ge=0, le=1)
    away_probability: float | None = Field(default=None, ge=0, le=1)
    over_2_5_probability: float | None = Field(default=None, ge=0, le=1)
    overround: float | None = Field(default=None, ge=0, le=10)
    home_odds: float | None = Field(default=None, gt=1, le=1000)
    draw_odds: float | None = Field(default=None, gt=1, le=1000)
    away_odds: float | None = Field(default=None, gt=1, le=1000)
    closing_home_odds: float | None = Field(default=None, gt=1, le=1000)
    closing_draw_odds: float | None = Field(default=None, gt=1, le=1000)
    closing_away_odds: float | None = Field(default=None, gt=1, le=1000)
    point_spread_line: float | None = Field(default=None, ge=-100, le=100)
    points_total_line: float | None = Field(default=None, ge=0, le=1000)
    home_team_points_line: float | None = Field(default=None, ge=0, le=500)
    away_team_points_line: float | None = Field(default=None, ge=0, le=500)
    free_throws_total_line: float | None = Field(default=None, ge=0, le=300)
    first_leg_checkout_under_probability: float | None = Field(default=None, ge=0, le=1)
    first_leg_checkout_line: float | None = Field(default=None, ge=0, le=500)
    boxing_total_rounds_line: float | None = Field(default=None, ge=0, le=20)
    boxing_total_rounds_over_probability: float | None = Field(default=None, ge=0, le=1)
    boxing_goes_distance_yes_probability: float | None = Field(default=None, ge=0, le=1)


class FixtureContext(BaseModel):
    fixture_id: int
    home_team: str
    away_team: str
    league: str | None = None
    sport: str = "football"
    kickoff_at: datetime | None = None
    data_source: Literal["provider", "demo", "unknown"] = "unknown"
    pipeline: Literal["pre_match", "in_play"] = "pre_match"
    event_timestamp: datetime | None = None
    round: str | None = None
    tournament: str | None = None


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
    pipeline: Literal["pre_match", "in_play"] = "pre_match"


class OutcomePrediction(BaseModel):
    code: str
    label: str
    probability: float = Field(ge=0, le=100)
    confidence: Confidence
    explanation: str
    line: float | None = None
    predicted_value: float | None = None
    residual_std: float | None = None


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
    prediction_timestamp: datetime | None = None
    features: FixtureFeatures
    home_goals: int = Field(ge=0, le=1000)
    away_goals: int = Field(ge=0, le=1000)
    ht_home_goals: int | None = Field(default=None, ge=0, le=1000)
    ht_away_goals: int | None = Field(default=None, ge=0, le=1000)
    stats: dict[str, float | int | None] = Field(default_factory=dict)


class TrainRequest(BaseModel):
    sport: str = "football"
    matches: list[TrainingMatch] = Field(min_length=20)
    notes: str | None = None


class CompareRequest(BaseModel):
    sport: str = "football"
    market: str = "match_result"
    algorithms: list[str] | None = None
    matches: list[TrainingMatch] = Field(min_length=20)
    folds: int = Field(default=4, ge=2, le=8)
    calibration_method: str = "auto"


class CandidateTrainingRequest(BaseModel):
    sport: str = "football"
    market: str = "match_result"
    algorithms: list[str] | None = None
    matches: list[TrainingMatch] = Field(min_length=20)
    notes: str | None = None
    hyperparameters: dict[str, object] | None = None
    calibration_method: str = "auto"
    min_eval_samples: int | None = Field(default=None, ge=5, le=100000)


class TuneRequest(BaseModel):
    sport: str = "football"
    market: str = "match_result"
    algorithm: str = "xgboost"
    matches: list[TrainingMatch] = Field(min_length=20)


class EnsembleRequest(BaseModel):
    sport: str = "football"
    market: str = "match_result"
    name: str = "Sport ensemble"
    method: str = "weighted_probability_average"
    member_ids: list[str] = Field(min_length=2)
    matches: list[TrainingMatch] = Field(min_length=20)
    min_eval_samples: int | None = Field(default=None, ge=5, le=100000)


class PromoteRequest(BaseModel):
    model_id: str
    approved_by: str
    reason: str | None = None


class RejectRequest(BaseModel):
    model_id: str
    rejected_by: str
    reason: str | None = None


class RollbackRequest(BaseModel):
    sport: str
    market: str = "match_result"
    rolled_back_by: str
    reason: str | None = None
    target_model_id: str | None = None


class FeedbackRequest(BaseModel):
    model_id: str
    rows: list[dict[str, object]] = Field(min_length=1)


class TrainResponse(BaseModel):
    trained: bool
    samples: int
    version: str
    metrics: dict[str, float | int | str | None]
    message: str
    promoted: bool = True
    active_version: str | None = None
    promotion_reason: str | None = None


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


class AnalysisOutcome(BaseModel):
    code: str
    label: str
    probability: float = Field(ge=0, le=100)


class AnalysisMarket(BaseModel):
    code: str
    name: str
    outcomes: list[AnalysisOutcome]


class AnalysisPrediction(BaseModel):
    """Trusted model output produced by Betly, not by the language model."""

    model_version: str
    experimental: bool = True
    data_quality: float | None = Field(default=None, ge=0, le=1)
    expected_goals: dict[str, float] = Field(default_factory=dict)
    markets: list[AnalysisMarket] = Field(default_factory=list)


class AnalysisRequest(BaseModel):
    features: FixtureFeatures
    prediction: AnalysisPrediction


class AnalysisTeamText(BaseModel):
    model_config = ConfigDict(extra="ignore")

    home: str = ""
    away: str = ""


class AnalysisMarketNote(BaseModel):
    model_config = ConfigDict(extra="ignore")

    market_code: str = ""
    market_name: str = ""
    assessment: str = ""
    confidence_note: str = ""


class AnalysisDataQuality(BaseModel):
    model_config = ConfigDict(extra="ignore")

    status: Literal["good", "limited", "poor"] = "limited"
    missing_information: list[str] = Field(default_factory=list)


class MatchAnalysis(BaseModel):
    """The only shape the LLM is allowed to fill.

    Deliberately contains no probability, scoreline or fixture-id fields:
    those are populated from trusted application data. ``extra="ignore"``
    drops any attempt by the model to add them.
    """

    model_config = ConfigDict(extra="ignore")

    summary: str = ""
    team_analysis: AnalysisTeamText = Field(default_factory=AnalysisTeamText)
    market_analysis: list[AnalysisMarketNote] = Field(default_factory=list)
    model_agreement: str = ""
    model_disagreement: list[str] = Field(default_factory=list)
    data_quality: AnalysisDataQuality = Field(default_factory=AnalysisDataQuality)
    risks: list[str] = Field(default_factory=list)
    recommended_review: bool = False
    explanation: str = ""


class AnalysisOutcomeVector(BaseModel):
    home: float | None = None
    draw: float | None = None
    away: float | None = None


class AnalysisEvidence(BaseModel):
    statistical: AnalysisOutcomeVector | None = None
    machine_learning: AnalysisOutcomeVector | None = None
    ensemble: AnalysisOutcomeVector | None = None
    expected_goals: dict[str, float] = Field(default_factory=dict)
    statistical_expected_goals: dict[str, float] = Field(default_factory=dict)
    disagreement: list[str] = Field(default_factory=list)
    missing_information: list[str] = Field(default_factory=list)
    data_quality: str = "limited"
    market_glossary: dict[str, str] = Field(default_factory=dict)


class AnalysisMeta(BaseModel):
    attempted: bool = False
    model: str | None = None
    latency_ms: int | None = None
    cached: bool = False
    error_code: str | None = None
    prompt_tokens: int | None = None
    completion_tokens: int | None = None


class AnalysisResponse(BaseModel):
    fixture_id: int
    status: Literal["completed", "fallback", "disabled"]
    source: Literal["qwen", "deterministic"]
    generated_at: str
    analysis: MatchAnalysis
    evidence: AnalysisEvidence
    llm: AnalysisMeta = Field(default_factory=AnalysisMeta)


class OllamaHealthResponse(BaseModel):
    status: str
    enabled: bool
    model: str
    model_available: bool
    base_url: str
    latency_ms: int | None = None
    models: list[str] = Field(default_factory=list)
    error: str | None = None

