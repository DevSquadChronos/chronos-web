---
title: Get active session
section: Tracking
order: 2
description: Read the caller's most recent tracking session so a client can resume after a restart.
---

Returns the authenticated user's most recent tracking session in the organization, or `null` when there is none. Use it on start-up to decide whether to continue an existing session.

## Request

`GET /api/organizations/{organization}/tracking/sessions/active`

| Auth                                   | Rate limit     | Signature |
| -------------------------------------- | -------------- | --------- |
| Bearer token, organization member only | `tracker-read` | Not used  |

> [!NOTE]
> See the Authentication, Rate limits and Errors guides for the shared behavior.

## Parameters

### Path

| Name           | Type   | Description            |
| -------------- | ------ | ---------------------- |
| `organization` | string | The organization slug. |

There is no query string or body.

> [!WARNING]
> "Active" means _latest_: the session with the newest `started_at` (ties broken by newest id) is returned whatever its `status`. A `paused` session is returned too, and a session that was fully closed stays the latest one until a newer session starts. Read `status` and `periods` instead of assuming it is running.

## Example request

```bash
curl https://<your-chronos-domain>/api/organizations/acme/tracking/sessions/active \
  -H "Accept: application/json" \
  -H "Authorization: Bearer <token>"
```

## Response

`200 OK`

```json
{
    "session": {
        "id": 482,
        "client_session_id": "3f1c2a8e-6d1b-4b7e-9d0a-5c2f8e7b1a44",
        "task_id": 17,
        "started_at": "2026-09-04T13:00:00+00:00",
        "status": "running",
        "duration_seconds": 1800,
        "time_entry_id": 9031,
        "periods": [
            { "started_at": "2026-09-04T13:00:00.000Z", "time_entry_id": 9030 },
            { "started_at": "2026-09-04T13:20:00.000Z", "time_entry_id": 9031 }
        ]
    }
}
```

| Field               | Type           | Description                                                                                     |
| ------------------- | -------------- | ----------------------------------------------------------------------------------------------- |
| `id`                | integer        | Server id of the session.                                                                       |
| `client_session_id` | string         | The UUID the client chose when it created the session.                                          |
| `task_id`           | integer        | Task the session tracks time against.                                                           |
| `started_at`        | string         | Session start, ISO 8601 with offset.                                                            |
| `status`            | string         | `running` or `paused`.                                                                          |
| `duration_seconds`  | integer        | Total tracked seconds across all periods.                                                       |
| `time_entry_id`     | integer / null | Time entry of the open period; `null` when no period is open or it has no entry yet.            |
| `periods`           | array          | Periods ordered by start. `started_at` is UTC with milliseconds; `time_entry_id` may be `null`. |

When the user has no session:

```json
{ "session": null }
```

## Errors

| Status | When                                           |
| ------ | ---------------------------------------------- |
| `401`  | Missing or invalid token.                      |
| `403`  | The user is not an active organization member. |
| `404`  | Unknown organization slug.                     |
| `429`  | `tracker-read` limit exceeded.                 |
