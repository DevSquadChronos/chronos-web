---
title: Errors & validation
section: Guides
order: 3
description: The JSON error bodies the API returns for each status code, with real validation examples.
---

Every response under `/api` is JSON, even for errors and even if you forget the `Accept: application/json` header. Branch on the HTTP status first, then read the body.

## Status codes

| Status | Meaning                               | Body                                  |
| ------ | ------------------------------------- | ------------------------------------- |
| `401`  | Missing, invalid or unknown API key   | `{"message": "Unauthenticated."}`     |
| `404`  | Unknown route or unknown resource     | `{"message": "..."}`                  |
| `405`  | Wrong HTTP method for the route       | `{"message": "..."}`                  |
| `409`  | Conflict with existing PTO or a timer | `{"message": "...", "code": "..."}`   |
| `422`  | Validation failed                     | `{"message": "...", "errors": {...}}` |
| `429`  | Rate limit exceeded                   | `{"message": "Too Many Attempts."}`   |
| `500`  | Unexpected server error               | `{"message": "Server Error"}`         |

## 401 Unauthenticated

Returned for a missing, empty or unknown API key. See [Authentication](/docs/api/authentication).

```json
{
    "message": "Unauthenticated."
}
```

## 404 and 405

An unknown route names the path:

```json
{
    "message": "The route api/external/nothing-here could not be found."
}
```

A known path with the wrong method lists the supported ones:

```json
{
    "message": "The DELETE method is not supported for route api/external/users. Supported methods: GET, HEAD."
}
```

A project id in the URL that does not exist in your organization (for example `GET /projects/999/members`) also answers `404`.

## 409 Conflict

Only [Edit time](/docs/api/edit-time) and [Add PTO](/docs/api/pto) answer `409`. Except for a duplicate PTO, the body carries a machine readable `code`:

| `code`                   | Endpoint  | Meaning                                                           |
| ------------------------ | --------- | ----------------------------------------------------------------- |
| `overlaps_pto`           | Edit time | The range overlaps a PTO of the member. A PTO is locked.          |
| `running_entry_overlaps` | Both      | A timer running for the member overlaps the range. Retry later.   |
| none                     | Add PTO   | The member already has a PTO on that local day. Only `message`.   |

```json
{
    "message": "Ora Sporer has a timer running since 2026-09-04T13:00:00Z that overlaps the time.",
    "code": "running_entry_overlaps"
}
```

A duplicate PTO has no `code`:

```json
{
    "message": "Ora Sporer already has a PTO on 2026-09-04."
}
```

## 422 Validation errors

`errors` maps each failing field to a list of messages. Nested fields use dot notation with the array index, such as `user_ids.0`. `message` holds the first error, followed by a count of the others.

Creating a project without a name:

```bash
curl -X POST https://<your-chronos-domain>/api/external/projects \
  -H "Accept: application/json" \
  -H "Authorization: Bearer <api-key>" \
  -H "Content-Type: application/json" \
  -d '{"description": "Customer portal"}'
```

```json
{
    "message": "The name field is required.",
    "errors": {
        "name": ["The name field is required."]
    }
}
```

A window longer than the endpoint allows fails on `to`:

```json
{
    "message": "The window cannot span more than 31 days.",
    "errors": {
        "to": ["The window cannot span more than 31 days."]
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
> Field names in `errors` are the request field names, but the human-readable messages replace underscores with spaces ("The user id field is required."). Match on the key, not the text.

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
> Treat `409` and `422` as permanent for that exact payload: fix the request instead of retrying. Retry `429` and `5xx` only, after waiting.
