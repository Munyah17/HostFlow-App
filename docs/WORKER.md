# HostFlow Background Worker

The worker (`bin/worker.php`) processes the job queue and runs the scheduled
automation (invoices, reminders, provisioning, sync, notifications) without
depending on cPanel cron. It can run on **Fly.io**, any VPS, Docker, or as a
cron fallback.

## What it does

- Processes jobs from the `jobs` table (automation runs, backups, …)
- Enqueues and runs automation every `automation_interval_minutes` (default 5)
- Enqueues scheduled database backups when enabled in Settings → System
- Single instance per host (file lock), graceful shutdown on SIGTERM/SIGINT

## Option A — Fly.io (recommended)

```bash
fly launch --no-deploy --name hostflow-worker   # uses the included fly.toml
fly secrets set DB_HOST=... DB_DATABASE=... DB_USERNAME=... DB_PASSWORD=... \
  APP_KEY=base64:... APP_URL=https://your-domain.co.zw
fly deploy
fly logs
```

Only `DB_*` and `APP_KEY` are strictly required — SMTP, Paynow, Stripe and
WhatsApp settings are stored in the database and shared with the web app.

## Option B — Any VPS / Docker

```bash
# systemd unit example
[Unit]
Description=HostFlow worker
After=network.target

[Service]
WorkingDirectory=/home/USER/hostflow
ExecStart=/usr/bin/php bin/worker.php
Restart=always
RestartSec=5
User=www-data

[Install]
WantedBy=multi-user.target
```

Or with Docker: `docker build -t hostflow-worker . && docker run -d --env-file .env hostflow-worker`

## Option C — Cron fallback (no always-on host)

Keep the existing cPanel cron every 5 minutes:

```
*/5 * * * * php -q /home/USER/public_html/cron/run.php
```

Or run the worker once per minute via cron (it exits after one pass):

```
* * * * * php -q /home/USER/public_html/bin/worker.php --once
```

The web app and worker can run **simultaneously** — both use file locks and
`FOR UPDATE SKIP LOCKED`, so nothing runs twice.

## Monitoring

- Admin → System shows cron run history; the worker's automation runs appear there too.
- `storage/logs/` on the worker host has worker output; `fly logs` shows it live.
- Jobs table: Admin → System → Jobs (queued/processing/failed counts, retry).
