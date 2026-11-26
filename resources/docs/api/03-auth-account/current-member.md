---
title: Current member
section: Auth & account
order: 2
description: GET /api/auth/me returns the signed-in member and their preferences.
---

Returns the member that owns the access token, together with their desktop preferences. The desktop app calls it on start-up to confirm the token still works and to load the member's settings.

## Endpoint

| Property       | Value                                          |
| -------------- | ---------------------------------------------- |
| Method         | `GET`                                          |
| Path           | `/api/auth/me`                                 |
| Route name     | `api.auth.me`                                  |
| Authentication | Sanctum access token (`Authorization: Bearer`) |
| Rate limit     | No route-specific limit                        |

## Parameters

This endpoint takes no parameters.

## Request

```bash
curl https://<your-chronos-domain>/api/auth/me \
  -H "Accept: application/json" \
  -H "Authorization: Bearer <access-token>"
```

## Response

`200 OK`

```json
{
    "member": {
        "id": 7,
        "email": "alex@example.com",
        "name": "Alex Example",
        "avatar": "https://example.com/avatars/alex.png"
    },
    "preferences": {
        "track_reminder": {
            "enabled": true,
            "first_reminder_minutes": 5
        },
        "updated_at": "2026-11-20T09:30:00+00:00"
    }
}
```

> [!NOTE]
> A member who never saved preferences gets the defaults: `track_reminder.enabled` is `false`, `first_reminder_minutes` is `2` and `updated_at` is `null`. See [Preferences](/docs/api/preferences).

## Errors

| Status | When                                      |
| ------ | ----------------------------------------- |
| `401`  | The token is missing, invalid or revoked. |

```json
{
    "message": "Unauthenticated."
}
```

Authentication, the error format and rate limits are covered in the Guides section.
