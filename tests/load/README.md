# Task Book CRM — Load & Stability Testing Guide (k6)

This suite benchmarks real-world CRM concurrency and enforces strict SLAs (`0%` 5xx errors, `p95 < 600ms`, `p99 < 1200ms`).

## 1. Install k6
- **Windows:** `winget install k6 --source winget`
- **Ubuntu/Debian:** `sudo apt install k6` (or download from https://k6.io)

## 2. Profiles Available
| Profile | Purpose | Duration |
| :--- | :--- | :--- |
| `smoke` (default) | Quick 5-VU sanity benchmark | 20s |
| `load` | Normal peak morning rush (50 VUs + 300 punches/min) | 2m |
| `stress` | Extreme spike test (250 VUs + 600 punches/min) | 3m |
| `soak` | Memory leak & swap stability test (40 VUs sustained) | 30m |

## 3. Running Safely
### Against local dev server
```bash
k6 run tests/load/crm-load-test.js
k6 run -e PROFILE=load tests/load/crm-load-test.js
```

### Against a Staging Clone (never run `stress`/`soak` on a live institute!)
```bash
k6 run \
  -e BASE_URL=https://staging.taskbook.co.in \
  -e ALLOW_REMOTE=1 \
  -e PROFILE=load \
  tests/load/crm-load-test.js
```

### Including Authenticated Admin Pages (`All Leads`, `All Students`, Dashboard)
Copy your staging session cookie header and pass `-e STAFF_COOKIE="name=value"`:
```bash
k6 run \
  -e BASE_URL=https://staging.taskbook.co.in \
  -e ALLOW_REMOTE=1 \
  -e PROFILE=load \
  -e STAFF_COOKIE="laravel-session=..." \
  tests/load/crm-load-test.js
```

## 4. Server Health Check Command
Run `php artisan crm:health` (or `php artisan crm:health --json`) before and after load tests to verify DB latency, Redis read/write, queue `retry_after`, disk usage, and PHP runtime limits.
