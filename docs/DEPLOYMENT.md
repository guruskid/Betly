# Deployment Guide

This guide targets a Linux VPS or dedicated server. The same pieces apply on Laravel Cloud or a container platform.

## 1. Topology

- PHP-FPM + Nginx serving Laravel from `/var/www/betly/public`.
- MySQL 8 database.
- Redis for cache, sessions and queues (recommended).
- Supervisor (or systemd) running:
  - Laravel queue workers (`php artisan queue:work`),
  - the FastAPI engine (`uvicorn app.main:app`),
  - the Laravel scheduler (`php artisan schedule:work`) or a cron entry.
- HTTPS certificate (Let's Encrypt or your load balancer).
- The Python service must be reachable from PHP but should not be publicly exposed.

## 2. Server packages

```bash
sudo apt update
sudo apt install -y nginx mysql-server redis-server supervisor \
  php8.5-fpm php8.5-cli php8.5-mysql php8.5-mbstring php8.5-xml \
  php8.5-curl php8.5-zip php8.5-intl php8.5-bcmath php8.5-gd \
  python3 python3-venv git unzip
```

Install Composer and Node 20+ using their official instructions.

## 3. Application deployment

```bash
cd /var/www
git clone <your-repository-url> betly
cd betly

composer install --no-dev --optimize-autoloader
cp .env.example .env
php artisan key:generate

php artisan migrate --force
# Only for a demo environment:
php artisan db:seed --force
```

Production `.env` essentials:

```dotenv
APP_NAME=Betly
APP_ENV=production
APP_DEBUG=false
APP_URL=https://betly.example.com
APP_TIMEZONE=Africa/Lagos

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=betly
DB_USERNAME=betly
DB_PASSWORD=...

CACHE_STORE=redis
QUEUE_CONNECTION=redis
SESSION_DRIVER=redis
REDIS_CLIENT=predis
REDIS_HOST=127.0.0.1
REDIS_PASSWORD=null
REDIS_PORT=6379

MAIL_MAILER=smtp
MAIL_HOST=...
MAIL_PORT=587
MAIL_USERNAME=...
MAIL_PASSWORD=...
MAIL_FROM_ADDRESS=support@your-domain
MAIL_FROM_NAME=Betly

AI_ENGINE_URL=http://127.0.0.1:8100
AI_ENGINE_ENABLED=true
AI_ENGINE_TRAIN_TOKEN=long-random-secret

FOOTBALL_PROVIDER=football-data-org
FOOTBALL_DATA_ORG_KEY=
FOOTBALL_SEASON=2026
FOOTBALL_DEMO_SEED=false

ADMIN_EMAIL=you@your-domain
ADMIN_PASSWORD=use-a-password-manager
```

Set permissions:

```bash
sudo chown -R www-data:www-data storage bootstrap/cache
sudo chmod -R 775 storage bootstrap/cache
```

Optimise:

```bash
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan event:cache
```

## 4. Nginx

```nginx
server {
    listen 80;
    server_name betly.example.com;
    root /var/www/betly/public;

    index index.php;
    charset utf-8;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        include snippets/fastcgi-php.conf;
        fastcgi_pass unix:/run/php/php8.5-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
    }

    location ~ /\.(?!well-known).* {
        deny all;
    }

    client_max_body_size 10m;
}
```

Use Certbot for TLS:

```bash
sudo certbot --nginx -d betly.example.com
```

## 5. AI service with Supervisor

Create the virtual environment:

```bash
cd /var/www/betly/ai-engine
python3 -m venv .venv
.venv/bin/pip install -r requirements.txt
cp .env.example .env
```

`/etc/supervisor/conf.d/betly-ai.conf`:

```ini
[program:betly-ai]
directory=/var/www/betly/ai-engine
command=/var/www/betly/ai-engine/.venv/bin/uvicorn app.main:app --host 127.0.0.1 --port 8100 --workers 1
user=www-data
autostart=true
autorestart=true
stopasgroup=true
killasgroup=true
stdout_logfile=/var/log/betly/ai.log
stderr_logfile=/var/log/betly/ai-error.log
```

Use one worker for a single model artifact; scale horizontally by giving each instance its own artifact, or add a model server in front. The engine is CPU-only and intentionally does not need a GPU.

## 6. Queue workers with Supervisor

`/etc/supervisor/conf.d/betly-worker.conf`:

```ini
[program:betly-worker]
process_name=%(program_name)s_%(process_num)02d
directory=/var/www/betly
command=/usr/bin/php artisan queue:work redis --sleep=3 --tries=3 --max-time=3600
user=www-data
autostart=true
autorestart=true
numprocs=2
redirect_stderr=true
stdout_logfile=/var/log/betly/worker.log
stopwaitsecs=3600
```

Reload:

```bash
sudo supervisorctl reread
sudo supervisorctl update
sudo supervisorctl start betly-ai betly-worker:*
```

## 7. Scheduler

Add a single cron entry:

```cron
* * * * * cd /var/www/betly && php artisan schedule:run >> /dev/null 2>&1
```

The schedule runs:

| Job | Frequency |
|---|---|
| Football provider sync + fixture enrichment | every 15 minutes |
| Prediction generation | every 30 minutes |
| Settlement / locking | every 10 minutes |

Do not run both `schedule:work` and this cron entry.

## 8. Releasing

```bash
cd /var/www/betly
php artisan down --retry=60

git pull --ff-only
composer install --no-dev --optimize-autoloader
php artisan migrate --force

php artisan optimize:clear
php artisan config:cache
php artisan route:cache
php artisan view:cache

php artisan queue:restart
sudo supervisorctl restart betly-ai
php artisan up
```

## 9. Health checks

- `GET /up` — Laravel health endpoint.
- `GET http://127.0.0.1:8100/health` — AI service/model.
- **Admin → Control centre** shows engine availability and recent API logs.
- **Admin → System logs** shows provider/bookmaker calls and the application log tail.

If the AI engine is unavailable, pages still render; prediction generation reports an error and no fake probabilities are stored. The admin pages surface the failure.

## 10. Backups

- Dump MySQL nightly and retain off-site copies.
- Back up `ai-engine/artifacts/model.joblib` and `.env` through your secrets manager.
- Back up `storage/` if using local uploads (currently only generated public crests, which are reproducible).
- Test restore procedures; prediction history and bookmaker responses are audit data.

## 11. Security checklist

- `APP_DEBUG=false`, strong `APP_KEY`, HTTPS only.
- Distinct DB user with only required privileges.
- Redis bound to localhost and protected.
- AI service bound to localhost; never expose `/train` publicly.
- Rotate `AI_ENGINE_TRAIN_TOKEN`.
- Bookmaker API keys encrypted in the database; restrict admin access.
- Rotate admin/demo passwords after seeding.
- Keep Laravel, PHP, Node, Python and the dependencies patched.
- Configure fail2ban or a WAF for login endpoints.
- Add a Content-Security-Policy if your deployment permits inline Chart.js data.
- Review the responsible-gambling copy and legal requirements for your jurisdiction.

## 12. Scaling notes

- Move cache/queue/session to Redis before horizontal scaling.
- Run multiple queue workers; use `onOneServer()` for scheduled jobs (already configured).
- Put a load balancer in front of multiple Laravel instances.
- The AI service is stateless apart from the model artifact. Scaled instances must share the same artifact or be retrained together.
- Use a managed MySQL/Redis service for production.
- Keep the data provider cache TTL aligned with your API quota.

## 13. Bookmaker production access

Direct booking codes require partner credentials from SportyBet, Bet9ja, BetKing or an authorised aggregator. Configure:

- `api_base_url`
- `api_key` / `api_secret`
- `booking_path`
- `code_path`
- "Authorised direct booking" enabled

Test with a small slip first. Betly will only display a code when the API response contains the value at `code_path`; failed or malformed responses are logged with no code attached to the slip.
