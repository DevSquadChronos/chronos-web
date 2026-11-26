---
title: Report activity
section: Tracking
order: 5
description: Send one mouse and keyboard activity sample for a tracking session.
---

Reports one activity sample: how active the mouse and keyboard were in the sampling window, plus optional counters and the meeting app in use.

## Request

`POST /api/organizations/{organization}/tracking/sessions/{clientSessionId}/activity`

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

| Field                       | Type    | Required | Rules                                                                                           |
| --------------------------- | ------- | -------- | ----------------------------------------------------------------------------------------------- |
| `mouse_activity_percent`    | integer | yes      | 0 to 100.                                                                                       |
| `keyboard_activity_percent` | integer | yes      | 0 to 100.                                                                                       |
| `keystrokes`                | integer | no       | 0 to 1 000 000, may be `null`.                                                                  |
| `mouse_movements`           | integer | no       | 0 to 1 000 000, may be `null`.                                                                  |
| `meeting_app`               | string  | no       | `zoom`, `microsoft_teams`, `google_meet`, `slack_huddle`, `discord` or `other`; may be `null`.  |
| `captured_at`               | string  | yes      | Date with offset, format `Y-m-d\TH:i:sP`: `2026-09-04T13:05:00+00:00` or `…Z`. No milliseconds. |

A second sample with the same `captured_at` for the same session is ignored, so retries are safe.

## Example request

```bash
curl -X POST https://<your-chronos-domain>/api/organizations/acme/tracking/sessions/3f1c2a8e-6d1b-4b7e-9d0a-5c2f8e7b1a44/activity \
  -H "Accept: application/json" \
  -H "Authorization: Bearer <token>" \
  -H "Content-Type: application/json" \
  -H "X-Signature: v1=<signature>" \
  -H "X-Signature-Key-Id: <key-id>" \
  -d '{
    "mouse_activity_percent": 62,
    "keyboard_activity_percent": 48,
    "keystrokes": 214,
    "mouse_movements": 530,
    "meeting_app": null,
    "captured_at": "2026-09-04T13:05:00+00:00"
  }'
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
    "message": "The mouse activity percent field must not be greater than 100.",
    "errors": {
        "mouse_activity_percent": [
            "The mouse activity percent field must not be greater than 100."
        ]
    }
}
```
