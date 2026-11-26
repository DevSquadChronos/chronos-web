---
title: Errors & validation
section: Guides
order: 3
description: The JSON error bodies the API returns for each status code, with real validation examples.
---

Every response under `/api` is JSON, even for errors and even if you forget the `Accept: application/json` header. Branch on the HTTP status first, then read the body.

## Status codes

| Status | Meaning                                | Body                                          |
| ------ | -------------------------------------- | --------------------------------------------- |
| `400`  | Rejected token exchange or signature   | `{"error": "..."}` or `{"code": "..."}`       |
| `401`  | Missing, invalid or expired credential | `{"message": "Unauthenticated."}`             |
| `403`  | Authenticated but not allowed          | `{"message": "This action is unauthorized."}` |
| `404`  | Unknown route or unknown organization  | `{"message": "..."}`                          |
| `405`  | Wrong HTTP method for the route        | `{"message": "..."}`                          |
| `409`  | Outdated signing key                   | `{"code": "signature_key_outdated"}`          |
| `422`  | Validation failed                      | `{"message": "...", "errors": {...}}`         |
| `429`  | Rate limit exceeded                    | `{"message": "Too Many Attempts."}`           |
| `500`  | Unexpected server error                | `{"message": "Server Error"}`                 |

> [!WARNING]
> Three body shapes exist: `message` (most errors), `error` (desktop token exchange) and `code` (payload signatures). Do not assume every error has a `message` key.

## 401 Unauthenticated

Returned for a missing, unknown, expired or revoked token, and for an unknown external API key. See [Authentication](/docs/api/authentication).

```json
{
    "message": "Unauthenticated."
}
```

## 403 Forbidden

The credential is valid but the caller may not act on this resource, for example an organization they are not an active member of. See [Organizations & tenancy](/docs/api/organizations).

```json
{
    "message": "This action is unauthorized."
}
```

## 404 and 405

An unknown route names the path:

```json
{
    "message": "The route api/nothing-here could not be found."
}
```

An unknown organization slug returns an empty message instead:

```json
{
    "message": ""
}
```

A known path with the wrong method lists the supported ones:

```json
{
    "message": "The DELETE method is not supported for route api/organizations. Supported methods: GET, HEAD."
}
```

## 422 Validation errors

`errors` maps each failing field to a list of messages. Nested fields use dot notation with the array index, such as `periods.0.ended_at`. `message` holds the first error, followed by a count of the others.

Creating a task without the required fields:

```bash
curl -X POST https://<your-chronos-domain>/api/organizations/<slug>/tasks \
  -H "Accept: application/json" \
  -H "Authorization: Bearer <token>" \
  -H "Content-Type: application/json" \
  -d '{"description": "Write the release notes"}'
```

```json
{
    "message": "The title field is required. (and 1 more error)",
    "errors": {
        "title": ["The title field is required."],
        "project_id": ["The project id field is required."]
    }
}
```

A rule that depends on other data fails on the field it concerns:

```json
{
    "message": "The selected project is not available.",
    "errors": {
        "project_id": ["The selected project is not available."]
    }
}
```

Submitting a tracking session whose period ends before it starts reports the failing period by index:

```json
{
    "message": "The selected task is not available in this organization. (and 2 more errors)",
    "errors": {
        "task_id": ["The selected task is not available in this organization."],
        "periods.0.ended_at": ["A period cannot end before it started."],
        "periods": ["A running session must have an open period."]
    }
}
```

Timestamps that are not ISO 8601 instants with a time zone fail with this message (see [Conventions](/docs/api/conventions)):

```json
{
    "message": "The from must be an ISO 8601 instant carrying a time zone, such as 2026-09-04T13:00:00.000Z. (and 1 more error)",
    "errors": {
        "from": [
            "The from must be an ISO 8601 instant carrying a time zone, such as 2026-09-04T13:00:00.000Z."
        ],
        "to": [
            "The to must be an ISO 8601 instant carrying a time zone, such as 2026-09-04T13:00:00.000Z."
        ]
    }
}
```

> [!NOTE]
> Field names in `errors` are the request field names, but the human-readable messages replace underscores with spaces ("The project id field is required."). Match on the key, not the text.

## 429 Too Many Requests

```json
{
    "message": "Too Many Attempts."
}
```

The response carries `Retry-After` and `X-RateLimit-*` headers. See [Rate limiting](/docs/api/rate-limiting).

## 500 Server Error

```json
{
    "message": "Server Error"
}
```

The body never contains details. Retry with backoff; if the failure persists, report the time of the request to support.

> [!TIP]
> Treat `400` and `422` as permanent for that exact payload: fix the request instead of retrying. Retry `429` and `5xx` only, after waiting.
