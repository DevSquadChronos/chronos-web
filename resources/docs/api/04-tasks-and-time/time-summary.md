---
title: Time summary
section: Tasks & Time
order: 9
description: Fetch the caller's tracked seconds for up to five named periods.
---

## Time summary

```text
GET /api/organizations/{organization}/time-summary
```

Sums the caller's own tracked seconds for each requested period. The client chooses what each period means by sending its `from` and `to`, so "today" and "week" follow the caller's timezone and week start rather than the server's. Each period sums the entries whose `started_at` falls in `[from, to)`.

Requires a Sanctum access token and organization membership. Rate limited by the `tracker-read` limiter. See the Authentication and Rate limiting guides.

### Path parameters

| Name           | Type   | Required | Description                                                                |
| -------------- | ------ | -------- | -------------------------------------------------------------------------- |
| `organization` | string | yes      | Organization slug. An unknown slug returns `404`, a non-member gets `403`. |

### Query parameters

| Name               | Type               | Required | Rules                                                                                                 | Description                                                                                     |
| ------------------ | ------------------ | -------- | ----------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------- |
| `periods`          | array              | yes      | `required`, array, 1 to 5 items                                                                       | The periods to sum.                                                                             |
| `periods[i][key]`  | string             | yes      | `required`, one of `today`, `week`, `previous_week`, `month`, `previous_month`, each key at most once | Name the period is reported under.                                                              |
| `periods[i][from]` | ISO 8601 timestamp | yes      | `required`, instant with a time zone                                                                  | Inclusive start.                                                                                |
| `periods[i][to]`   | ISO 8601 timestamp | yes      | `required`, instant with a time zone, after `from`, span at most 45 days                              | Exclusive end.                                                                                  |
| `with_activity`    | boolean            | no       | `sometimes`, boolean                                                                                  | Also return the tracked, idle and manual breakdown for the `today`, `week` and `month` periods. |

Accepted timestamp formats: `2026-09-04T13:00:00Z`, `2026-09-04T13:00:00.000Z`, `2026-09-04T13:00:00+02:00` and `2026-09-04T13:00:00.000+02:00`.

### Example request

The bracketed keys need `-G` with `--data-urlencode`.

```bash
curl -G "https://<your-chronos-domain>/api/organizations/acme/time-summary" \
  -H "Accept: application/json" \
  -H "Authorization: Bearer <your-access-token>" \
  --data-urlencode "periods[0][key]=today" \
  --data-urlencode "periods[0][from]=2026-09-04T03:00:00.000Z" \
  --data-urlencode "periods[0][to]=2026-09-05T03:00:00.000Z" \
  --data-urlencode "periods[1][key]=week" \
  --data-urlencode "periods[1][from]=2026-08-31T03:00:00.000Z" \
  --data-urlencode "periods[1][to]=2026-09-07T03:00:00.000Z" \
  --data-urlencode "with_activity=1"
```

### Response

`200 OK`

```json
{
    "summary": {
        "today": 12600,
        "week": 54000
    },
    "activity": {
        "today": {
            "tracked_seconds": 12600,
            "idle_seconds": 900,
            "manual_seconds": 1800
        },
        "week": {
            "tracked_seconds": 54000,
            "idle_seconds": 3600,
            "manual_seconds": 7200
        }
    }
}
```

| Field      | Type   | Description                                                                                                                                                 |
| ---------- | ------ | ----------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `summary`  | object | Tracked seconds per requested `key`.                                                                                                                        |
| `activity` | object | Only present with `with_activity=1`. Holds an entry for each requested key among `today`, `week` and `month`. It is `{}` when none of those were requested. |

Without `with_activity` the response is `{"summary": {...}}` only.

### Errors

| Status | When                                            |
| ------ | ----------------------------------------------- |
| `403`  | The caller is not a member of the organization. |
| `404`  | Unknown organization slug.                      |
| `422`  | A parameter is missing or invalid.              |

Errors for one period are keyed by its position, for example `periods.1.to`.

```json
{
    "message": "Each period may be asked for once.",
    "errors": {
        "periods.1.key": ["Each period may be asked for once."]
    }
}
```

Other period messages: `The window must end after it starts.` and `The window cannot span more than 45 days.` (both on `periods.N.to`). A `403` has the body `{"message": "This action is unauthorized."}` and an unknown organization answers `404` with `{"message": ""}`.
