# Betly AI Engine

A small, versioned FastAPI service that turns leakage-safe football features into a consistent probability distribution across fourteen markets.

## Model

```
team form + goals + home/away splits + xG + standings + H2H + availability
goal difference + clean sheets + failed to score + over 2.5/BTTS rates
venue points-per-game + win rates + league scoring/draw/BTTS rates
position, PPG, rest, injury and goal-difference gaps
closing-market implied 1X2 probabilities + overround (when odds exist)
confirmed lineups: starters, rotation vs previous XI, key-player continuity
        │
        ▼
league-baseline shrinkage ──▶ attack & defence multipliers
        │
        ▼
Dixon–Coles adjusted bivariate Poisson score matrix
        │
        ├── 1X2, double chance, draw no bet
        ├── over/under 0.5–3.5, BTTS
        ├── half-time result, half-time goals, HT/FT
        ├── correct score (top six cells)
        └── corners/cards (only with reliable samples)
        │
        ▼
XGBoost regressors (goals) + classifier (1X2)
        │
        ▼
validation gate: blend only when log loss / MAE improves
```

- `app/mathmodel.py` — probability maths and market derivation.
- `app/model_store.py` — feature vector, XGBoost training, artifact persistence and blending.
- `app/predictor.py` — final matrix adjustment and response assembly.
- `app/main.py` — FastAPI endpoints.
- `app/schemas.py` — Pydantic request/response contracts.

The model remains **experimental** until the calibration sample reaches `AI_MIN_TRAINING_SAMPLES` and the dataset is not marked as demo data. This is explicit in both the API response and the Laravel UI.

The current production artifact was trained on **1,438 real matches** with regularised XGBoost hyperparameters. A four-fold walk-forward backtest beats the Poisson baseline on 1X2:

| Metric | ML | Poisson |
|---|---:|---:|
| Outcome accuracy | 50.63% | — |
| Outcome log loss | 1.0094 | 1.0243 |
| Goal MAE | 1.0137 | 1.0112 |

Production blending uses walk-forward weights, not a single tail split: ML currently contributes to 1X2 only. Goal predictions remain on the Poisson model because the ML regressors do not beat it consistently.

The blend weights remain deliberately small and are only applied when the out-of-sample validation gate improves on the Poisson model.

Live upcoming fixtures are enriched with current Bet9ja 1X2 and over/under odds before prediction generation:

```bash
php artisan betly:sync-market-odds --days=7 --limit=120
php artisan betly:generate-predictions --limit=50
```

The command runs every 30 minutes in the scheduler. If a fixture has no listed odds, the market features are explicitly flagged unavailable and fall back to neutral values instead of failing.

SportAPI is also the primary live fixture/scores provider when
`FOOTBALL_PROVIDER=sportapi`, so today's matches across its competitions appear
on the desk and stay updated through the live-score schedule. Lineups and
confirmed availability are provided by the same key:

```bash
php artisan betly:sync-sportapi --lineups --days=1 --window=120
php artisan betly:sync-sportapi --stats --finished-days=2
php artisan betly:sync-sportapi --backfill-lineups --history-days=14
```

The lineups command runs every 30 minutes for fixtures within two hours of kick-off, statistics are collected every three hours, and finished lineups are backfilled once a day so the training set accumulates confirmed XIs. Each fixture is only re-fetched when its previous attempt failed, which keeps the free API budget workable. An outage or missing key leaves `lineup_available` false while the rest of the model keeps working.

Features from a confirmed XI:

- `lineup_available`
- `starters`
- `previous_starter_continuity`
- `previous_starter_changes`
- `key_starter_continuity` (top five previous-minutes starters)

Lineup information is published before kick-off, so it is not leakage. When no lineup is available the engine uses neutral priors and the availability flag stays at zero.

## Run

```bash
python3 -m venv .venv
source .venv/bin/activate
pip install -r requirements.txt
uvicorn app.main:app --host 127.0.0.1 --port 8100
```

Health check: `GET /health`

Interactive docs: `http://127.0.0.1:8100/docs`

The optional Qwen3 review layer requires a local [Ollama](https://ollama.com) server:

```bash
ollama serve
ollama pull qwen3:4b
```

Copy `.env.example` to `.env` and set `OLLAMA_ENABLED=true` to enable it. The engine
still serves predictions when Ollama is stopped: `/analysis` falls back to a
deterministic summary built from the same evidence pack.

## Endpoints

| Method | Path | Purpose |
|---|---|---|
| GET | `/health` | Service/model health |
| GET | `/ai/health` | Ollama reachability, configured model and installed models |
| GET | `/model` | Version, samples, validation metrics, experimental flag |
| POST | `/predict` | Batch prediction for up to 50 fixtures |
| POST | `/analysis` | Review stored model output with Qwen3 (JSON only, validated) |
| POST | `/train` | Train/calibrate on historical matches |
| POST | `/backtest` | Leakage-safe walk-forward backtest; never writes an artifact |

### `POST /analysis`

Input is the trusted feature payload plus the probability output already stored
by Laravel. The model only writes prose; probabilities, fixture ids and market
names in the response come from the request, never from the language model.

```json
{
  "features": {"fixture": {"fixture_id": 12}, "home": {}, "away": {}},
  "prediction": {
    "model_version": "betly-xgb-1.0.0",
    "experimental": true,
    "data_quality": 0.72,
    "expected_goals": {"home": 1.62, "away": 1.18},
    "markets": [
      {"code": "match_result", "name": "Match Result", "outcomes": [
        {"code": "home", "label": "Home Win", "probability": 48.93}
      ]}
    ]
  }
}
```

The response contains `analysis` (validated prose), `evidence` (statistical,
XGBoost and ensemble vectors plus disagreements), and `llm` (attempt, latency,
cache hit, token counts, error code). It is never called on a page request: the
Laravel `GeneratePredictionAnalysisJob` owns it.

Output is rejected and replaced with the deterministic analysis when the model
returns empty or echoed JSON (`empty_analysis`) or quotes a percentage that was
not in the evidence pack (`invented_percentage`). Other codes include
`invalid_response`, `timeout`, `unavailable` and `disabled`.

CPU-only inference is slow. Keep `OLLAMA_MAX_CONCURRENCY=1`, `OLLAMA_NUM_THREAD`
at or below the vCPU count and `OLLAMA_MAX_OUTPUT_TOKENS` small so one call fits
inside `OLLAMA_TIMEOUT`.

### `POST /predict`

```json
{
  "fixtures": [
    {
      "fixture": {
        "fixture_id": 101,
        "home_team": "Arsenal",
        "away_team": "Chelsea",
        "league": "Premier League",
        "kickoff_at": "2026-12-10T18:00:00Z",
        "data_source": "provider"
      },
      "home": {
        "matches": 10, "wins": 6, "draws": 2, "losses": 2,
        "goals_for": 18, "goals_against": 9,
        "home_matches": 5, "home_goals_for": 11, "home_goals_against": 3,
        "away_matches": 5, "away_goals_for": 7, "away_goals_against": 6,
        "xg_for": 19.4, "xg_against": 10.1,
        "corners_for": 6.2, "corners_against": 4.4,
        "cards_for": 1.9, "cards_against": 2.1,
        "possession": 57.2, "rest_days": 4, "injuries": 1,
        "standing_position": 2, "points_per_game": 2.1
      },
      "away": { "...": "same shape" },
      "h2h": {
        "matches": 6, "home_wins": 3, "draws": 2, "away_wins": 1,
        "avg_total_goals": 2.7
      },
      "league": {
        "avg_home_goals": 1.52, "avg_away_goals": 1.18, "sample_size": 120
      }
    }
  ]
}
```

The response contains one `FixturePrediction` per fixture, with `expected_goals`, `data_quality`, `experimental`, `model_version` and a `markets` array. Each market contains outcomes with probability, confidence and a short explanation. Probabilities within a market are normalised; correct score returns the top six cells only.

### `POST /train`

```json
{
  "notes": "provider dataset",
  "matches": [
    {
      "fixture_id": 5001,
      "kickoff_at": "2025-08-10T14:00:00Z",
      "features": { "...": "same FixtureFeatures shape" },
      "home_goals": 2,
      "away_goals": 1,
      "ht_home_goals": 1,
      "ht_away_goals": 0
    }
  ]
}
```

At least 20 matches are required. `betly:train-ai` builds a far larger, leakage-safe dataset from finished fixtures, passing positions calculated progressively before each kick-off.

## Walk-forward backtest

Run the same historical dataset through rolling-origin validation:

```bash
php artisan betly:backtest-ai --real-only --folds=4
```

The engine trains on past matches and tests each following block. It reports:

- per-fold outcome accuracy
- ML vs Poisson log loss
- ML vs Poisson goal MAE
- aggregate metrics over all test samples

The backtest is read-only and never replaces the production model.

## Resilience

- Feature vectors are sanitised for NaN/inf and clipped before XGBoost.
- Corrupt model artifacts fall back to the previous `.backup` artifact.
- Failed or one-class training runs return a clear validation error instead of a 500.
- A single bad fixture no longer fails the whole prediction batch; the engine retries that fixture with the statistical model.
- The model schema version and feature count are checked before inference.

## Artifact

The trained model is stored at `artifacts/model.joblib` (configurable with `AI_MODEL_DIR`). The engine works without an artifact by using the statistical model, but predictions remain experimental. Artifact metadata includes:

- version and training timestamp,
- sample count,
- validation log loss and goal MAE for both ML and Poisson baselines,
- blend weights,
- demo-data flag.

## Tests

```bash
pip install -r requirements.txt
pytest -q
```

Tests cover score-matrix normalisation, Dixon–Coles adjustment, market consistency, corner/card omission, API health/prediction, and artifact training in a temporary directory.

## Notes and limits

- Football is noisy; a probability is not a guarantee.
- Late team news, referee effects and weather are not modelled.
- Corners and cards are only returned when both teams have recent statistics.
- Do not send bookmaker credentials to this service.
