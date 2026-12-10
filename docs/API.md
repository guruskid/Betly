# API Reference

Betly exposes a server-rendered web application and two internal JSON interfaces: the Laravel → FastAPI prediction contract and the football provider contract. This document also lists the public web routes used by the UI.

Base URLs in local development:

- Laravel: `http://localhost:8000`
- AI engine: `http://127.0.0.1:8100`

---

## 1. AI engine API

### `GET /health`

```json
{
  "status": "ok",
  "service": "Betly AI Engine",
  "version": "1.0.0",
  "model_loaded": true,
  "model_version": "betly-xgb-1.0.0"
}
```

### `GET /model`

```json
{
  "version": "betly-xgb-1.0.0",
  "trained": true,
  "trained_at": "2026-12-07T21:32:43+00:00",
  "samples": 336,
  "minimum_samples": 300,
  "metrics": {
    "validation_samples": 67,
    "outcome_accuracy": 0.2985,
    "outcome_log_loss": 1.3497,
    "poisson_log_loss": 1.079,
    "goals_mae": 0.9656,
    "poisson_goals_mae": 0.9896,
    "outcome_blend_weight": 0.0,
    "goals_blend_weight": 0.0485
  },
  "experimental": true
}
```

`experimental` is true when the sample is below the configured minimum or the training data was marked as demo data.

### `POST /predict`

Request: `{ "fixtures": FixtureFeatures[] }` (1–50 fixtures).

**FixtureFeatures**

| Field | Type | Notes |
|---|---|---|
| `fixture.fixture_id` | integer | Laravel fixture id |
| `fixture.home_team` / `away_team` | string | Display names |
| `fixture.kickoff_at` | ISO 8601 | Kick-off |
| `fixture.data_source` | `provider` \| `demo` \| `unknown` | Demo forces experimental |
| `home` / `away` | TeamFeatures | Rolling features before kick-off |
| `h2h` | HeadToHead | Optional, `matches=0` allowed |
| `league` | LeagueContext | League goal baselines and sample size |

**TeamFeatures**

`matches`, `wins`, `draws`, `losses`, `goals_for`, `goals_against`, `home_matches`, `home_goals_for`, `home_goals_against`, `away_matches`, `away_goals_for`, `away_goals_against`, optional `xg_for`, `xg_against`, `shots`, `shots_on_target`, `corners_for`, `corners_against`, `cards_for`, `cards_against`, `possession`, `rest_days`, `injuries`, `standing_position`, `points_per_game`.

**Response**

```json
{
  "predictions": [
    {
      "fixture_id": 101,
      "model_version": "betly-xgb-1.0.0",
      "experimental": true,
      "data_quality": 0.9,
      "expected_goals": { "home": 1.62, "away": 1.08, "total": 2.7 },
      "markets": [
        {
          "code": "match_result",
          "name": "Match Result",
          "category": "result",
          "outcomes": [
            {
              "code": "home",
              "label": "Home Win",
              "probability": 49.2,
              "confidence": "medium",
              "explanation": "Expected goals: ..."
            }
          ]
        }
      ]
    }
  ],
  "model": { "version": "betly-xgb-1.0.0", "experimental": true }
}
```

Market codes: `match_result`, `double_chance`, `draw_no_bet`, `over_under_0_5`, `over_under_1_5`, `over_under_2_5`, `over_under_3_5`, `btts`, `ht_result`, `ht_over_under_1_5`, `htft`, `correct_score`, `corners_over_under`, `cards_over_under`.

All probabilities are percentages. `correct_score` contains the top six scorelines. Corners/cards are omitted when either team lacks recent reliable statistics.

### `POST /train`

Requires at least 20 matches. If `AI_ENGINE_TRAIN_TOKEN` is set, send `X-Train-Token`.

```json
{
  "notes": "provider dataset",
  "matches": [
    {
      "fixture_id": 5001,
      "kickoff_at": "2025-08-10T14:00:00Z",
      "features": { "...": "FixtureFeatures" },
      "home_goals": 2,
      "away_goals": 1,
      "ht_home_goals": 1,
      "ht_away_goals": 0
    }
  ]
}
```

Response: `trained`, `samples`, `version`, `metrics`, `message`. Training uses a time-ordered holdout split; the artifact is written atomically. Machine-learning blending weights are zero when the statistical baseline performs better.

---

## 2. Football provider contract

`App\Services\Football\FootballProvider`:

```php
fixturesByDate(string $date): array
liveFixtures(): array
leagues(): array
standings(int $leagueProviderId, int $season): array
injuries(int $fixtureProviderId): array
fixtureStatistics(int $fixtureProviderId): ?array
odds(int $fixtureProviderId): ?array
isConfigured(): bool
```

`FootballDataOrgProvider` is the default and implements the football-data.org v4 shape (`matches`, `competitions`). `TheSportsDbProvider` and `ApiFootballProvider` remain selectable. Requests are cached for `FOOTBALL_CACHE_TTL` seconds and logged to `sports_api_logs` with endpoint, HTTP status, duration, query and a redacted excerpt. The active provider is bound in `AppServiceProvider`; swap it for another implementation without touching controllers.

football-data.org does not publish injuries, detailed match statistics or betting odds, so those provider methods return empty values for that driver. Historical training rows come from the Football-Data.co.uk CSV importer.

Required credentials (`.env`):

```dotenv
FOOTBALL_PROVIDER=football-data-org
FOOTBALL_DATA_ORG_KEY=
FOOTBALL_DATA_ORG_BASE_URL=https://api.football-data.org/v4
```

For API-Football or TheSportsDB:

```dotenv
FOOTBALL_PROVIDER=api-football
API_FOOTBALL_KEY=
API_FOOTBALL_BASE_URL=https://v3.football.api-sports.io

FOOTBALL_PROVIDER=thesportsdb
THESPORTSDB_API_KEY=123
THESPORTSDB_BASE_URL=https://www.thesportsdb.com/api/v1/json
```

---

## 3. Bookmaker driver contract

`App\Services\Bookmakers\BookmakerDriver`:

```php
slug(): string
name(): string
supportsDirectBooking(BookmakerIntegration $integration): bool
createBooking(BettingSlip $slip, BookmakerIntegration $integration): BookingResult
buildPayload(BettingSlip $slip, BookmakerIntegration $integration): array
manualInstructions(BookmakerIntegration $integration): string
```

Registered drivers: `SportyBetDriver`, `Bet9jaDriver` and `BetKingDriver`. None of these operators exposes a public booking-code API; direct mode is only for authorised partner credentials.

`BookingResult` statuses: `confirmed`, `pending`, `manual`, `failed`.

Direct booking request shape:

```
POST {api_base_url}{booking_path}
X-API-Key: {decrypted api_key}
X-API-Secret: {decrypted api_secret}

{
  "bookmaker": "sportybet",
  "client_reference": "{slip uuid}",
  "currency": "NGN",
  "selections": [
    {
      "event": "Arsenal vs Chelsea",
      "market": "Match Result",
      "selection": "Home Win",
      "bookmaker_selection_code": "1",
      "probability": 58.4
    }
  ]
}
```

The code is read from the configured `code_path` (default `data.booking_code`) and a successful direct response is persisted in `bookmaker_booking_codes`. Without credentials/authorised access, the driver returns a manual fallback and **no code**. There is no code generation path outside a successful bookmaker response.

Configuration fields are managed in **Admin → Operations → Bookmakers**; keys are encrypted with Laravel's `encrypted` cast.

---

## 4. Web routes

### Public

| Method | Path | Description |
|---|---|---|
| GET | `/` | Homepage / model sheet |
| GET | `/predictions` | Feed with `q`, `league`, `date`, `market`, `confidence`, `custom_date` |
| GET | `/predictions/{fixture}` | Match analysis |
| GET | `/markets` | Market reference |
| GET | `/results` | Settled record, filters, charts |
| GET | `/bookmakers` | Slip transfer guide |
| GET | `/builder` | Prediction builder |
| POST | `/builder/add/{prediction}` | Add selection (session) |
| POST | `/builder/remove/{prediction}` | Remove selection |
| POST | `/builder/clear` | Clear selections |
| POST | `/builder/create-slip` | Create slip (`bookmaker`) |
| GET | `/slip/{share_token}` | Private slip view |
| POST | `/slip/{share_token}/generate-code` | Attempt bookmaker code |
| GET | `/slip/{share_token}/selections.txt` | Download selection list |
| GET | `/how-it-works` | Methodology |
| GET | `/responsible-gambling` | Responsible gambling |

### Auth

`GET/POST /login`, `GET/POST /register`, `GET/POST /forgot-password`, `GET/POST /reset-password/{token}`, `POST /logout`, verification endpoints.

### Member (`auth`, `verified`)

`GET /dashboard`, `/dashboard/history`, `/dashboard/saved`, `/dashboard/slips`; `POST/DELETE /dashboard/saved/{prediction}`; profile update/password endpoints under `auth`.

### Admin (`auth`, `admin`)

All under `/admin`: users, leagues, teams, fixtures, markets, predictions, results/settlement, accuracy, AI engine, football provider, bookmakers, logs, settings.

---

## 5. Errors and rate limits

- Web validation failures redirect with field errors.
- AI engine returns `422` for invalid feature payloads and `500` for unexpected failures; Laravel catches, logs, and marks the affected fixture with an error.
- Provider failures are logged and surfaced in the admin integration page.
- Login: 6 requests/minute per IP; builder actions: 30/minute; code generation: 10/minute; verification resend: 6/minute.
- AI training token protects the `/train` endpoint when configured.
