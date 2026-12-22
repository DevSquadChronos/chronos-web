---
title: Connect the desktop app
section: Self-Hosting
order: 4
description: Point the Chronos desktop app at your own server.
---

The desktop app has no accounts of its own. Members sign in through your server in their browser, then the app takes over.

## Point the app at your server

The app reads the server address when it is built. Set the build's server address to the public address of your server, the same as `APP_URL`:

```text
https://chronos.example.com
```

If you use live updates, also set the real-time values to your real-time server. After that, distribute the built app to your team however you prefer. For how members sign in, see [Signing in](/docs/desktop-sign-in).

## Server requirements

- HTTPS on your server address.
- The queue worker running, see [Keep it running](/docs/self-hosting-operations).
- A working screenshot bucket.
- Your web server and PHP set to accept the uploads the app sends.

## Optional settings

These go in the server's `.env`:

| Variable                      | What it does                                                                                                                                                               |
| ----------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `CHRONOS_APP_DOWNLOAD_URL`    | `https` address where members download the app.                                                                                                                            |
| `CHRONOS_APP_START_URI`       | Address that opens the desktop app to start a timer from a Jira link. Defaults to `chronos-app://start-task`. Change it only for a desktop build that uses another scheme. |
| `SANCTUM_TOKEN_EXPIRATION`    | How long a desktop sign-in lasts, in minutes. `43200` is 30 days.                                                                                                          |
| `CHRONOS_APP_MINIMUM_VERSION` | Oldest app version the server accepts, for example `1.2.0`. Older apps can't sign in or send time until they update. Leave it empty to accept every version.               |

> [!WARNING]
> Apps released before this setting existed don't report their version, so the server refuses them as soon as you set a minimum. Make sure your members have updated first.

> [!WARNING]
> Delete the empty `CHRONOS_APP_CALLBACK_URI=` line from `.env`. An empty value blocks desktop sign-in.
