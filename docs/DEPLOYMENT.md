# Betly VPS Deployment Guide (Ubuntu 24.04 LTS)

This guide installs Betly on a clean Ubuntu VPS and leaves it running automatically:

- Nginx + PHP-FPM serving Laravel
- MySQL 8 database
- Redis for cache, sessions and scheduler locks
- Database-backed Laravel queues
- Supervisor-managed queue workers
- Supervisor-managed FastAPI AI engine
- Cron-driven Laravel scheduler
- Automatic fixture sync, prediction generation, settlement and **daily model training**
- Weekly walk-forward backtest
- TLS, firewall, backups and basic monitoring

> This replaces the old short deployment note. Replace every `REPLACE_...` placeholder and `betly.example.com` before running commands.

---

## 1. Recommended server

| Item | Minimum | Recommended |
|---|---:|---:|
| CPU | 2 vCPU | 4 vCPU |
| RAM | 2 GB + 2 GB swap | 4 GB |
| Disk | 40 GB SSD | 80 GB SSD |
| OS | Ubuntu 24.04 LTS | Ubuntu 24.04 LTS |

The AI engine uses XGBoost and can use several CPU threads during training. A 2 GB server works with swap for light use, but 4 GB is the safe production baseline.

You need:

- Root or sudo access
- A domain whose DNS `A` record points to the VPS
- A SportAPI key (`SPORTAPI_KEY`)
- Optional: Paystack and/or Bachs keys, SMTP credentials, VAPID keys

Ports `22`, `80` and `443` must be reachable. MySQL (`3306`), Redis (`6379`) and the AI engine (`8100`) must stay private.

---

## 2. First login and hardening

```bash
sudo apt update
sudo apt upgrade -y
sudo timedatectl set-timezone Africa/Lagos
```

Create a non-root deployment/service user:

```bash
sudo adduser --disabled-password --gecos "" betly
sudo usermod -aG sudo betly   # optional; remove if betly should not administer the server
```

Copy your SSH key to the deployment user if you want to deploy as `betly` directly:

```bash
sudo mkdir -p /home/betly/.ssh
sudo cp /root/.ssh/authorized_keys /home/betly/.ssh/authorized_keys 2>/dev/null || true
sudo chown -R betly:betly /home/betly/.ssh
sudo chmod 700 /home/betly/.ssh
sudo chmod 600 /home/betly/.ssh/authorized_keys
```

Verify you can log in as `betly` before disabling password/root login.

### SSH hardening

Create `/etc/ssh/sshd_config.d/99-betly-hardening.conf`:

```sshconfig
PermitRootLogin no
PasswordAuthentication no
PubkeyAuthentication yes
```

Then:

```bash
sudo sshd -t
sudo systemctl restart ssh
```

Do not do this until key-based login is confirmed.

### Firewall

```bash
sudo apt install -y ufw
sudo ufw allow OpenSSH
sudo ufw allow 'Nginx Full'
sudo ufw --force enable
sudo ufw status
```

### Swap (recommended on 2 GB servers)

```bash
sudo fallocate -l 2G /swapfile
sudo chmod 600 /swapfile
sudo mkswap /swapfile
sudo swapon /swapfile
echo '/swapfile none swap sw 0 0' | sudo tee -a /etc/fstab
echo 'vm.swappiness=10' | sudo tee /etc/sysctl.d/99-betly-swap.conf
sudo sysctl --system
```

### Fail2ban and unattended upgrades

```bash
sudo apt install -y fail2ban unattended-upgrades
sudo systemctl enable --now fail2ban
sudo dpkg-reconfigure --priority=low unattended-upgrades
```

---

## 3. Install system packages

```bash
sudo apt install -y software-properties-common curl git unzip ca-certificates
sudo add-apt-repository -y ppa:ondrej/php
sudo apt update
```

The application requires PHP `^8.3`. This guide uses PHP 8.5. If your package mirror does not provide 8.5, replace `8.5` with `8.4` or `8.3` everywhere below.

```bash
PHP_VERSION=8.5

sudo apt install -y \
  nginx mysql-server redis-server supervisor \
  certbot python3-certbot-nginx \
  php${PHP_VERSION}-fpm php${PHP_VERSION}-cli php${PHP_VERSION}-mysql \
  php${PHP_VERSION}-mbstring php${PHP_VERSION}-xml php${PHP_VERSION}-curl \
  php${PHP_VERSION}-zip php${PHP_VERSION}-intl php${PHP_VERSION}-bcmath \
  php${PHP_VERSION}-gd php${PHP_VERSION}-opcache \
  python3 python3-venv python3-pip build-essential libgomp1
```

**No Node.js is required.** Betly has no Vite/npm build step. The compiled CSS and JavaScript live in `public/assets`.

Install Composer:

```bash
curl -sS https://getcomposer.org/installer -o /tmp/composer-setup.php
sudo php /tmp/composer-setup.php --install-dir=/usr/local/bin --filename=composer
composer --version
```

---

## 4. MySQL

```bash
sudo mysql_secure_installation
```

Create the database and user:

```bash
sudo mysql
```

```sql
CREATE DATABASE betly CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'betly'@'127.0.0.1' IDENTIFIED BY 'REPLACE_DB_PASSWORD';
GRANT ALL PRIVILEGES ON betly.* TO 'betly'@'127.0.0.1';
FLUSH PRIVILEGES;
EXIT;
```

Test:

```bash
mysql -h 127.0.0.1 -u betly -p betly -e "SELECT 1;"
```

Optional tuning in `/etc/mysql/mysql.conf.d/mysqld.cnf`:

```ini
[mysqld]
innodb_buffer_pool_size = 1G
innodb_log_file_size = 256M
max_connections = 100
```

Adjust `innodb_buffer_pool_size` to about 25–40% of RAM. Restart MySQL after changes:

```bash
sudo systemctl restart mysql
```

---

## 5. Redis

Redis is used for cache, sessions and scheduler locks. Queues stay on the database in this guide, which avoids losing queued jobs when Redis evicts keys.

Edit `/etc/redis/redis.conf`:

```conf
bind 127.0.0.1 ::1
protected-mode yes
supervised systemd
```

A password is optional because Redis is loopback-only. If you set one, use it in `.env` later.

```bash
sudo systemctl enable --now redis-server
redis-cli ping
```

Expected: `PONG`.

---

## 6. Deploy the application

```bash
sudo mkdir -p /var/www
sudo chown betly:betly /var/www

sudo -u betly -H git clone REPLACE_GIT_REPOSITORY_URL /var/www/betly
cd /var/www/betly
```

If the repository is private, add a deploy key for `betly` first.

Install PHP dependencies:

```bash
sudo -u betly -H bash -lc 'cd /var/www/betly && composer install --no-dev --optimize-autoloader --no-interaction'
```

Create the environment file:

```bash
sudo -u betly -H bash -lc 'cd /var/www/betly && cp .env.example .env'
sudo -u betly -H bash -lc 'cd /var/www/betly && php artisan key:generate --force'
```

Set secure ownership:

```bash
sudo chown -R betly:betly /var/www/betly
sudo chmod 600 /var/www/betly/.env
sudo chmod -R 775 /var/www/betly/storage
sudo chmod -R 775 /var/www/betly/bootstrap/cache
```

### Production `.env`

Edit `/var/www/betly/.env` as `betly`:

```bash
sudo -u betly -H nano /var/www/betly/.env
```

```dotenv
APP_NAME=Betly
APP_ENV=production
APP_KEY=                      # generated above
APP_DEBUG=false
APP_URL=https://betly.example.com
APP_TIMEZONE=Africa/Lagos

APP_LOCALE=en
APP_FALLBACK_LOCALE=en
APP_FAKER_LOCALE=en_US

BCRYPT_ROUNDS=12
LOG_CHANNEL=daily
LOG_LEVEL=warning

# Database
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=betly
DB_USERNAME=betly
DB_PASSWORD=REPLACE_DB_PASSWORD

# Cache, sessions and scheduler locks
CACHE_STORE=redis
SESSION_DRIVER=redis
SESSION_LIFETIME=120
SESSION_SECURE_COOKIE=true
SESSION_SAME_SITE=lax
QUEUE_CONNECTION=database

REDIS_CLIENT=predis
REDIS_HOST=127.0.0.1
REDIS_PASSWORD=null
REDIS_PORT=6379

# Mail
MAIL_MAILER=smtp
MAIL_HOST=REPLACE_SMTP_HOST
MAIL_PORT=587
MAIL_SCHEME=null
MAIL_USERNAME=REPLACE_SMTP_USER
MAIL_PASSWORD=REPLACE_SMTP_PASSWORD
MAIL_FROM_ADDRESS=support@betly.example.com
MAIL_FROM_NAME=Betly

# Football / SportAPI
FOOTBALL_PROVIDER=sportapi
FOOTBALL_SEASON=2026
FOOTBALL_DEMO_SEED=false
SPORTAPI_KEY=REPLACE_SPORTAPI_KEY
SPORTAPI_BASE_URL=https://sportapi.ai/api
SPORTAPI_CACHE_TTL=120

# AI engine
AI_ENGINE_URL=http://127.0.0.1:8100
AI_ENGINE_ENABLED=true
AI_ENGINE_TIMEOUT=20
AI_ENGINE_TRAIN_TOKEN=REPLACE_TRAIN_TOKEN
AI_MIN_TRAINING_SAMPLES=300
AI_CONFIDENCE_HIGH=70
AI_CONFIDENCE_MEDIUM=45
AI_BATCH_SIZE=12

# Qwen3 review layer (optional). Queued, never on a page request.
AI_ANALYSIS_ENABLED=true
AI_ANALYSIS_AUTO=true
AI_ANALYSIS_QUEUE=ai
AI_ANALYSIS_TIMEOUT=300
AI_ANALYSIS_TTL_MINUTES=720
AI_ANALYSIS_MIN_DATA_QUALITY=0.35
AI_ANALYSIS_MAX_FIXTURES=4

# Payments — use whichever gateways you have
PAYSTACK_PUBLIC_KEY=REPLACE_PAYSTACK_PUBLIC_KEY
PAYSTACK_SECRET_KEY=REPLACE_PAYSTACK_SECRET_KEY
PAYSTACK_BASE_URL=https://api.paystack.co
BACHS_SECRET_KEY=REPLACE_BACHS_SECRET_KEY
BACHS_WEBHOOK_SECRET=REPLACE_BACHS_WEBHOOK_SIGNING_SECRET
BACHS_SANDBOX_EMAIL=sandbox@your-domain.com
BACHS_BASE_URL=https://api.bachs.io

# Browser push notifications — generate with betly:generate-vapid-keys
VAPID_SUBJECT=mailto:support@betly.example.com
VAPID_PUBLIC_KEY=
VAPID_PRIVATE_KEY=

# Native mobile push (Firebase Cloud Messaging HTTP v1)
FIREBASE_PROJECT_ID=REPLACE_FIREBASE_PROJECT_ID
FIREBASE_CREDENTIALS_PATH=/var/www/betly/storage/app/firebase/service-account.json
FIREBASE_CREDENTIALS_JSON=
FIREBASE_TIMEOUT=10

# Admin account used by the seeder
ADMIN_NAME="Betly Administrator"
ADMIN_EMAIL=REPLACE_ADMIN_EMAIL
ADMIN_PASSWORD=REPLACE_STRONG_ADMIN_PASSWORD
```

If a secret contains `#`, spaces, `$` or quote characters, wrap the whole value in double quotes, for example `ADMIN_PASSWORD="..."`.

### Generate shared secrets

Generate `AI_ENGINE_TRAIN_TOKEN` once:

```bash
openssl rand -hex 32
```

Use the **same value** in:

- `/var/www/betly/.env` → `AI_ENGINE_TRAIN_TOKEN`
- `/var/www/betly/ai-engine/.env` → `AI_ENGINE_TRAIN_TOKEN`

Generate VAPID keys:

```bash
sudo -u betly -H bash -lc 'cd /var/www/betly && php artisan betly:generate-vapid-keys'
```

Copy the printed public/private keys into `.env`, then clear config.

Download the Firebase service account JSON from **Firebase → Project settings → Service accounts** and store it outside the web root:

```bash
sudo mkdir -p /var/www/betly/storage/app/firebase
sudo chown betly:www-data /var/www/betly/storage/app/firebase
sudo chmod 750 /var/www/betly/storage/app/firebase
sudo -u betly -H bash -lc 'cat > /var/www/betly/storage/app/firebase/service-account.json' <<'JSON'
{ ...downloaded service account JSON... }
JSON
sudo chmod 600 /var/www/betly/storage/app/firebase/service-account.json
```

Alternatively put the whole JSON (base64 encoded) in `FIREBASE_CREDENTIALS_JSON` and leave `FIREBASE_CREDENTIALS_PATH` empty.

### Migrate and seed

`FOOTBALL_DEMO_SEED=false` prevents demo football data and the known demo account from being created in production.

```bash
sudo -u betly -H bash -lc 'cd /var/www/betly && php artisan migrate --force'
sudo -u betly -H bash -lc 'cd /var/www/betly && php artisan db:seed --force'
sudo -u betly -H bash -lc 'cd /var/www/betly && php artisan storage:link'
```

Verify the admin account:

```bash
sudo -u betly -H php /var/www/betly/artisan tinker --execute='dump(App\Models\User::where("email", env("ADMIN_EMAIL"))->first()?->only(["name","email","role_id"])); dump(App\Models\User::where("email", "demo@betly.test")->exists());'
```

The first dump should show the admin, and the second should be `false`.

There should be **no** `demo@betly.test` account in production.

---

## 7. PHP-FPM

Edit `/etc/php/8.5/fpm/pool.d/www.conf` (adjust `8.5` if needed):

```ini
user = betly
group = betly

listen = /run/php/php8.5-fpm.sock
listen.owner = www-data
listen.group = www-data
listen.mode = 0660

pm = dynamic
pm.max_children = 20
pm.start_servers = 4
pm.min_spare_servers = 2
pm.max_spare_servers = 6
pm.max_requests = 500

request_terminate_timeout = 900s
```

Use `pm.max_children = 10` on a 2 GB server.

Edit `/etc/php/8.5/fpm/php.ini`:

```ini
memory_limit = 512M
max_execution_time = 900
upload_max_filesize = 20M
post_max_size = 20M
date.timezone = Africa/Lagos

opcache.enable = 1
opcache.memory_consumption = 256
opcache.max_accelerated_files = 20000
opcache.validate_timestamps = 0
opcache.revalidate_freq = 0
```

`opcache.validate_timestamps=0` means you must restart PHP-FPM after each deployment.

```bash
sudo nginx -t
sudo systemctl restart php8.5-fpm
sudo systemctl enable php8.5-fpm
```

---

## 8. Nginx

Create `/etc/nginx/sites-available/betly`:

```nginx
server {
    listen 80;
    listen [::]:80;
    server_name betly.example.com;

    root /var/www/betly/public;
    index index.php;
    charset utf-8;
    client_max_body_size 20m;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location = /favicon.ico {
        access_log off;
        log_not_found off;
    }

    location ~* \.(?:css|js|jpg|jpeg|png|gif|ico|svg|webp|woff2?)$ {
        expires 30d;
        access_log off;
        add_header Cache-Control "public, immutable";
    }

    location ~ \.php$ {
        include snippets/fastcgi-php.conf;
        fastcgi_pass unix:/run/php/php8.5-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;

        # Admin "Retrain model" and other long-running requests
        fastcgi_read_timeout 900s;
        fastcgi_send_timeout 900s;
    }

    location ~ /\.(?!well-known).* {
        deny all;
    }

    add_header X-Frame-Options "SAMEORIGIN";
    add_header X-Content-Type-Options "nosniff";
    add_header Referrer-Policy "strict-origin-when-cross-origin";
}
```

Enable it:

```bash
sudo ln -s /etc/nginx/sites-available/betly /etc/nginx/sites-enabled/betly
sudo rm -f /etc/nginx/sites-enabled/default
sudo nginx -t
sudo systemctl reload nginx
```

### TLS

```bash
sudo certbot --nginx -d betly.example.com
sudo systemctl status certbot.timer
```

After TLS works, confirm `APP_URL=https://...`, `SESSION_SECURE_COOKIE=true`, then:

```bash
sudo -u betly -H bash -lc 'cd /var/www/betly && php artisan optimize:clear && php artisan config:cache'
sudo systemctl restart php8.5-fpm
```

Optional HSTS after confirming HTTPS works for every subdomain you use:

```nginx
add_header Strict-Transport-Security "max-age=31536000; includeSubDomains" always;
```

---

## 9. FastAPI AI engine

The engine runs on `127.0.0.1:8100`; it is never exposed publicly.

```bash
sudo -u betly -H bash -lc '
  cd /var/www/betly/ai-engine
  python3 -m venv .venv
  .venv/bin/pip install --upgrade pip
  .venv/bin/pip install --no-cache-dir -r requirements.txt
'
```

Create `/var/www/betly/ai-engine/.env`:

```dotenv
AI_APP_NAME="Betly AI Engine"
AI_VERSION=2.0.0
AI_HOST=127.0.0.1
AI_PORT=8100
AI_LOG_LEVEL=info
AI_MODEL_DIR=./artifacts
AI_MODEL_FILE=model.joblib
AI_MINIMUM_TRAINING_SAMPLES=300
AI_RANDOM_SEED=42
AI_DIXON_COLES_RHO=-0.10
AI_ALLOWED_ORIGINS=http://localhost:8000,http://127.0.0.1:8000
AI_ENGINE_TRAIN_TOKEN=REPLACE_TRAIN_TOKEN
OLLAMA_BASE_URL=http://127.0.0.1:11434
OLLAMA_MODEL=qwen3:4b
OLLAMA_TIMEOUT=120
OLLAMA_ENABLED=true
OLLAMA_MAX_CONCURRENCY=1
OLLAMA_RETRIES=1
OLLAMA_CACHE_TTL=900
OLLAMA_MAX_OUTPUT_TOKENS=400
OLLAMA_NUM_CTX=3072
OLLAMA_NUM_THREAD=4
OLLAMA_KEEP_ALIVE=10m
OLLAMA_TEMPERATURE=0
```

The token must be identical to the Laravel `.env` value.

```bash
sudo chown -R betly:betly /var/www/betly/ai-engine
sudo chmod 600 /var/www/betly/ai-engine/.env
sudo chmod -R 775 /var/www/betly/ai-engine/artifacts
```

Manual test before Supervisor:

```bash
sudo -u betly -H bash -lc '
  cd /var/www/betly/ai-engine
  .venv/bin/uvicorn app.main:app --host 127.0.0.1 --port 8100
'
```

In a second terminal:

```bash
curl -s http://127.0.0.1:8100/health
```

Expected:

```json
{"status":"ok","service":"Betly AI Engine","model_loaded":true}
```

Stop the manual process with `Ctrl+C`.

### Supervisor: AI engine

Create `/etc/supervisor/conf.d/betly-ai.conf`:

```ini
[program:betly-ai]
directory=/var/www/betly/ai-engine
command=/var/www/betly/ai-engine/.venv/bin/uvicorn app.main:app --host 127.0.0.1 --port 8100 --workers 1
user=betly
group=betly
autostart=true
autorestart=true
startsecs=5
stopasgroup=true
killasgroup=true
environment=PYTHONUNBUFFERED="1",OMP_NUM_THREADS="2"
stdout_logfile=/var/log/betly/ai.log
stderr_logfile=/var/log/betly/ai-error.log
stdout_logfile_maxbytes=20MB
stdout_logfile_backups=5
stderr_logfile_maxbytes=20MB
stderr_logfile_backups=5
```

Use `OMP_NUM_THREADS` equal to the number of vCPUs or lower. One Uvicorn worker is intentional: each worker loads its own copy of the model artifact.

### 9.1 Optional Qwen3 analysis layer (Ollama)

The review layer is optional. Predictions, settlement and backtests work without it;
when Ollama is down `/analysis` returns a deterministic summary and the fixture
keeps its mathematical prediction.

Install Ollama and pull the model:

```bash
curl -fsSL https://ollama.com/install.sh | sh
sudo systemctl enable --now ollama
sudo -u ollama ollama pull qwen3:4b
```

Protect the VPS with two Ollama settings. Edit the systemd unit:

```bash
sudo systemctl edit ollama --full
```

Ensure the `[Service]` section contains:

```ini
Environment="OLLAMA_NUM_PARALLEL=1"
Environment="OLLAMA_MAX_LOADED_MODELS=1"
Environment="OLLAMA_HOST=127.0.0.1:11434"
```

Then:

```bash
sudo systemctl daemon-reload
sudo systemctl restart ollama
```

`OLLAMA_HOST=127.0.0.1:11434` keeps the API private. Never proxy port `11434`
through Nginx and never open it in UFW; only the FastAPI process on the same host
needs it.

Verify the engine integration:

```bash
curl -fsS http://127.0.0.1:11434/api/tags
curl -fsS http://127.0.0.1:8100/ai/health
```

`/ai/health` returns `model_available: true` when the configured model is
installed. The first review after a restart is slow because Ollama loads the
model into RAM (roughly 30–90 seconds on a 4-core VPS); later calls reuse it for
`OLLAMA_KEEP_ALIVE`.

Queue behaviour:

- Laravel dispatches `GeneratePredictionAnalysisJob` after predictions are
  stored, and the scheduler runs `betly:queue-prediction-analyses --limit=4`
  every 5 minutes for upcoming fixtures, closest kick-off first.
- Reviews run on a dedicated `ai` queue (with an `ai-priority` queue processed
  first for on-demand mobile requests and changed predictions) and one worker,
  so a review backlog never blocks prediction generation, settlement or other
  default-queue jobs. The job is unique per fixture and the engine enforces
  Ollama concurrency 1.
- Visiting public pages does not queue LLM work. The mobile analysis endpoint
  is the only on-demand trigger and is rate limited to 10 requests per minute
  per user/IP so it cannot flood Ollama.
- `AI_ANALYSIS_ENABLED=false` stops new reviews, hides the admin action and
  leaves stored analyses readable.
- Scheduled runs only select fixtures with no report, changed prediction
  inputs, or failed/stalled attempts. Pending reviews are skipped for 60 minutes
  so a waiting job never starves newer fixtures.
- A review is tied to the model output it was given. When predictions are
  regenerated with identical output the review is reused without an LLM call;
  when probabilities/features actually change, the new review is queued.
  Fixtures with league-average output are stored as `skipped`, not `failed`.
- Qwen output is rejected and replaced with the deterministic analysis if it is
  empty, echoes the input, or quotes a percentage that was not in the evidence
  pack. The stored `payload.llm.error_code` explains the fallback
  (`empty_analysis`, `invented_percentage`, `timeout`, `unavailable`).
- `GET /api/v1/mobile/fixtures/{fixture}/analysis` is rate limited to 10
  requests per minute per user/IP so on-demand reviews cannot flood Ollama.
- Public prediction, live and dashboard lists only show fixtures whose
  recommended predictions pass `AI_MINIMUM_DATA_QUALITY`; fixtures without
  usable model data stay reachable only by direct URL. The dashboard shows the
  stored AI review for the selected match, and the AI queue prioritises
  high-priority leagues before kick-off order.
- Inspect progress with:

```bash
sudo -u betly -H bash -lc 'cd /var/www/betly && php artisan betly:queue-prediction-analyses --limit=5'
sudo -u betly -H bash -lc 'cd /var/www/betly && php artisan queue:monitor ai --max=20'
sudo -u betly -H bash -lc 'cd /var/www/betly && php artisan tinker --execute "App\Models\PredictionAnalysis::latest()->take(5)->get([\"fixture_id\",\"status\",\"source\",\"duration_ms\"]);"'
```

To run one review inline (useful for testing, blocks until finished):

```bash
sudo -u betly -H bash -lc 'cd /var/www/betly && php artisan betly:queue-prediction-analyses --sync --limit=1 --force'
```

Memory: `qwen3:4b` uses about 3 GB resident once loaded. On an 8 GB VPS keep
`OLLAMA_MAX_CONCURRENCY=1` and avoid running manual `--sync` reviews while a
queue worker is busy. Monitor with `free -m` and `curl -s
http://127.0.0.1:11434/api/ps`.

`AI_ANALYSIS_QUEUE` defaults to `ai`. Keep that setting and run the dedicated
worker from section 10. If you change it to `default`, add `--queue=default,ai`
to the main worker command and expect long reviews to share that worker with
predictions and settlement.

---

## 10. Supervisor: Laravel queue workers

The queue is database-backed in this guide. The workers process prediction generation, settlement and other queued jobs.

Create `/etc/supervisor/conf.d/betly-worker.conf`:

```ini
[program:betly-worker]
process_name=%(program_name)s_%(process_num)02d
directory=/var/www/betly
command=/usr/bin/php artisan queue:work --sleep=3 --tries=3 --max-time=3600 --timeout=900
user=betly
group=betly
autostart=true
autorestart=true
numprocs=2
redirect_stderr=true
stdout_logfile=/var/log/betly/worker.log
stopwaitsecs=900
```

Create `/etc/supervisor/conf.d/betly-ai-worker.conf` for the dedicated AI
review queue (one worker; Ollama only allows one inference at a time):

```ini
[program:betly-ai-worker]
process_name=%(program_name)s_%(process_num)02d
directory=/var/www/betly
command=/usr/bin/php artisan queue:work --queue=ai --sleep=3 --tries=3 --max-time=3600 --timeout=600
user=betly
group=betly
autostart=true
autorestart=true
numprocs=1
redirect_stderr=true
stdout_logfile=/var/log/betly/ai-worker.log
stopwaitsecs=900
```

Use `numprocs=1` on a 2 GB server and `numprocs=2` on 4 GB for the main worker.

Create the log directory and load the programs:

```bash
sudo mkdir -p /var/log/betly
sudo chown -R betly:betly /var/log/betly

sudo supervisorctl reread
sudo supervisorctl update
sudo supervisorctl start betly-ai betly-ai-worker:* betly-worker:*
sudo systemctl enable supervisor
```

Check:

```bash
sudo supervisorctl status
```

---

## 11. Scheduler

The scheduler runs:

- Live scores every 5 minutes
- Full fixture sync hourly
- Predictions every 30 minutes
- Settlement every 10 minutes
- Settlement data repair every 10 minutes (ESPN/SportAPI half-time and match stats)
- Market odds every 30 minutes
- SportAPI lineups every 30 minutes and statistics every 3 hours
- Daily historical lineup backfill at 04:15
- AI review queue every 10 minutes (`betly:queue-prediction-analyses --limit=6`)
- Daily top-five-league history import from football-data.co.uk at 03:20
- **Daily model training at 04:30**
- **Weekly walk-forward backtest every Monday at 05:00**
- Daily log pruning and reliability reconciliation
- Pending payment reconciliation every 10 minutes
- Payment plan sync daily at 02:45

Add one cron entry for the `betly` user:

```bash
sudo crontab -u betly -e
```

```cron
* * * * * cd /var/www/betly && /usr/bin/php artisan schedule:run >> /var/log/betly/scheduler.log 2>&1
```

Do **not** also run `php artisan schedule:work` under Supervisor unless you remove this cron entry. Choose one scheduler mechanism.

Verify:

```bash
sudo -u betly -H bash -lc 'cd /var/www/betly && php artisan schedule:list'
```

You should see `ai-model-training` and `ai-model-backtest` in the list.

### 11.0 Top-league history backfill

The primary live feed only carries a narrow window around today, so a newly
connected top league can have too few finished matches for the model to publish
reliable probabilities (fixtures are then hidden from the public prediction and
live boards). Football-Data.co.uk provides free season history for the top five
European leagues and is imported daily at 03:20. To backfill immediately:

```bash
sudo -u betly -H bash -lc 'cd /var/www/betly && php artisan football:import-free --season=2026 --leagues=E0,SP1,I1,D1,F1'
sudo -u betly -H bash -lc 'cd /var/www/betly && php artisan football:import-free --season=2025 --leagues=E0,SP1,I1,D1,F1'
sudo -u betly -H bash -lc 'cd /var/www/betly && php artisan betly:generate-predictions --limit=60 --force'
```

The importer maps league aliases (`La Liga`, `Serie A`, `Bundesliga`, `Ligue 1`)
to the existing Betly league records and resolves club aliases by country so
history attaches to the live fixture board instead of creating duplicates.

---

## 11.1 Payment webhooks and native push

### Payment webhooks

The app exposes two unauthenticated, signature-verified endpoints:

| Gateway | URL | Verification |
| --- | --- | --- |
| Paystack | `https://betly.example.com/webhooks/paystack` | `x-paystack-signature` = HMAC-SHA512 of the raw body using `PAYSTACK_SECRET_KEY` |
| Bachs | `https://betly.example.com/webhooks/bachs` | Optional `X-Bachs-Signature-V2` HMAC-SHA256 when a webhook secret is set; state is always re-fetched from the Bachs API |

Register both URLs in each provider dashboard and subscribe Paystack to `charge.success`, `subscription.create`, `subscription.not_renew`, `subscription.disable` and `invoice.payment_failed`. Subscribe Bachs to `checkout.completed`, `checkout.expired`, `collection.succeeded`, `collection.failed`, `customer.subscription.created`, `customer.subscription.updated`, `customer.subscription.deleted`, `invoice.paid` and `invoice.payment_failed`.

A webhook never trusts its payload as proof of payment: it only triggers a server-side `verify()` call against the gateway API, checks the amount and currency, and then activates the plan once. Deliveries are idempotent and retried by the provider. `betly:reconcile-payments` re-checks pending checkouts every 10 minutes in case both the callback and webhook are missed.

When you create the Bachs webhook endpoint, copy its signing secret into `BACHS_WEBHOOK_SECRET`. Betly then verifies `X-Bachs-Signature-V2` (`HMAC-SHA256` of `"{timestamp}.{raw_body}"`) and rejects stale or invalid deliveries. Even with signature verification on, the payload is only a trigger: the checkout, subscription and invoice state is re-fetched from the authenticated Bachs API before access changes. If no signing secret is configured, the endpoint still works by treating the payload as a trigger and relying on that API re-fetch. Sandbox keys beginning with `sk_sandbox_` automatically use `https://sandbox-api.bachs.io` unless `BACHS_BASE_URL` is set explicitly.

Bachs rejects reserved email domains such as `.test` and `example.com`. For sandbox testing with the demo accounts, set `BACHS_SANDBOX_EMAIL` to a real inbox you control; Bachs checkout uses it instead of `demo@betly.test`. Live keys still require the member's real email.

Bachs also rejects loopback and private success/cancel URLs. The app omits them automatically when `APP_URL` is local or private, so local sandbox checkouts still work and are confirmed by the webhook or `betly:reconcile-payments` after the customer closes the hosted page. To get an automatic redirect back during local testing, expose the app through a public HTTPS tunnel and set `APP_URL` to that public URL before starting checkout.

### Recurring billing

Create provider-side recurring prices once:

```bash
sudo -u betly -H bash -lc 'cd /var/www/betly && php artisan betly:sync-payment-plans'
```

This creates a Paystack plan for every active weekly/monthly/yearly plan and stores its code in the plan. Bachs products are created only for USD plans because Bachs recurring billing is USD-only. The daily scheduler keeps the mapping up to date.

Paid checkouts then start a provider subscription automatically. Renewals extend the local subscription from signed `charge.success` / `invoice.paid` events, and each renewal is recorded as a completed `payment_checkouts` row for audit. Failed renewals keep access until the current `ends_at` while the provider retries; unpaid/cancelled events revoke it. Users can turn off auto-renew from the Pricing page or the mobile Plans screen. Paystack is disabled through its API and Bachs is cancelled at period end, so no further card charges are attempted.

### Firebase Cloud Messaging

Native push uses FCM HTTP v1 directly, without an extra backend SDK. Set `FIREBASE_PROJECT_ID` and either `FIREBASE_CREDENTIALS_PATH` or `FIREBASE_CREDENTIALS_JSON`, then run:

```bash
sudo -u betly -H bash -lc 'cd /var/www/betly && php artisan config:clear'
```

The mobile app registers its FCM token with `POST /api/v1/mobile/devices` after login and removes it with `POST /api/v1/mobile/devices/unregister` on sign-out. Registration requires the `Authorization: Bearer` mobile token. A token is moved to the latest account that signs in on that device, so pushes cannot leak between accounts. Invalid or unregistered tokens are deleted automatically.

The Flutter build still needs `google-services.json` (Android) and `GoogleService-Info.plist` / an APNs key (iOS) from the Firebase project. Those files must not be committed to the repository. In Xcode, enable the Push Notifications capability and the Remote notifications background mode; in Firebase, upload the APNs key for the iOS app.

---

## 12. First data import and first training

The scheduler will keep the system updated, but the first training needs historical data.

### Import historical training data

This downloads free Football-Data.co.uk CSVs for the major divisions. It can take a while; run it once.

```bash
sudo -u betly -H bash -lc '
  cd /var/www/betly
  php artisan football:import-training \
    --from=2018 \
    --to=2026 \
    --divisions=E0,E1,SP1,I1,D1,F1 \
    --sleep=120
'
```

### First sync and enrichment

```bash
sudo -u betly -H bash -lc '
  cd /var/www/betly
  php artisan betly:sync-football
  php artisan betly:sync-market-odds --days=7 --limit=120
  php artisan betly:sync-sportapi --backfill-lineups --history-days=14 --limit=60
  php artisan betly:sync-sportapi --stats --finished-days=30 --limit=120
'
```

### First training and backtest

```bash
sudo -u betly -H bash -lc '
  cd /var/www/betly
  php artisan betly:train-ai --real-only
  php artisan betly:backtest-ai --real-only --folds=4
  php artisan betly:generate-predictions --limit=120 --force
'
```

Check the model:

```bash
curl -s http://127.0.0.1:8100/model
curl -s https://betly.example.com/up
```

From this point on, the scheduler retrains the model daily at 04:30 and backtests it every Monday.

---

## 13. Automatic training details

The scheduled training command is:

```bash
php artisan betly:train-ai --real-only
```

It:

1. Builds a leakage-safe dataset from finished, non-demo fixtures.
2. Sends it to the FastAPI `/train` endpoint.
3. Writes `ai-engine/artifacts/model.joblib` and keeps a `.backup`.
4. Updates `ai.last_trained_at` and the model metrics shown in the admin AI page.
5. Logs `AI model trained` or `AI model training failed` to `storage/logs/laravel.log`.

The weekly backtest is:

```bash
php artisan betly:backtest-ai --real-only --folds=4
```

It never changes the production model. It stores the aggregate in `ai.last_backtest_result`.

### Verify automatic training

```bash
sudo -u betly -H bash -lc 'cd /var/www/betly && php artisan schedule:list'
grep -i "AI model trained" /var/www/betly/storage/logs/laravel.log
curl -s http://127.0.0.1:8100/model
```

### Automatic settlement repair

Finished matches can arrive without a half-time score or without corner/card
statistics. The scheduler runs:

```bash
php artisan betly:repair-settlements --days=14 --limit=100
```

every 10 minutes. It enriches missing data from ESPN's public match summaries
and SportAPI's fixture detail, then re-settles void predictions. Repaired rows
keep their live/backtest classification and do not send duplicate notifications.

Run it manually after a data import or when a bookmaker/provider result looks
incomplete:

```bash
sudo -u betly -H bash -lc 'cd /var/www/betly && php artisan betly:repair-settlements --days=14 --limit=200'
```

If training fails:

- Confirm the AI engine is running: `sudo supervisorctl status betly-ai`
- Confirm both `.env` files have the same `AI_ENGINE_TRAIN_TOKEN`
- Confirm there are at least 300 real finished fixtures
- Confirm `betly` can write to `ai-engine/artifacts`
- Check `/var/log/betly/ai-error.log` and `storage/logs/laravel.log`

### Manual retrain at any time

```bash
sudo -u betly -H bash -lc 'cd /var/www/betly && php artisan betly:train-ai --real-only'
```

---

## 14. Application optimisation

Run after `.env` and migrations are final:

```bash
sudo -u betly -H bash -lc '
  cd /var/www/betly
  php artisan optimize:clear
  php artisan optimize
'
sudo systemctl restart php8.5-fpm
sudo -u betly -H bash -lc 'cd /var/www/betly && php artisan queue:restart'
```

If you change `.env`, permissions or the AI token:

```bash
sudo -u betly -H bash -lc 'cd /var/www/betly && php artisan optimize:clear && php artisan optimize'
sudo systemctl restart php8.5-fpm
sudo supervisorctl restart betly-ai
```

---

## 15. Health checks

```bash
# Laravel
curl -fsS https://betly.example.com/up

# AI engine
curl -fsS http://127.0.0.1:8100/health

# Ollama / Qwen review layer (if enabled)
curl -fsS http://127.0.0.1:8100/ai/health
curl -fsS http://127.0.0.1:11434/api/tags

# Process supervision
sudo supervisorctl status

# Services
sudo systemctl status nginx php8.5-fpm mysql redis-server supervisor

# Scheduler
sudo -u betly -H bash -lc 'cd /var/www/betly && php artisan schedule:list'

# Failed queue jobs
sudo -u betly -H bash -lc 'cd /var/www/betly && php artisan queue:failed'
```

Admin pages:

- **Admin → Operational health** — database, cache, AI engine, provider, queue, SportAPI, latest logs
- **Admin → AI engine** — model version, sample count, trained at, last backtest, Qwen health and recent reviews
- **Admin → Model accuracy** — Brier score, log loss, calibration buckets and per-model-version record
- **Admin → Football provider** — provider status and SportAPI enrichment
- **Admin → System logs** — recent provider/bookmaker calls

Logs:

```bash
tail -f /var/www/betly/storage/logs/laravel.log
tail -f /var/log/betly/ai.log
tail -f /var/log/betly/ai-error.log
tail -f /var/log/betly/worker.log
tail -f /var/log/betly/scheduler.log
tail -f /var/log/nginx/error.log
sudo journalctl -u ollama -f
```

---

## 16. Backups

Create the backup directory:

```bash
sudo mkdir -p /var/backups/betly
sudo chown -R betly:betly /var/backups/betly
```

Create `/home/betly/.my.cnf`:

```ini
[client]
user=betly
password=REPLACE_DB_PASSWORD
host=127.0.0.1
```

```bash
sudo chown betly:betly /home/betly/.my.cnf
sudo chmod 600 /home/betly/.my.cnf
```

Add to `betly`'s crontab:

```cron
15 3 * * * /usr/bin/mysqldump --defaults-extra-file=/home/betly/.my.cnf --single-transaction --quick --routines --triggers betly | /bin/gzip > /var/backups/betly/db-$(/bin/date +\%F).sql.gz
30 3 * * * /bin/tar czf /var/backups/betly/files-$(/bin/date +\%F).tar.gz -C /var/www/betly .env ai-engine/.env ai-engine/artifacts storage/app
45 3 * * * /usr/bin/find /var/backups/betly -type f -mtime +14 -delete
```

The file archive contains secrets. Encrypt it or store it in an encrypted bucket. Sync off-server with `rclone`, S3, Backblaze B2 or another host. A backup on the same VPS is not a backup.

### Restore outline

```bash
# Stop services
sudo supervisorctl stop betly-worker:* betly-ai
sudo systemctl stop nginx

# Restore the database
gunzip < /var/backups/betly/db-YYYY-MM-DD.sql.gz | mysql -h 127.0.0.1 -u betly -p betly

# Restore files
tar xzf /var/backups/betly/files-YYYY-MM-DD.tar.gz -C /var/www/betly
sudo chown -R betly:betly /var/www/betly

# Migrate and restart
sudo -u betly -H bash -lc 'cd /var/www/betly && php artisan migrate --force && php artisan optimize:clear && php artisan optimize'
sudo supervisorctl start betly-ai betly-worker:*
sudo systemctl start nginx
```

---

## 17. Deploying updates

```bash
sudo -u betly -H bash -lc '
  cd /var/www/betly
  php artisan down --retry=60
  git pull --ff-only
  composer install --no-dev --optimize-autoloader --no-interaction
  php artisan migrate --force
  php artisan optimize:clear
  php artisan optimize
  php artisan queue:restart
  php artisan up
'
sudo systemctl restart php8.5-fpm
sudo supervisorctl restart betly-ai
```

If `ai-engine/requirements.txt` changed:

```bash
sudo -u betly -H bash -lc '
  cd /var/www/betly/ai-engine
  .venv/bin/pip install --no-cache-dir -r requirements.txt
'
sudo supervisorctl restart betly-ai
```

The analysis migration (`prediction_analyses`) is applied by `php artisan migrate`.
`queue:restart` in the block above reloads workers, so a deploy never leaves an
old worker process without the new job class. If you also upgraded Ollama or
changed its unit, restart it separately:

```bash
sudo systemctl restart ollama
curl -fsS http://127.0.0.1:8100/ai/health
```

After deploying new compiled `public/assets`, no Node build is needed on the server; commit the compiled files locally.

---

## 18. Mobile app connection

The mobile app is built separately and is not served by this VPS. Point it at the public mobile API base:

```bash
cd mobile
flutter build apk --release \
  --dart-define=BETLY_API_URL=https://betly.example.com/api/v1/mobile
```

For iOS:

```bash
flutter build ipa --release \
  --dart-define=BETLY_API_URL=https://betly.example.com/api/v1/mobile
```

The app defaults to live data and does not auto-login the demo account (`BETLY_DEMO_AUTO_LOGIN=false`). The test accounts only exist when `FOOTBALL_DEMO_SEED=true`, which is disabled in production.

---

## 19. Security checklist

- [ ] `APP_ENV=production`
- [ ] `APP_DEBUG=false`
- [ ] Strong `APP_KEY`, `AI_ENGINE_TRAIN_TOKEN`, DB password and admin password
- [ ] `FOOTBALL_DEMO_SEED=false`
- [ ] No `demo@betly.test` user in production
- [ ] SSH key login only; root login disabled
- [ ] UFW allows only SSH, HTTP and HTTPS
- [ ] MySQL and Redis bound to loopback
- [ ] AI engine bound to `127.0.0.1:8100`
- [ ] TLS with automatic renewal
- [ ] `.env` and `ai-engine/.env` mode `600`
- [ ] Backups encrypted and stored off-server
- [ ] `betly:prune-sports-logs` scheduled
- [ ] `php artisan about` reviewed

---

## 20. SportAPI quota

SportAPI’s free plan is 1,000 requests per day. The default schedule is designed to stay within that range:

- Live scores: every 5 minutes
- Full fixture sync: hourly
- Lineups: every 30 minutes, only within 2 hours of kickoff
- Statistics: every 3 hours, 30 fixtures per run

Monitor `sports_api_logs` in the admin operational health page. If you see `429` responses:

- Reduce the schedule frequency,
- Reduce the lineups window or stats limit,
- Or upgrade the SportAPI plan.

The AI training and prediction generation do not call SportAPI; they use the data already in MySQL.

---

## 21. Quick reference

```bash
# Start/stop/restart everything managed by Supervisor
sudo supervisorctl status
sudo supervisorctl restart betly-ai betly-worker:*

# Restart web stack
sudo systemctl restart nginx php8.5-fpm mysql redis-server

# Manual sync
sudo -u betly -H bash -lc 'cd /var/www/betly && php artisan betly:sync-football'

# Manual training
sudo -u betly -H bash -lc 'cd /var/www/betly && php artisan betly:train-ai --real-only'

# Manual backtest
sudo -u betly -H bash -lc 'cd /var/www/betly && php artisan betly:backtest-ai --real-only --folds=4'

# Manual predictions
sudo -u betly -H bash -lc 'cd /var/www/betly && php artisan betly:generate-predictions --limit=120 --force'

# Health
curl -fsS https://betly.example.com/up
curl -fsS http://127.0.0.1:8100/health

# Logs
tail -f /var/www/betly/storage/logs/laravel.log
tail -f /var/log/betly/ai.log
tail -f /var/log/betly/worker.log
```

---

## 22. Go-live checklist

- [ ] DNS points to the VPS and `https://betly.example.com/up` returns `200`
- [ ] Admin login works with the production admin account
- [ ] No demo account or demo fixtures exist
- [ ] `football:import-training` has populated historical data
- [ ] `betly:train-ai --real-only` succeeds
- [ ] `betly:backtest-ai` succeeds and results are visible in the admin AI page
- [ ] Live fixtures, predictions, odds, lineups and statistics are present
- [ ] Payment checkout succeeds with the configured gateway
- [ ] Paystack and Bachs webhook endpoints are registered and return `200`
- [ ] `betly:reconcile-payments` runs without errors
- [ ] `betly:sync-payment-plans` created Paystack/Bachs recurring prices
- [ ] Subscription renewal and cancellation events are enabled on both gateways
- [ ] Push notifications have VAPID keys
- [ ] `FIREBASE_PROJECT_ID` and service account credentials are set for native push
- [ ] Queue workers and AI engine restart automatically after `sudo reboot`
- [ ] Backups run and restore has been tested
- [ ] SportAPI requests stay below the plan limit
- [ ] Mobile app is built against `https://betly.example.com/api/v1/mobile`
