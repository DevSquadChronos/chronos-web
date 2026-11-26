---
title: List time entries
section: Tasks & Time
order: 8
description: Fetch the caller's own time entries inside a time window.
---

## List time entries

```text
GET /api/organizations/{organization}/time-entries
```

Returns the caller's own time entries whose `started_at` falls in `[from, to)`, oldest first. Entries of other members are never returned.

Requires a Sanctum access token and organization membership. Rate limited by the `tracker-read` limiter. See the Authentication and Rate limiting guides.

> [!NOTE]
> At most 500 entries are returned. Longer results are cut silently, with no pagination marker, so request narrower windows when a window can hold more.

### Path parameters

| Name           | Type   | Required | Description                                                                |
| -------------- | ------ | -------- | -------------------------------------------------------------------------- |
| `organization` | string | yes      | Organization slug. An unknown slug returns `404`, a non-member gets `403`. |

### Query parameters

| Name   | Type               | Required | Rules                                                                    | Description                    |
| ------ | ------------------ | -------- | ------------------------------------------------------------------------ | ------------------------------ |
| `from` | ISO 8601 timestamp | yes      | `required`, instant with a time zone                                     | Inclusive start of the window. |
| `to`   | ISO 8601 timestamp | yes      | `required`, instant with a time zone, after `from`, span at most 45 days | Exclusive end of the window.   |

Accepted timestamp formats: `2026-09-04T13:00:00Z`, `2026-09-04T13:00:00.000Z`, `2026-09-04T13:00:00+02:00` and `2026-09-04T13:00:00.000+02:00`.

### Example request

```bash
curl -G "https://<your-chronos-domain>/api/organizations/acme/time-entries" \
  -H "Accept: application/json" \
  -H "Authorization: Bearer <your-access-token>" \
  --data-urlencode "from=2026-09-01T00:00:00.000Z" \
  --data-urlencode "to=2026-09-08T00:00:00.000Z"
```

### Response

`200 OK`

```json
{
    "entries": [
        {
            "id": 90311,
            "started_at": "2026-09-01T13:02:11.000Z",
            "ended_at": "2026-09-01T14:32:11.000Z",
            "tracked_seconds": 5400,
            "source": "tracked",
            "project": { "id": 9, "name": "Billing" },
            "task": { "id": 412, "title": "Fix invoice rounding" }
        },
        {
            "id": 90340,
            "started_at": "2026-09-02T09:00:00.000Z",
            "ended_at": null,
            "tracked_seconds": 1800,
            "source": "manual",
            "project": null,
            "task": null
        }
    ]
}
```

| Field        | Type           | Description                                                        |
| ------------ | -------------- | ------------------------------------------------------------------ |
| `started_at` | string         | UTC timestamp with milliseconds.                                   |
| `ended_at`   | string or null | UTC timestamp with milliseconds, `null` when the entry has no end. |
| `source`     | string         | One of `tracked`, `manual`, `pto`.                                 |
| `project`    | object or null | `id` and `name`, `null` when the entry has no project.             |
| `task`       | object or null | `id` and `title`, `null` when the entry has no task.               |

### Errors

| Status | When                                                              |
| ------ | ----------------------------------------------------------------- |
| `403`  | The caller is not a member of the organization.                   |
| `404`  | Unknown organization slug.                                        |
| `422`  | `from` or `to` is missing or invalid, or the window is not valid. |

```json
{
    "message": "The to must be an ISO 8601 instant carrying a time zone, such as 2026-09-04T13:00:00.000Z.",
    "errors": {
        "to": [
            "The to must be an ISO 8601 instant carrying a time zone, such as 2026-09-04T13:00:00.000Z."
        ]
    }
}
```

Window errors are reported on `to`: `The window must end after it starts.` and `The window cannot span more than 45 days.` A missing parameter gives `The from field is required.` or `The to field is required.` A `403` has the body `{"message": "This action is unauthorized."}` and an unknown organization answers `404` with `{"message": ""}`.
