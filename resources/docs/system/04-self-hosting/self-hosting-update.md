---
title: Update and troubleshoot
section: Self-Hosting
order: 5
description: Update an existing installation and fix the most common problems.
---

## Before you update

1. Back up the database, the screenshot bucket and your `.env`, see [Keep it running](/docs/self-hosting-operations).
2. Compare the new `.env.example` with your `.env`. New settings appear there.
3. Read the notes of every release between your version and the new one on the repository's **Releases** page for steps that need manual action. `git describe --tags` shows the version you run.

## Update

Run these from the application directory, with `vX.Y.Z` set to the release you are updating to:

```bash
php artisan down
git fetch --tags
git checkout vX.Y.Z
composer install --no-dev --optimize-autoloader
pnpm install
pnpm run build
php artisan migrate --force
php artisan optimize
php artisan horizon:terminate
php artisan up
```

Then restart the real-time server through your supervisor.

To roll back, check out the previous tag and run the same steps. Restore the database backup if the newer release ran migrations.

> [!WARNING]
> Never run `php artisan migrate:fresh` or `php artisan db:wipe` on a real installation. They delete all data.

## Troubleshoot

| Problem                                                             | Fix                                                                                                                                                                                                 |
| ------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `Set SEED_ADMIN_PASSWORD before seeding the production admin user.` | Set `SEED_ADMIN_PASSWORD` in `.env`, then run `php artisan db:seed --force` again.                                                                                                                  |
| Blank page, or `Unable to locate file in Vite manifest`             | Run `pnpm run build`.                                                                                                                                                                               |
| Sign-in never completes                                             | Use HTTPS, and check that `APP_URL` is correct and Redis is reachable.                                                                                                                              |
| Everyone is signed out after an update                              | `APP_KEY` changed. Restore the old key from your backup.                                                                                                                                            |
| E-mail or screenshots are never processed                           | The queue worker is not running, or `APP_ENV` is wrong. Check with `php artisan horizon:status`.                                                                                                    |
| `Connection refused`                                                | Check `DB_HOST` and `REDIS_HOST`, and that the PHP `redis` extension is installed.                                                                                                                  |
| Alerts and summaries do not update                                  | The cron entry for `php artisan schedule:run` is missing.                                                                                                                                           |
| `/horizon` shows 403                                                | Only the seeded admin account (`dev@devsquad.com`) can open it.                                                                                                                                     |
| No live updates                                                     | The real-time server is not running, or `REVERB_*` does not match how browsers reach it. Run `pnpm run build` after changing `VITE_REVERB_*`.                                                       |
| Screenshots fail to upload or show                                  | Check the `AWS_*` values and the bucket, and the upload size limits in your web server and PHP.                                                                                                     |
| No e-mail arrives                                                   | `MAIL_MAILER` is still `log`, or the SMTP settings are wrong.                                                                                                                                       |
| `.env` changes have no effect                                       | Run `php artisan optimize:clear`, then `php artisan optimize`.                                                                                                                                      |
| Desktop app cannot sign in                                          | Use HTTPS, check that the app was built with your server address, and remove any empty `CHRONOS_APP_CALLBACK_URI=` line from `.env`. See [Connect the desktop app](/docs/self-hosting-desktop-app). |

## Logs

Errors are written to `storage/logs`.
