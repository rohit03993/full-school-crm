# Task Book CRM — Server Setup & Git Deployment Playbook

Generic white-label deployment guide for **every Task Book CRM institute server** (CloudPanel / Nginx + PHP 8.4 + MySQL 8 + Redis).

---

## 1. Updating an Existing Live Server from Git (Standard Deploy)

### Normal PHP / Backend / Security / Migration Update
```bash
cd /home/<site-user>/htdocs/<domain>
git pull origin main
php artisan crm:deploy
```

### When CSS / JS / UI Files Changed (`resources/css`, `resources/js`, `theme.css`)
*(Because `/public/build` is gitignored, build assets once on the server.)*
```bash
cd /home/<site-user>/htdocs/<domain>
git pull origin main
npm run build
php artisan crm:deploy
```

### What `php artisan crm:deploy` Automatically Does
1. Backs up `.env` (`.env.bak.YYYYMMDD_HHMMSS`) only if changes are needed.
2. Auto-hardens production `.env`:
   - `LOG_STACK=daily` & `LOG_DAILY_DAYS=14` (prevents disk-full crashes)
   - `SESSION_SECURE_COOKIE=true` & `SESSION_ENCRYPT=true` (when `APP_URL` is `https://`)
   - Unique per-domain `REDIS_PREFIX` (derived from `APP_URL`, never overwrites an existing prefix)
   - `CACHE_STORE=redis` (only if Redis responds `PONG` on that server; otherwise safely keeps `database`)
3. Runs `optimize:clear`, `migrate --force`, `config:cache`, `route:cache`, `view:cache`.
4. Runs `php artisan crm:health` and prints the full 7-point status table.

*(Tip: Preview what `.env` changes would happen without touching anything using `php artisan crm:deploy --dry-run`.)*

---

## 2. Setting Up a Brand-New Institute Server (First-Time Install)

### Step A — Create Site & Database in CloudPanel
1. Create a new **PHP 8.4 (Laravel)** site for `<institute>.taskbook.co.in` with SSL (Let's Encrypt).
2. Create a dedicated **MySQL database + user** (1 database per institute).
3. Under **Site → PHP Settings**, apply safe multi-site PHP-FPM limits (prevents MySQL OOM crashes on 8 GB VPSes):
   - `pm = ondemand`
   - `pm.max_children = 30`
   - `pm.max_requests = 500`
   - `pm.process_idle_timeout = 20s`
   - `memory_limit = 512M` (or `768M`)

### Step B — Clone, Install & Configure
```bash
cd /home/<site-user>/htdocs/<domain>
git clone https://github.com/rohit03993/full-school-crm.git .
cp .env.example .env
```

Edit `.env` and fill the institute-specific values:
```dotenv
APP_NAME="Task Book CRM"
APP_ENV=production
APP_DEBUG=false
APP_URL=https://<institute>.taskbook.co.in

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=<db_name>
DB_USERNAME=<db_user>
DB_PASSWORD=<db_password>
```
*(Optional: if proxied behind Cloudflare, also add `TRUSTED_PROXIES=*`.)*

Then run:
```bash
composer install --no-dev --optimize-autoloader
npm ci && npm run build
php artisan key:generate --force
php artisan storage:link
php artisan crm:deploy
```

### Step C — Create First Super Admin Account
```bash
php artisan crm:ensure-admin
```

### Step D — Enable Every-Minute Scheduler Cron (CloudPanel → Cron Jobs)
Add a cron job running every minute (`* * * * *`) as `<site-user>`:
```bash
cd /home/<site-user>/htdocs/<domain> && php artisan schedule:run >> /dev/null 2>&1
```
This automatically drives:
- Daily full backups (`crm:backup` at `02:15`)
- Daily housekeeping cleanup (`crm:cleanup` at `03:00`)
- Biometric attendance & auto-out (`attendance:process-punches`, `attendance:auto-out`)
- Queue worker (`crm:process-queue`) & WhatsApp campaigns (`whatsapp:process-pending`)
- Fee reminders, late fees, occasion wishes, and daily staff session cutoff

---

## 3. Useful Operations & Health Commands

| Purpose | Command |
| :--- | :--- |
| Full 7-point health check | `php artisan crm:health` |
| Machine-readable health JSON (for monitors) | `php artisan crm:health --json` |
| Manual housekeeping cleanup | `php artisan crm:cleanup` |
| Manual full backup | `php artisan crm:backup` |
| Check recent errors | `tail -n 30 storage/logs/laravel-$(date +%F).log` |
| Staging load test (never on live!) | `k6 run -e BASE_URL=https://staging... -e ALLOW_REMOTE=1 -e PROFILE=load tests/load/crm-load-test.js` |

### Quick `.env` Rollback (If Ever Needed)
```bash
ls -lt .env.bak.*
cp .env.bak.<timestamp> .env
php artisan config:cache
```
