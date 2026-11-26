---
title: Rate limiting
section: Guides
order: 4
description: The request limits per endpoint group, the headers that report them and how to back off.
---

Requests are counted per minute against a named limit. Going over the limit answers `429 Too Many Requests` until the minute window passes. The limits below are the defaults; a self-hosted installation can change some of them through environment variables.

## Limits

| Limit           | Default        | Counted per                    | Applies to                                                                                                                                   |
| --------------- | -------------- | ------------------------------ | -------------------------------------------------------------------------------------------------------------------------------------------- |
| `desktop-token` | 10 per minute  | IP address                     | Desktop token exchange                                                                                                                       |
| `api`           | 60 per minute  | User, or IP if unauthenticated | Signing key and preferences endpoints                                                                                                        |
| `tracker-read`  | 120 per minute | User, or IP if unauthenticated | Desktop read endpoints: organization list, calendar events, tasks, projects, time summary, time entries, active session, monitoring settings |
| `tracker-sync`  | 300 per minute | User, or IP if unauthenticated | Desktop write endpoints: tasks, pins, timeboxes, tracking sessions and their uploads, USB, git and suspicious activity events                |
| `external-api`  | 600 per minute | API key **and** IP address     | Every `/api/external/*` endpoint                                                                                                             |

`tracker-read` (`DTT_APP_READ_RATE_LIMIT`), `tracker-sync` (`DTT_APP_SYNC_RATE_LIMIT`) and `external-api` (`EXTERNAL_API_RATE_LIMIT`) are configurable on self-hosted installs.

`GET /api/auth/me` and `POST /api/auth/logout` are not rate limited.

> [!NOTE]
> Each limit keeps its own counter. Using up `tracker-sync` does not block reads, and reads do not eat into the sync budget. Counters are per user, not per organization: a user working in several organizations shares one budget.

> [!WARNING]
> `/api/external/*` enforces two limits at once: one per API key and one per IP address. Hitting either one blocks the request, so several integrations sharing an egress IP address share its 600 requests per minute.

## Headers

Every response from a rate limited endpoint reports the state of the limit:

| Header                  | Meaning                             |
| ----------------------- | ----------------------------------- |
| `X-RateLimit-Limit`     | Requests allowed in the window      |
| `X-RateLimit-Remaining` | Requests left in the current window |

A `429` response adds:

| Header              | Meaning                                 |
| ------------------- | --------------------------------------- |
| `Retry-After`       | Seconds to wait before the next attempt |
| `X-RateLimit-Reset` | Unix timestamp when the limit resets    |

```bash
curl -i https://<your-chronos-domain>/api/organizations \
  -H "Accept: application/json" \
  -H "Authorization: Bearer <token>"
```

```text
HTTP/1.1 429 Too Many Requests
X-RateLimit-Limit: 120
X-RateLimit-Remaining: 0
Retry-After: 60
X-RateLimit-Reset: 1795702047
Content-Type: application/json
```

```json
{
    "message": "Too Many Attempts."
}
```

## Retry guidance

- Wait at least `Retry-After` seconds before retrying a `429`. Do not retry earlier.
- Watch `X-RateLimit-Remaining` and slow down before it reaches zero instead of reacting to the first `429`.
- For other transient failures use exponential backoff with jitter, for example 1 s, 2 s, 4 s plus a random delay, with a sensible cap.
- Do not send parallel bursts. Sending the same data twice is safe for the idempotent submissions described in [Conventions](/docs/api/conventions), but it still counts against the limit.

> [!TIP]
> For bulk reads from the external API, request larger pages instead of more pages, and spread jobs over time rather than starting them all on the hour.
