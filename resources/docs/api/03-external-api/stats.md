---
title: Stats
section: External API
order: 13
description: Total worked and idle minutes of one member in a window.
---

## Get total stats

```text
GET /api/external/stats/total
```

Returns the minutes a member worked in the half-open window `[from, to)`, counting all sources (tracked, manual and PTO), and how much of it was idle. Running timers are not counted. The window is evaluated in UTC.

### Query parameters

| Name      | Type    | Required | Description                                                                                           |
| --------- | ------- | -------- | ----------------------------------------------------------------------------------------------------- |
| `user_id` | integer | yes      | Member to report on. Must belong to your organization.                                                |
| `from`    | string  | yes      | ISO 8601 instant with a time zone. Start of the window, inclusive.                                    |
| `to`      | string  | yes      | ISO 8601 instant with a time zone. End of the window, exclusive. After `from`, at most 31 days later. |

### Example request

```bash
curl "{{ app_url }}/api/external/stats/total?user_id=1&from=2026-09-01T00:00:00Z&to=2026-09-08T00:00:00Z" \
  -H "Accept: application/json" \
  -H "Authorization: Bearer <your-api-key>"
```

### Response

`200 OK`

```json
{
    "data": {
        "user_id": 1,
        "total_mins": 1950,
        "idle_mins": 120,
        "idle_mins_ratio": 0.0615
    }
}
```

| Field             | Type    | Description                                                                                                               |
| ----------------- | ------- | ------------------------------------------------------------------------------------------------------------------------- |
| `user_id`         | integer | The member the numbers are for.                                                                                           |
| `total_mins`      | integer | Worked minutes from all sources (`tracked`, `manual` and `pto`), rounded down.                                            |
| `idle_mins`       | integer | Idle minutes, rounded down. Only tracked time can be idle, so manual and PTO time raise `total_mins` but not `idle_mins`. |
| `idle_mins_ratio` | number  | `idle_mins / total_mins` rounded to 4 decimals, `0` when `total_mins` is `0`.                                             |

### Errors

| Status | When                                                                                                      |
| ------ | --------------------------------------------------------------------------------------------------------- |
| `401`  | Missing or unknown API key.                                                                               |
| `422`  | Missing `user_id`, `from` or `to`, an unknown `user_id`, `to` not after `from`, or a window over 31 days. |
| `429`  | Rate limit exceeded.                                                                                      |
