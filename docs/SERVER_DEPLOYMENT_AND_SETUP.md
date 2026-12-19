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

### When Composer Security / Vendor Updates Changed (`composer.lock`)
*(Installs exact locked PHP dependency versions, refreshes Filament assets, and rebuilds the custom Vite Filament theme CSS against the new Filament version — never touches `.env`, database, or `storage/`.)*
```bash
cd /home/<site-user>/htdocs/<domain>
git pull origin main
COMPOSER_ALLOW_SUPERUSER=1 composer install --no-dev --optimize-autoloader --no-interaction
npm run build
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
3. Apply safe multi-site **PHP-FPM pool limits** via SSH (CloudPanel defaults to `pm.max_children = 250`, which can OOM-kill MySQL during traffic spikes on an 8 GB VPS):
   ```bash
   CONF="/etc/php/8.4/fpm/pool.d/<domain>.conf"
   cp "$CONF" "${CONF}.bak"
   sed -i 's/^pm\.max_children\s*=.*/pm.max_children = 30/' "$CONF"
   sed -i 's/^pm\.max_requests\s*=.*/pm.max_requests = 500/' "$CONF"
   sed -i 's/^pm\.process_idle_timeout\s*=.*/pm.process_idle_timeout = 20s/' "$CONF"
   php-fpm8.4 -t && systemctl reload php8.4-fpm
   ```
   *(Graceful `reload` drops zero active requests. Adjust `pm.max_children` to `50` on a 16 GB VPS.)*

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

## 3. Mandatory VPS Security & Crash-Proofing Checklist (Run Once Per New Server)

Run these once whenever provisioning a **new VPS** for Task Book CRM:

### A. Harden Fail2Ban for SSH (24-Hour Ban After 3 Wrong Attempts, Escalating to 1 Week)
```bash
cat <<'EOF' > /etc/fail2ban/jail.d/99-taskbook-sshd.local
[sshd]
enabled = true
maxretry = 3
findtime = 15m
bantime = 24h
bantime.increment = true
bantime.maxtime = 1w
EOF
systemctl restart fail2ban
sleep 2
echo "maxretry=$(fail2ban-client get sshd maxretry) | bantime=$(fail2ban-client get sshd bantime)s"
```
*(Use a strong 16–20+ char root password or SSH keys. If you ever accidentally trigger a ban, unban via Hostinger Browser Terminal: `fail2ban-client set sshd unbanip <your-ip>`.)*

### B. Verify Firewall, Redis, MySQL & Docker Ports (CRITICAL!)
Docker ports bound to `0.0.0.0` **bypass UFW** on Linux. Always verify no database (`3306`, `3307`, `5432`, `7496`, `6379`) is exposed publicly:
```bash
echo "=== UFW ===" && ufw status
echo "=== REDIS & MYSQL ===" && ss -tlnp | grep -E ":(3306|3307|5432|7496|6379)\b"
echo "=== DOCKER PUBLIC ===" && docker ps --format "table {{.Names}}\t{{.Ports}}" 2>/dev/null || true
```
- **Rule for any Docker database container** (`docker-compose.yml`): ALWAYS bind to localhost, e.g. `"127.0.0.1:3307:3306"` or `"127.0.0.1:7496:5432"` — NEVER `"3307:3306"`.
- **Redis (`6379`)** must only bind `127.0.0.1:6379` / `[::1]:6379`.

### C. Optional Edge & Monitoring Protections
1. **Cloudflare Proxy (Recommended):** Proxy `*.taskbook.co.in` through Cloudflare for free DDoS/WAF + edge caching, then set `TRUSTED_PROXIES=*` in `.env` and run `php artisan config:cache`.
2. **Vendor Console IP Lock (Optional):** Add `PLATFORM_ALLOWED_IPS=<your-office-ip>` in `.env` to restrict `/_vendor-console` to your IP(s).
3. **Uptime Monitoring:** Point UptimeRobot / BetterStack at `https://<domain>/up` (every 5 minutes) for instant downtime alerts.
4. **Per-Institute Student Portal Safety:** Change the default shared portal password under **Setup → Institute settings**, or enable **OTP-Only Login** under WhatsApp settings.

---

## 4. Useful Operations & Health Commands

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
