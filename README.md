# Betly — Football Intelligence

Betly is a football analytics platform built with Laravel 13, Blade, Tailwind CSS 4, Alpine.js and a versioned Python/FastAPI prediction engine. It publishes transparent probabilities across fourteen betting markets, keeps an immutable public prediction record, and prepares SportyBet/Bet9ja/BetKing selection slips without ever fabricating a booking code.

The interface is a clean light sports product: warm cream canvas, crisp white cards, charcoal type, grass-green accents, strong sans-serif headings and compact data labels. It is deliberately closer to a modern sports app than a glowing "AI dashboard".

---

## 1. Feature overview

**Public**
- Editorial homepage with model sheet, today's predictions, top picks, upcoming fixtures, market guide, platform record and responsible-gambling notice.
- Prediction feed with search, league, date, market and confidence filters.
- Detailed match analysis: model call, full probability board, market charts, recent form, head-to-head, standings, match statistics and value indicators when odds exist.
- Market guide and public results/accuracy page with settled-only history by default and pending/pick filters.
- Prediction builder with session-based selections, one market per fixture, bookmaker-branded slip generation, copy-ready manual transfer list and private share link.
- SportyBet, Bet9ja and BetKing integration architecture. A code is displayed **only** when an authorised bookmaker API confirms it.
- Responsible gambling, methodology and 18+ pages.

**Accounts**
- Registration, login, logout, password reset, email verification.
- Dashboard with saved predictions, builder count, personal record, slips and recommended picks.
- Saved predictions, personal history, betting slips, profile and password settings.

**Mobile API**
- Versioned JSON endpoints under `/api/v1/mobile`.
- Public bootstrap, fixture, prediction history and booking-code analysis payloads.
- Short-lived two-factor login challenges and expiring bearer tokens stored as SHA-256 hashes.
- Authenticated profile, notification and saved-prediction endpoints.
- All prediction responses use `PlanAccessService`, so free clients do not receive premium market data.

Mobile clients should send `Authorization: Bearer <access_token>` for authenticated requests. Login is `POST /api/v1/mobile/auth/login`; accounts with two-factor authentication receive a 202 response containing `challenge_id`, which is submitted with the authenticator or recovery code to `POST /api/v1/mobile/auth/two-factor`. The raw access token is returned only once.

**Admin**
- Control centre with platform statistics, engine status and charts.
- User, league, team and fixture management.
- Market configuration, AI prediction review/generation, result settlement and accuracy reporting.
- AI engine controls, football provider status/sync, bookmaker integration configuration (API keys encrypted at rest).
- System/API logs and editable platform settings.

**AI engine**
- Dixon–Coles adjusted bivariate Poisson goal model.
- XGBoost goal regressors and 1X2 classifier trained on leakage-safe historical features.
- Validation-gated blending: machine learning is used only when it improves log loss/MAE over the statistical baseline.
- Probabilities for 1X2, double chance, draw no bet, over/under 0.5–3.5, BTTS, half-time result, half-time goals, HT/FT, correct score, corners and cards.
- Explicit `experimental` flag when calibration data is insufficient or demo data is in use.
- Model artifact and training endpoint; model never invents a result, only a distribution.

---

## 2. Architecture

```
┌─────────────────────────────┐        HTTP/JSON        ┌──────────────────────────────┐
│ Laravel 13 (PHP 8.5)        │ ──────────────────────▶ │ FastAPI prediction engine    │
│                             │                          │ Python 3.14                   │
│ · Blade + Alpine + Tailwind │ ◀────────────────────── │ Dixon–Coles + XGBoost         │
│ · Auth / policies           │   probabilities          │ Trained model artifact        │
│ · Prediction persistence    │                          └──────────────────────────────┘
│ · Settlement & history      │
│ · Builder / bookmaker flow  │        HTTPS              ┌──────────────────────────────┐
│ · Admin console             │ ──────────────────────▶ │ API-Football compatible       │
└──────────────┬──────────────┘                          │ provider (optional)           │
               │                                         └──────────────────────────────┘
               │ MySQL 8
               ▼
┌─────────────────────────────┐
│ Users, leagues, teams,      │
│ fixtures, form, predictions │
│ results, history, slips,    │
│ integrations, logs, settings│
└─────────────────────────────┘
```

- **Cache / queue:** Laravel's cache and queue abstractions. Local development uses the database driver; production can use Redis (`CACHE_STORE=redis`, `QUEUE_CONNECTION=redis`). `predis/predis` is installed.
- **Scheduler:** `routes/console.php` schedules provider sync, prediction generation and settlement.
- **Data source:** API-Football provider interface. With no key the app runs a clearly labelled sample dataset. No runtime fixtures are hardcoded.
- **History integrity:** published recommended picks are snapshotted as `pending`; settlement only fills the result/status. Pick data is never rewritten after settlement. Void outcomes are excluded from accuracy.

---

## 3. Requirements

- PHP 8.3+ (tested on 8.5) with `pdo_mysql`, `mbstring`, `intl`, `gd`, `bcmath`, `zip`.
- Composer 2.
- MySQL 8+ (or MariaDB compatible).
- Python 3.12+ (tested on 3.14) for the AI engine.
- Optional: Redis 7+ for production cache/queues.
- No Node.js or npm build step: compiled CSS/JS ships in `public/assets`.

---

## 4. Installation

### 4.1 Backend

```bash
composer install
cp .env.example .env
php artisan key:generate
```

Create a database and update `.env`:

```dotenv
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=betly
DB_USERNAME=betly
DB_PASSWORD=your-password

APP_TIMEZONE=Africa/Lagos
SESSION_DRIVER=database
CACHE_STORE=database
QUEUE_CONNECTION=database
```

Run migrations and the transparent demo dataset:

```bash
php artisan migrate --seed
```

Demo accounts (change immediately outside local development):

| Role | Email | Password |
|---|---|---|
| Admin | `admin@betly.test` | `Admin@12345` |
| Member | `demo@betly.test` | `Demo@12345` |

Admin credentials can be overridden with `ADMIN_NAME`, `ADMIN_EMAIL`, `ADMIN_PASSWORD` before seeding.

### 4.2 Frontend

The compiled stylesheet and JavaScript ship in `public/assets/` and are loaded directly by the Blade layouts. There is no npm or Vite build step — deploy the files as-is.

### 4.3 AI engine

```bash
cd ai-engine
python3 -m venv .venv
source .venv/bin/activate
pip install -r requirements.txt
cp .env.example .env    # optional
uvicorn app.main:app --host 127.0.0.1 --port 8100
```

In another terminal, point Laravel at the engine and generate predictions:

```bash
cd ..
php artisan betly:train-ai
php artisan betly:generate-predictions --limit=48
```

The engine falls back to the statistical Poisson model when no artifact exists, but the trained model is included at `ai-engine/artifacts/model.joblib` for the demo dataset. Retrain any time from the admin AI page or with `betly:train-ai`.

Add to `.env`:

```dotenv
AI_ENGINE_URL=http://127.0.0.1:8100
AI_ENGINE_ENABLED=true
AI_ENGINE_TRAIN_TOKEN=change-me-long-random-value
```

If `AI_ENGINE_TRAIN_TOKEN` is set, the training endpoint requires the matching `X-Train-Token` header. Laravel sends it automatically.

### 4.4 Local processes

```bash
php artisan serve
php artisan queue:work
php artisan schedule:work
```

Or run the bundled composer dev script if available:

```bash
composer run dev
```

---

## 5. Football data provider

Betly uses **football-data.org v4** (`app/Services/Football/FootballDataOrgProvider.php`) as the default live provider. It returns complete, consistent fixtures and final results for the major leagues and the Champions League on the free tier, which gives the model cleaner labels than the public TheSportsDB feed. Historical training rows come from the richer Football-Data.co.uk CSV dataset, including closing odds.

Add credentials to `.env`:

```dotenv
FOOTBALL_PROVIDER=football-data-org
FOOTBALL_DATA_ORG_KEY=your-token
FOOTBALL_DATA_ORG_BASE_URL=https://api.football-data.org/v4
FOOTBALL_SEASON=2026
FOOTBALL_CACHE_TTL=900
FOOTBALL_DEMO_SEED=true
```

Get a free token at [football-data.org/client/register](https://www.football-data.org/client/register). The free tier allows 10 requests per minute, so cached syncs are used.

Then sync from the admin **Football API** page or:

```bash
php artisan football:import-football-data-org --season=2026
php artisan betly:sync-football
php artisan betly:sync-football --details
php artisan betly:generate-predictions
```

For model training, import several seasons of results and closing odds:

```bash
php artisan football:import-training --from=2018 --to=2025 --train
```

Every provider request is written to `sports_api_logs` with status, duration and an excerpt. football-data.org does not publish injuries, detailed match statistics or betting odds, so those provider methods return empty values; the model uses the stored history, form and CSV training data instead.

Other drivers remain available:

```dotenv
# Optional alternatives
FOOTBALL_PROVIDER=api-football
API_FOOTBALL_KEY=
API_FOOTBALL_BASE_URL=https://v3.football.api-sports.io

# or the public, rate-limited feed
FOOTBALL_PROVIDER=thesportsdb
THESPORTSDB_API_KEY=123
THESPORTSDB_BASE_URL=https://www.thesportsdb.com/api/v1/json
```

If no key is configured, the application stays in demo mode. The homepage and result pages label this explicitly. Demo fixtures live only in the seeder and are never used as a runtime fallback for provider data.

---

## 6. Bookmaker integrations

Core rule: **Betly never fabricates a booking code.** A code appears only when an authorised bookmaker API confirms it.

- `app/Services/Bookmakers/BookmakerManager.php` resolves modular drivers.
- `SportyBetDriver`, `Bet9jaDriver` and `BetKingDriver` map platform markets to bookmaker-facing selection codes.
- If `supportsAuthorisedBooking()` is false, the result is a clearly labelled manual transfer fallback with:
  - copy-ready selection list,
  - downloadable `.txt`,
  - private share URL,
  - direct link to the bookmaker.
- If partner credentials and direct booking are configured, the driver posts to `api_base_url + booking_path`, reads the code at the configured response path, and only marks the slip confirmed when the response contains it.
- API keys/secrets are encrypted at rest (`encrypted` cast). Configure them in **Admin → Operations → Bookmakers**.

Bet9ja, BetKing and SportyBet create real guest booking codes through their public flows. Betly matches each selection to the bookmaker feed, verifies the returned code, and falls back to a manual transfer list when a selection is not listed.

---

## 7. Prediction lifecycle

1. `SyncFootballDataJob` updates fixtures, live scores and results (every 15 minutes).
2. `GeneratePredictionsJob` builds leakage-safe features and calls the FastAPI engine (every 30 minutes).
3. Recommended outcomes are persisted, and a `prediction_history` snapshot is created with status **Pending**.
4. Predictions lock at kick-off (`locked_at`).
5. `SettlePredictionsJob` settles finished fixtures (every 10 minutes); the pending history record becomes Won/Lost/Void, and the snapshot gets the actual outcome/score. Settled records are immutable.
6. Analytics are computed from public recommended history only. Void outcomes are excluded from accuracy.

Manual commands:

```bash
php artisan betly:generate-predictions --limit=48 --force
php artisan betly:settle-predictions
php artisan betly:train-ai
php artisan betly:sync-football --details
```

---

## 8. Design system

- **Canvas:** warm cream `#f4f2ec`.
- **Surfaces:** white cards with soft 1px warm-gray borders and shallow shadows.
- **Type:** Instrument Sans for display and UI, JetBrains Mono for compact data labels.
- **Accent:** grass green `#1f7a4d`; charcoal `#1c1e19`; restrained ochre/slate for secondary data.
- **Structure:** clean sports layout, strong team crests, numbered sections, compact tables and clear probability bars.
- **Motion:** short opacity/translate entrance only; respects `prefers-reduced-motion`.
- **Charts:** Chart.js with muted palette and customised empty states.

Reusable Blade components live in `resources/views/components` (`match-card`, `stat-card`, `probability-bar`, `confidence-badge`, `team-crest`, `empty-state`, `section-heading`, toasts).

---

## 9. Testing

Laravel feature tests use a separate MySQL database (`betly_test`). Create it and grant the app user access, then:

```bash
php artisan test --compact
vendor/bin/pint --format agent
```

Coverage includes:
- public pages, filters and match analysis,
- registration, login, verification, admin guard,
- builder → slip → manual fallback (asserting no code is fabricated),
- prediction engine persistence and market filtering,
- pending → settled prediction history immutability,
- settlement across result, goals, BTTS, correct score and DNB,
- analytics breakdowns,
- admin CRUD, AI settings, bookmaker configuration and platform settings.

AI engine tests:

```bash
cd ai-engine
.venv/bin/pytest -q
```

---

## 10. Security and operations

- API keys and bookmaker secrets are environment variables or encrypted database fields; never logged.
- Laravel validation on all write paths; admin routes protected by the `admin` middleware.
- Login and builder actions are rate-limited.
- Football API calls are cached and logged with redacted request metadata.
- Prediction history is append-only after settlement.
- Run `php artisan config:cache route:cache view:cache` in production.
- Use HTTPS; set `APP_ENV=production`, `APP_DEBUG=false`, a strong `APP_KEY`, and a real mail provider.
- Configure queue workers and the scheduler under Supervisor/systemd.

See [docs/DEPLOYMENT.md](docs/DEPLOYMENT.md) and [docs/API.md](docs/API.md).

---

## 11. Responsible gambling

Betly is an analytics platform, not a bookmaker. It does not accept stakes, hold funds or pay winnings. Probabilities are estimates, not guarantees. Every public page carries an 18+ notice and a link to support resources. Never stake money you cannot afford to lose.

---

## 12. License

This project is provided for evaluation and further development. Third-party data and bookmaker integrations are subject to their own terms and licensing. Obtain authorised API access before enabling direct booking-code creation.
