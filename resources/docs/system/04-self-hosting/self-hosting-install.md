---
title: Install Chronos
section: Self-Hosting
order: 1
description: Install the Chronos server on your own host and create the first admin and organization.
---

This guide runs the Chronos server on your own infrastructure. The desktop app then signs in to your server. Work through the steps in order.

> [!IMPORTANT]
> Chronos is source-available under the Apache License 2.0 with the Commons Clause: you may use and customize it, but not sell it. Before you install it, read the `LICENSE` file and the "Notice for organizations that install Chronos" in the repository's `README.md`. Your organization is responsible for telling its people what Chronos records, listed in [What the app records](/docs/desktop-monitoring).

## What you need

| Requirement             | Notes                                                      |
| ----------------------- | ---------------------------------------------------------- |
| PHP 8.5.12 or newer     | With the `pdo`, `gd` and `redis` (phpredis) extensions.    |
| Composer 2              | Installs the PHP dependencies.                             |
| Node.js and pnpm        | Only to build the frontend assets.                         |
| MySQL server            | Database.                                                  |
| Redis server            | Cache, queues and sessions.                                |
| S3-compatible bucket    | Stores screenshots.                                        |
| SMTP account            | Sends verification, password reset and invitation e-mails. |
| Domain with HTTPS       | Sign-in does not work properly over plain HTTP.            |
| Web server with PHP-FPM | Serves the `public/` directory.                            |

> [!NOTE]
> The `docker-compose.yml` in the repository is a development stack for contributors. Do not use it for a production server.

## Install

1. Get the code onto your server and check out the latest release (its `vX.Y.Z` tag is on the repository's **Releases** page):

    ```bash
    git clone <repo-url> chronos
    cd chronos
    git checkout vX.Y.Z
    ```

2. Install the dependencies:

    ```bash
    composer install --no-dev --optimize-autoloader
    pnpm install
    ```

3. Create your settings file and edit it. The variables you need are in [Configure Chronos](/docs/self-hosting-configuration).

    ```bash
    cp .env.example .env
    ```

    > [!WARNING]
    > Never commit `.env`. It holds your application key and passwords.

4. Generate the application key and create the database tables:

    ```bash
    php artisan key:generate
    php artisan migrate --force
    ```

5. Build the frontend. Do this after `.env` is final, and again after any `VITE_` change:

    ```bash
    pnpm run build
    ```

6. Point your web server at the `public/` directory and send every request that is not an existing file to `public/index.php`, as for any Laravel application.

7. Start the background processes in [Keep it running](/docs/self-hosting-operations). Without them, e-mail, screenshots and alerts do not work.

Open your server address in a browser. You should see the sign-in page. If the page is blank, or shows `Unable to locate file in Vite manifest`, run `pnpm run build` again.

## First run

A new database has no users. Create the first admin and organization in one of two ways.

### Option A: seed the first admin (recommended)

1. In `.env`, set the environment to production and a password for the first admin:

    ```env
    APP_ENV=production
    SEED_ADMIN_PASSWORD=<strong password>
    ```

2. Run the seeder:

    ```bash
    php artisan db:seed --force
    ```

3. Sign in with the e-mail `dev@devsquad.com` and the password you set. Change the password.

4. Remove `SEED_ADMIN_PASSWORD` from `.env`, then refresh the cached configuration:

    ```bash
    php artisan optimize:clear
    php artisan optimize
    ```

The seeder creates this admin user and an organization named `DevSquad`, owned by that user. You can rename the organization in the web app.

> [!WARNING]
> Seed only with `APP_ENV=production`. In any other environment, the seeder fills the database with demo data.

### Option B: register yourself

1. Open your server address and register with an e-mail and password, or with Google if you configured it.
2. Verify your e-mail address. This needs working mail.
3. Create your organization. You become its owner.

### Invite your team

Owners and admins invite people by e-mail from the web app. Invitations expire after 7 days by default.
