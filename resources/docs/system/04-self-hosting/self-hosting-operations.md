---
title: Keep it running
section: Self-Hosting
order: 3
description: Run the queue worker, scheduler and real-time server, set up storage and HTTPS, and back up your data.
---

Besides the web server, Chronos needs a queue worker, a scheduler entry and a real-time server. None of them starts by itself. Run each one under a process supervisor so it restarts if it stops.

## Queue worker

The worker sends e-mail, processes screenshots and runs other background jobs.

```bash
php artisan horizon
```

Example Supervisor program:

```ini
[program:chronos-horizon]
process_name=%(program_name)s
command=php /var/www/chronos/artisan horizon
autostart=true
autorestart=true
user=www-data
stopwaitsecs=3600
```

Use `APP_ENV=production`. Workers only run for the environments the application is configured for, and production is the one for a real server.

After each update, tell the worker to restart on the new code. The supervisor then starts it again:

```bash
php artisan horizon:terminate
```

### Queue dashboard

The dashboard is at `/horizon`. Only the seeded admin account (`dev@devsquad.com`) can open it.

> [!WARNING]
> Do not expose `/horizon` to the public internet. Restrict it at your web server or network, for example to a VPN or an IP allowlist.

## Scheduler

Alerts and activity summaries run on a schedule. Add this cron entry for the user that runs the application:

```bash
* * * * * cd /var/www/chronos && php artisan schedule:run >> /dev/null 2>&1
```

## Real-time server

Live updates in the browser come from a separate process. Run it under a supervisor, like the worker:

```bash
php artisan reverb:start
```

It listens on `REVERB_SERVER_HOST` and `REVERB_SERVER_PORT` (`0.0.0.0` and `8080` by default). On an HTTPS site, forward WebSocket traffic from your reverse proxy to that port, and set `REVERB_SCHEME=https` and `REVERB_PORT=443`. Restart the server after each update.

## Screenshot storage

Screenshots go to the bucket set by the `AWS_*` variables in [Configure Chronos](/docs/self-hosting-configuration). Create the bucket first and keep it private. For an S3-compatible service other than AWS, also set `AWS_ENDPOINT`, `AWS_PUBLIC_ENDPOINT` and `AWS_USE_PATH_STYLE_ENDPOINT`.

## HTTPS

> [!WARNING]
> Serve Chronos over HTTPS only. Over plain HTTP, anywhere except `localhost`, sign-in can hang or fail. Make sure `APP_URL`, the Google and Atlassian redirect addresses and `REVERB_SCHEME` all use `https`.

## Backups

Back up three things:

- The MySQL database. All organizations are in it.
- The screenshot bucket.
- Your `.env` file, above all `APP_KEY`.

Use your database provider's snapshots or `mysqldump` for the database, and your storage provider's versioning or replication for the bucket.

## Before real users arrive

- [ ] `APP_ENV=production`, `APP_DEBUG=false`, and `APP_URL` is the public `https://` address.
- [ ] `.env` is not in version control, and only the application user can read it.
- [ ] MySQL uses a dedicated user, not `root`. Redis, MySQL and the bucket are not reachable from the internet.
- [ ] A test e-mail arrives.
- [ ] The queue worker, real-time server and cron entry are running.
- [ ] `/horizon` is not public.
- [ ] The seeded admin's password is changed, and `SEED_ADMIN_PASSWORD` is removed from `.env`.
- [ ] A backup has been taken and a restore has been tried.
