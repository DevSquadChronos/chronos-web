---
title: Preferences
section: Auth & account
order: 4
description: GET and PATCH /api/auth/preferences read and update the member's desktop preferences.
---

Preferences belong to the member, not to an organization. `GET` reads them and `PATCH` changes them with a partial update: send only the values you want to change.

## Endpoint

| Property       | Value                                                      |
| -------------- | ---------------------------------------------------------- |
| Methods        | `GET`, `PATCH`                                             |
| Path           | `/api/auth/preferences`                                    |
| Route names    | `api.auth.preferences.show`, `api.auth.preferences.update` |
| Authentication | Sanctum access token (`Authorization: Bearer`)             |
| Rate limit     | `api`: 60 requests per minute per member                   |

## Parameters

`GET` takes no parameters. `PATCH` takes a JSON body:

| Name                                    | In   | Type    | Required | Rules                                                                                     |
| --------------------------------------- | ---- | ------- | -------- | ----------------------------------------------------------------------------------------- |
| `track_reminder`                        | body | object  | yes      | `required`, `array`. Only the keys `enabled` and `first_reminder_minutes` are allowed.    |
| `track_reminder.enabled`                | body | boolean | no       | When present: required, strict boolean. Only JSON `true` or `false`, not `1` or `"true"`. |
| `track_reminder.first_reminder_minutes` | body | integer | no       | When present: required, strict integer between 1 and 120. Not a numeric string.           |

## Request

Read:

```bash
curl https://<your-chronos-domain>/api/auth/preferences \
  -H "Accept: application/json" \
  -H "Authorization: Bearer <access-token>"
```

Update:

```bash
curl -X PATCH https://<your-chronos-domain>/api/auth/preferences \
  -H "Accept: application/json" \
  -H "Content-Type: application/json" \
  -H "Authorization: Bearer <access-token>" \
  -d '{
    "track_reminder": {
      "enabled": true,
      "first_reminder_minutes": 5
    }
  }'
```

## Response

`200 OK` for both methods. `PATCH` returns the preferences as they are after the update.

```json
{
    "track_reminder": {
        "enabled": true,
        "first_reminder_minutes": 5
    },
    "updated_at": "2026-11-20T09:30:00+00:00"
}
```

> [!NOTE]
> A member who never saved anything has the defaults: `enabled` is `false`, `first_reminder_minutes` is `2` and `updated_at` is `null`. Nothing is stored until a sent value differs from the current one, so a `PATCH` that changes nothing leaves `updated_at` as it was.

## Errors

| Status | When                                                                                                      |
| ------ | --------------------------------------------------------------------------------------------------------- |
| `401`  | The token is missing, invalid or revoked.                                                                 |
| `422`  | `PATCH` body is invalid: `track_reminder` missing, an unknown key, or a value of the wrong type or range. |
| `429`  | More than 60 requests in a minute.                                                                        |

```json
{
    "message": "The track reminder field is required.",
    "errors": {
        "track_reminder": ["The track reminder field is required."]
    }
}
```

```json
{
    "message": "The track reminder.first reminder minutes field must be between 1 and 120.",
    "errors": {
        "track_reminder.first_reminder_minutes": [
            "The track reminder.first reminder minutes field must be between 1 and 120."
        ]
    }
}
```

Authentication, the error format and rate limits are covered in the Guides section.
