---
title: Calendar events
section: Auth & account
order: 6
description: GET /api/calendar/events lists the member's Google Calendar events inside a time window.
---

Returns events from the Google Calendar account the member connected in Chronos, for a window of at most 50 hours. The desktop app uses it to offer meetings as tasks to track. A member without a connected calendar still gets a `200`, with `connected` set to `false`.

## Endpoint

| Property       | Value                                                                                            |
| -------------- | ------------------------------------------------------------------------------------------------ |
| Method         | `GET`                                                                                            |
| Path           | `/api/calendar/events`                                                                           |
| Route name     | `api.calendar.events.index`                                                                      |
| Authentication | Sanctum access token (`Authorization: Bearer`)                                                   |
| Rate limit     | `tracker-read`: 120 requests per minute per member by default (set by `DTT_APP_READ_RATE_LIMIT`) |

## Parameters

| Name   | In    | Type   | Required | Rules                                                                                                                                                       |
| ------ | ----- | ------ | -------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `from` | query | string | yes      | ISO 8601 instant with a time zone, such as `2026-11-26T08:00:00.000Z` or `2026-11-26T08:00:00+02:00`. Fractional seconds, if any, must be exactly 3 digits. |
| `to`   | query | string | yes      | Same format as `from`. Must be after `from`. The window `from` to `to` cannot exceed 50 hours.                                                              |

## Request

```bash
curl -G https://<your-chronos-domain>/api/calendar/events \
  -H "Accept: application/json" \
  -H "Authorization: Bearer <access-token>" \
  --data-urlencode "from=2026-11-26T00:00:00.000Z" \
  --data-urlencode "to=2026-11-27T00:00:00.000Z"
```

## Response

`200 OK`, calendar connected:

```json
{
    "connected": true,
    "account": "alex@example.com",
    "events": [
        {
            "id": "7k2m9q4x8d3v5t1y0zabc",
            "name": "Sprint planning",
            "starts_at": "2026-11-26T14:00:00.000Z",
            "ends_at": "2026-11-26T15:00:00.000Z",
            "all_day": false
        }
    ]
}
```

`200 OK`, no calendar connected, or Google access was revoked:

```json
{
    "connected": false,
    "account": null,
    "events": []
}
```

Timestamps are always UTC with milliseconds.

## Errors

| Status | When                                                                            |
| ------ | ------------------------------------------------------------------------------- |
| `401`  | The token is missing, invalid or revoked.                                       |
| `422`  | `from` or `to` is missing, malformed, out of order or spans more than 50 hours. |
| `429`  | Over the `tracker-read` limit.                                                  |
| `503`  | Google Calendar could not be reached.                                           |

```json
{
    "message": "The window must report when it starts. (and 1 more error)",
    "errors": {
        "from": ["The window must report when it starts."],
        "to": ["The window must report when it ends."]
    }
}
```

```json
{
    "message": "The window must end after it starts.",
    "errors": {
        "to": ["The window must end after it starts."]
    }
}
```

```json
{
    "message": "The from must be an ISO 8601 instant carrying a time zone, such as 2026-09-04T13:00:00.000Z.",
    "errors": {
        "from": [
            "The from must be an ISO 8601 instant carrying a time zone, such as 2026-09-04T13:00:00.000Z."
        ]
    }
}
```

A window longer than 50 hours fails on `to` with `The window cannot span more than 50 hours.`

```json
{
    "message": "We couldn't reach Google Calendar. Try again in a few minutes."
}
```

Authentication, the error format and rate limits are covered in the Guides section.
