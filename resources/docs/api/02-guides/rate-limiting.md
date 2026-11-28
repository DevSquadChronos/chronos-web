---
title: Rate limiting
section: Guides
order: 2
description: The request limit, the headers that report it and how to back off.
---

Requests are counted per minute. Going over the limit answers `429 Too Many Requests` until the minute window passes.

## Limit

| Limit          | Default        | Counted per                | Applies to                       |
| -------------- | -------------- | -------------------------- | -------------------------------- |
| `external-api` | 600 per minute | API key **and** IP address | Every `/api/external/*` endpoint |

A self-hosted installation can change the limit with the `EXTERNAL_API_RATE_LIMIT` environment variable.

> [!WARNING]
> Two limits are enforced at once: one per API key and one per IP address. Hitting either one blocks the request, so several integrations sharing an egress IP address share its 600 requests per minute.

## Headers

Every response reports the state of the limit:

| Header                  | Meaning                             |
| ----------------------- | ----------------------------------- |
| `X-RateLimit-Limit`     | Requests allowed in the window      |
| `X-RateLimit-Remaining` | Requests left in the current window |

A `429` response adds:

| Header              | Meaning                                 |
| ------------------- | --------------------------------------- |
| `Retry-After`       | Seconds to wait before the next attempt |
| `X-RateLimit-Reset` | Unix timestamp when the limit resets    |

```text
HTTP/1.1 429 Too Many Requests
X-RateLimit-Limit: 600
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
- Do not send parallel bursts.

> [!TIP]
> For bulk reads, request larger pages instead of more pages, and spread jobs over time rather than starting them all on the hour.
