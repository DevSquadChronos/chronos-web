---
title: Worklog
section: External API
group: Activity
order: 10
description: Cursor-paginated feed of finished time entries in a window.
---

## Get the worklog

```text
GET /api/external/activity/worklog
```

Returns finished time entries (those with an end time) that start in the half-open window `[from, to)`, ordered by `started_at` then `id`. Running timers are not included. Use it to feed payroll or reporting jobs.

### Query parameters

| Name       | Type    | Required | Description                                                                                           |
| ---------- | ------- | -------- | ----------------------------------------------------------------------------------------------------- |
| `from`     | string  | yes      | ISO 8601 instant with a time zone. Start of the window, inclusive.                                    |
| `to`       | string  | yes      | ISO 8601 instant with a time zone. End of the window, exclusive. After `from`, at most 31 days later. |
| `user_id`  | integer | no       | Only entries of this member. Must belong to your organization.                                        |
| `per_page` | integer | no       | Items per page, `1` to `1000`. Default `500`.                                                         |
| `cursor`   | string  | no       | The `meta.next_cursor` of the previous page.                                                          |

### Example request

```bash
curl "https://<your-chronos-domain>/api/external/activity/worklog?from=2026-09-01T00:00:00Z&to=2026-09-02T00:00:00Z&per_page=100" \
  -H "Accept: application/json" \
  -H "Authorization: Bearer <your-api-key>"
```

### Response

`200 OK`, cursor based (see [Conventions](/docs/api/conventions#cursor-based)).

```json
{
    "data": [
        {
            "id": 880,
            "user_id": 1,
            "start": "2026-09-01T12:00:00.000Z",
            "end": "2026-09-01T13:30:00.000Z",
            "seconds": 5400,
            "source": "tracked",
            "project": { "id": 4, "name": "Mobile app" },
            "task": { "id": 31, "name": "Fix login redirect" },
            "reason": null
        }
    ],
    "links": {
        "first": null,
        "last": null,
        "prev": null,
        "next": null
    },
    "meta": {
        "path": "https://<your-chronos-domain>/api/external/activity/worklog",
        "per_page": 100,
        "next_cursor": null,
        "prev_cursor": null
    }
}
```

| Field     | Type           | Description                                                           |
| --------- | -------------- | --------------------------------------------------------------------- |
| `id`      | integer        | Time entry id.                                                        |
| `user_id` | integer        | Member the entry belongs to.                                          |
| `start`   | string         | Start of the entry, UTC with milliseconds.                            |
| `end`     | string         | End of the entry, UTC with milliseconds.                              |
| `seconds` | integer        | Seconds counted for the entry, after any manual adjustment.           |
| `source`  | string         | `tracked`, `manual` or `pto`.                                         |
| `project` | object or null | `id` and `name`. `null` when the entry has no project, such as a PTO. |
| `task`    | object or null | `id` and `name`. `null` when the entry has no task.                   |
| `reason`  | string or null | Reason of the latest manual adjustment.                               |

### Errors

| Status | When                                                                                                                                 |
| ------ | ------------------------------------------------------------------------------------------------------------------------------------ |
| `401`  | Missing or unknown API key.                                                                                                          |
| `422`  | Missing or malformed `from` or `to`, `to` not after `from`, a window over 31 days, an unknown `user_id`, or `per_page` above `1000`. |
| `429`  | Rate limit exceeded.                                                                                                                 |
