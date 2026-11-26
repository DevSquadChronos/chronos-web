---
title: Report elapsed time
section: Tracking
order: 7
description: Report the milliseconds tracked since the previous report for a session.
---

Reports a chunk of elapsed tracking time for a session. The server adds `elapsed_ms` to the unsynced time it holds for the session; the next [session upsert](/docs/api/upsert-tracking-session) resets that counter to zero.

## Request

`PATCH /api/organizations/{organization}/tracking/sessions/{clientSessionId}/time`

| Auth                                   | Rate limit     | Signature                                              |
| -------------------------------------- | -------------- | ------------------------------------------------------ |
| Bearer token, organization member only | `tracker-sync` | `X-Signature` headers, see the Tracking lifecycle page |

> [!NOTE]
> See the Authentication, Rate limits and Errors guides for the shared behavior.

The caller must own the session. If the session does not exist yet, the request is accepted only while the same user has a pending session upsert for that `clientSessionId`; otherwise it fails with `404`.

## Parameters

### Path

| Name              | Type   | Description                                              |
| ----------------- | ------ | -------------------------------------------------------- |
| `organization`    | string | The organization slug.                                   |
| `clientSessionId` | string | The `client_session_id` used when upserting the session. |

### Body (JSON)

| Field         | Type    | Required | Rules                                                                                           |
| ------------- | ------- | -------- | ----------------------------------------------------------------------------------------------- |
| `elapsed_ms`  | integer | yes      | 1 to 90 000 (at most 90 seconds per report).                                                    |
| `captured_at` | string  | yes      | Date with offset, format `Y-m-d\TH:i:sP`: `2026-09-04T13:01:00+00:00` or `…Z`. No milliseconds. |

> [!WARNING]
> This request is not idempotent. Each accepted report adds its `elapsed_ms` again, so do not blindly retry a report whose outcome is unknown.

## Example request

```bash
curl -X PATCH https://<your-chronos-domain>/api/organizations/acme/tracking/sessions/3f1c2a8e-6d1b-4b7e-9d0a-5c2f8e7b1a44/time \
  -H "Accept: application/json" \
  -H "Authorization: Bearer <token>" \
  -H "Content-Type: application/json" \
  -H "X-Signature: v1=<signature>" \
  -H "X-Signature-Key-Id: <key-id>" \
  -d '{ "elapsed_ms": 60000, "captured_at": "2026-09-04T13:01:00+00:00" }'
```

## Response

`202 Accepted` with an empty body.

## Errors

| Status        | When                                                                         |
| ------------- | ---------------------------------------------------------------------------- |
| `400` / `409` | Signature headers missing, invalid or outdated, only when enforcement is on. |
| `403`         | Not a member, or the session belongs to another user.                        |
| `404`         | The session does not exist and the user has no pending upsert for it.        |
| `422`         | A rule above failed.                                                         |

Example `422`:

```json
{
    "message": "The elapsed ms field must not be greater than 90000.",
    "errors": {
        "elapsed_ms": ["The elapsed ms field must not be greater than 90000."]
    }
}
```
