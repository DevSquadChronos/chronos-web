---
title: Time entries
section: External API
order: 9
description: Detailed time entries in a window, with user, project, task and adjustment info.
---

## List time entries

```text
GET /api/external/time-entries
```

Returns time entries whose `time_basis` timestamp falls in the half-open window `[from, to)`, ordered by `started_at` then `id`. Each entry carries its user, project and task. For a lighter payload of finished entries use the [Worklog](/docs/api/worklog).

### Query parameters

| Name              | Type    | Required | Description                                                                                                                        |
| ----------------- | ------- | -------- | ---------------------------------------------------------------------------------------------------------------------------------- |
| `from`            | string  | yes      | ISO 8601 instant with a time zone. Start of the window, inclusive.                                                                 |
| `to`              | string  | yes      | ISO 8601 instant with a time zone. End of the window, exclusive. Must be after `from`, at most 45 days later.                      |
| `time_basis`      | string  | no       | `started_at` (default) or `updated_at`. Which timestamp the window applies to. Use `updated_at` to pick up edits to older entries. |
| `user_id`         | integer | no       | Only entries of this member.                                                                                                       |
| `project_id`      | integer | no       | Only entries of this project.                                                                                                      |
| `include_deleted` | boolean | no       | `true`, `false`, `1` or `0`. Default `false`. When true, deleted entries are returned and carry `deleted_at`.                      |
| `page`            | integer | no       | Page number, at least `1`. Default `1`.                                                                                            |
| `limit`           | integer | no       | Items per page, `1` to `200`. Default `200`.                                                                                       |

### Example request

```bash
curl "{{ app_url }}/api/external/time-entries?from=2026-09-01T00:00:00Z&to=2026-09-08T00:00:00Z&user_id=1" \
  -H "Accept: application/json" \
  -H "Authorization: Bearer <your-api-key>"
```

### Response

`200 OK`, page based (see [Conventions](/docs/api/conventions#pagination)).

```json
{
    "data": [
        {
            "id": 880,
            "user": { "id": 1, "email": "ora@example.com" },
            "project": { "id": 4, "name": "Mobile app" },
            "task": {
                "id": 31,
                "name": "Fix login redirect",
                "jira_key": "MOB-212"
            },
            "started_at": "2026-09-02T12:00:00.000Z",
            "ended_at": "2026-09-02T13:30:00.000Z",
            "tracked_seconds": 5400,
            "captured_seconds": 5400,
            "mode": "tracked",
            "note": null,
            "manually_adjusted_at": null,
            "updated_at": "2026-09-02T13:30:02.000Z"
        }
    ],
    "links": {
        "first": "{{ app_url }}/api/external/time-entries?page=1",
        "last": "{{ app_url }}/api/external/time-entries?page=1",
        "prev": null,
        "next": null
    },
    "meta": {
        "current_page": 1,
        "from": 1,
        "last_page": 1,
        "path": "{{ app_url }}/api/external/time-entries",
        "per_page": 200,
        "to": 1,
        "total": 1
    }
}
```

| Field                  | Type           | Description                                                                                                      |
| ---------------------- | -------------- | ---------------------------------------------------------------------------------------------------------------- |
| `id`                   | integer        | Time entry id.                                                                                                   |
| `user`                 | object         | `id` and lowercase `email` of the member. `email` is `null` when the member deleted their account; `id` is kept. |
| `project`              | object or null | `id` and `name`. `null` when the entry has no project, such as a PTO.                                            |
| `task`                 | object or null | `id`, `name` and `jira_key` (null unless imported from Jira). `null` when the entry has no task.                 |
| `started_at`           | string         | Start of the entry, UTC with milliseconds.                                                                       |
| `ended_at`             | string or null | End of the entry. `null` while a timer is still running.                                                         |
| `tracked_seconds`      | integer        | Seconds counted for the entry, after any manual adjustment.                                                      |
| `captured_seconds`     | integer        | Seconds the tracker originally captured, before adjustments.                                                     |
| `mode`                 | string         | `tracked`, `manual` or `pto`.                                                                                    |
| `note`                 | string or null | Reason of the latest manual adjustment.                                                                          |
| `manually_adjusted_at` | string or null | When the entry was last adjusted by hand.                                                                        |
| `updated_at`           | string or null | Last modification.                                                                                               |
| `deleted_at`           | string or null | Only present when `include_deleted` is true. `null` for entries that are not deleted.                            |

### Errors

| Status | When                                                                                                                        |
| ------ | --------------------------------------------------------------------------------------------------------------------------- |
| `401`  | Missing or unknown API key.                                                                                                 |
| `422`  | Missing or malformed `from` or `to`, `to` not after `from`, a window over 45 days, or an unknown `user_id` or `project_id`. |
| `429`  | Rate limit exceeded.                                                                                                        |
