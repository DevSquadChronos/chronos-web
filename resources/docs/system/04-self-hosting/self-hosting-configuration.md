---
title: Configure Chronos
section: Self-Hosting
order: 2
description: The .env settings a server needs, plus optional mail, Google and Jira sign-in.
---

All settings live in the `.env` file, created from `.env.example` during [installation](/docs/self-hosting-install). Replace every example value with your own.

> [!WARNING]
> Never commit `.env`. It holds your application key and passwords.

## Settings

Set these. Everything else in `.env.example` can keep its default, except the empty `CHRONOS_APP_CALLBACK_URI=` line, which you must delete or the desktop app cannot sign in.

| Group     | Variable                                                                                          | What it does                                                                            | Example                                   |
| --------- | ------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------- | ----------------------------------------- |
| App       | `APP_NAME`                                                                                        | Name shown in the app and in e-mails.                                                   | `Chronos`                                 |
| App       | `APP_ENV`                                                                                         | Use `production` on a real server.                                                      | `production`                              |
| App       | `APP_DEBUG`                                                                                       | Use `false` on a real server.                                                           | `false`                                   |
| App       | `APP_URL`                                                                                         | Public address of your server, with `https://`.                                         | `https://chronos.example.com`             |
| App       | `APP_KEY`                                                                                         | Application key. Create it with `php artisan key:generate`.                             | generated                                 |
| Database  | `DB_CONNECTION`                                                                                   | Database driver. Keep `mysql`.                                                          | `mysql`                                   |
| Database  | `DB_HOST`, `DB_PORT`                                                                              | Address of your MySQL server.                                                           | `127.0.0.1`, `3306`                       |
| Database  | `DB_DATABASE`                                                                                     | Database name.                                                                          | `chronos`                                 |
| Database  | `DB_USERNAME`, `DB_PASSWORD`                                                                      | Database user. Do not use `root`.                                                       | `chronos`, `<password>`                   |
| Redis     | `CACHE_STORE`, `QUEUE_CONNECTION`, `SESSION_DRIVER`                                               | Cache, queue and sessions. Keep all three at `redis`.                                   | `redis`                                   |
| Redis     | `REDIS_HOST`, `REDIS_PORT`                                                                        | Address of your Redis server.                                                           | `127.0.0.1`, `6379`                       |
| Redis     | `REDIS_PASSWORD`                                                                                  | Redis password, if it has one.                                                          | `<password>`                              |
| Real-time | `BROADCAST_CONNECTION`                                                                            | Live updates. Keep `reverb`.                                                            | `reverb`                                  |
| Real-time | `REVERB_APP_ID`, `REVERB_APP_KEY`, `REVERB_APP_SECRET`                                            | Credentials for the real-time server. Choose random values.                             | `<random>`                                |
| Real-time | `REVERB_HOST`, `REVERB_PORT`, `REVERB_SCHEME`                                                     | Address browsers use to reach the real-time server. On HTTPS use `443` and `https`.     | `chronos.example.com`, `443`, `https`     |
| Real-time | `REVERB_SERVER_HOST`, `REVERB_SERVER_PORT`                                                        | Address the real-time server listens on.                                                | `0.0.0.0`, `8080`                         |
| Real-time | `VITE_REVERB_APP_KEY`, `VITE_REVERB_HOST`, `VITE_REVERB_PORT`, `VITE_REVERB_SCHEME`               | Copies of the `REVERB_*` values for the browser. Keep the references in `.env.example`. | `${REVERB_HOST}`                          |
| Mail      | `MAIL_MAILER`                                                                                     | Use `smtp`. The default `log` sends no e-mail.                                          | `smtp`                                    |
| Mail      | `MAIL_HOST`, `MAIL_PORT`                                                                          | Your SMTP server.                                                                       | `smtp.example.com`, `587`                 |
| Mail      | `MAIL_USERNAME`, `MAIL_PASSWORD`                                                                  | SMTP login.                                                                             | `<user>`, `<password>`                    |
| Mail      | `MAIL_FROM_ADDRESS`, `MAIL_FROM_NAME`                                                             | Sender of all e-mail.                                                                   | `chronos@example.com`                     |
| Storage   | `FILESYSTEM_DISK`                                                                                 | Where screenshots are stored. Keep `s3`.                                                | `s3`                                      |
| Storage   | `AWS_ACCESS_KEY_ID`, `AWS_SECRET_ACCESS_KEY`                                                      | Credentials for the bucket.                                                             | `<key>`, `<secret>`                       |
| Storage   | `AWS_DEFAULT_REGION`, `AWS_BUCKET`                                                                | Region and bucket name.                                                                 | `us-east-1`, `chronos-files`              |
| Storage   | `AWS_URL`                                                                                         | Base URL of the bucket.                                                                 | `https://files.example.com/chronos-files` |
| Storage   | `AWS_ENDPOINT`, `AWS_PUBLIC_ENDPOINT`, `AWS_USE_PATH_STYLE_ENDPOINT`                              | Only for S3-compatible services other than AWS.                                         | `https://s3.example.com`, `true`          |
| Sign-in   | `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET`, `GOOGLE_REDIRECT_URI`, `GOOGLE_CALENDAR_REDIRECT_URI` | Google sign-in and Google Calendar. See below.                                          | see below                                 |
| Sign-in   | `ATLASSIAN_CLIENT_ID`, `ATLASSIAN_CLIENT_SECRET`, `ATLASSIAN_REDIRECT_URI`                        | Jira integration. See below.                                                            | see below                                 |
| First run | `SEED_ADMIN_PASSWORD`                                                                             | Password of the first admin created by the seeder. Remove it after the first run.       | `<strong password>`                       |

> [!WARNING]
> `APP_KEY` is created once. Back it up. If it is lost or replaced, everyone is signed out and encrypted data cannot be read.

After you change a `VITE_` setting, run `pnpm run build` again, because those values are built into the frontend.

## Mail

Chronos sends e-mail for address verification, password resets and invitations. Address verification and password reset e-mails are sent right away while the request is handled, so a wrong mail setting makes sign-up and password reset fail. Invitations, time-off and export e-mails are sent by the queue worker, so it must be running, see [Keep it running](/docs/self-hosting-operations).

```env
MAIL_MAILER=smtp
MAIL_HOST=smtp.example.com
MAIL_PORT=587
MAIL_USERNAME=<user>
MAIL_PASSWORD=<password>
MAIL_FROM_ADDRESS="chronos@example.com"
MAIL_FROM_NAME="${APP_NAME}"
```

## Google sign-in and Calendar (optional)

Create an OAuth client of type web application in the Google Cloud console. Add both redirect addresses below to it.

```env
GOOGLE_CLIENT_ID=<id>
GOOGLE_CLIENT_SECRET=<secret>
GOOGLE_REDIRECT_URI=https://chronos.example.com/auth/google/callback
GOOGLE_CALENDAR_REDIRECT_URI=https://chronos.example.com/integrations/google-calendar/callback
```

## Jira (optional)

Create an OAuth 2.0 app in the Atlassian developer console and use this address as its callback URL.

```env
ATLASSIAN_CLIENT_ID=<id>
ATLASSIAN_CLIENT_SECRET=<secret>
ATLASSIAN_REDIRECT_URI=https://chronos.example.com/integrations/jira/callback
```

Each organization then connects its Jira site from the web app settings.

## Public landing page (optional)

Your server has a public page at `/welcome` that presents Chronos to visitors. Anyone can open it without signing in. Two settings add buttons to it:

```env
CHRONOS_REPOSITORY_URL=https://github.com/<your-org>/chronos
CHRONOS_APP_DOWNLOAD_URL=https://downloads.example.com/Chronos.dmg
```

- `CHRONOS_REPOSITORY_URL` adds the "View on GitHub" buttons, linking to the source code.
- `CHRONOS_APP_DOWNLOAD_URL` adds the "Download for macOS" button. It is the same setting members use to download the desktop app, see [Desktop app](/docs/self-hosting-desktop-app).

Leave a setting empty and its buttons are hidden.

## After you change `.env`

On a running server, clear the cached configuration and rebuild it:

```bash
php artisan optimize:clear
php artisan optimize
```
