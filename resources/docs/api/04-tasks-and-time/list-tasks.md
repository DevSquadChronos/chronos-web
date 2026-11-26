---
title: List tasks
section: Tasks & Time
order: 1
description: Fetch the tasks the signed-in member can track, with pin state, timebox and tracked time.
---

## List tasks

```text
GET /api/organizations/{organization}/tasks
```

Returns the tasks in the live (not archived) projects the caller belongs to, ordered by project name, then task title. Completed Jira tasks and ad-hoc tasks are left out. Tasks created from a calendar event are listed only for the member who created them, and only for 45 days after creation. Each task carries whether it is pinned for the caller's current day, who requested it, the caller's own timebox if any, and the time the caller tracked on it.

Requires a Sanctum access token and organization membership. Rate limited by the `tracker-read` limiter. See the Authentication and Rate limiting guides.

### Path parameters

| Name           | Type   | Required | Description                                                                |
| -------------- | ------ | -------- | -------------------------------------------------------------------------- |
| `organization` | string | yes      | Organization slug. An unknown slug returns `404`, a non-member gets `403`. |

### Query parameters

| Name   | Type               | Required            | Rules                                                                                         | Description                                                   |
| ------ | ------------------ | ------------------- | --------------------------------------------------------------------------------------------- | ------------------------------------------------------------- |
| `from` | ISO 8601 timestamp | when `to` is sent   | nullable, `required_with:to`, instant with a time zone                                        | Start of the window `tracked_seconds_today` is measured over. |
| `to`   | ISO 8601 timestamp | when `from` is sent | nullable, `required_with:from`, instant with a time zone, after `from`, span at most 48 hours | End of the window.                                            |

Accepted timestamp formats: `2026-09-04T13:00:00Z`, `2026-09-04T13:00:00.000Z`, `2026-09-04T13:00:00+02:00` and `2026-09-04T13:00:00.000+02:00`.

> [!NOTE]
> Without the `from`/`to` window the endpoint skips the time totals: `tracked_seconds_today` and `tracked_seconds_all_time` are `0`, and `timebox.tracked_seconds` and `timebox.remaining_seconds` are `null`. Send the window to get real numbers. `tracked_seconds_all_time` is not limited to the window.

### Example request

```bash
curl -G "https://<your-chronos-domain>/api/organizations/acme/tasks" \
  -H "Accept: application/json" \
  -H "Authorization: Bearer <your-access-token>" \
  --data-urlencode "from=2026-09-04T03:00:00.000Z" \
  --data-urlencode "to=2026-09-05T03:00:00.000Z"
```

### Response

`200 OK`

```json
{
    "tasks": [
        {
            "id": 412,
            "title": "Fix invoice rounding",
            "jira_key": "ACME-87",
            "project": { "id": 9, "name": "Billing" },
            "tracked_seconds_today": 5400,
            "tracked_seconds_all_time": 28800,
            "pinned_today": true,
            "requested_by": {
                "id": 31,
                "name": "Dana Whitfield",
                "avatar": null
            },
            "calendar_event_id": null,
            "timebox": {
                "task_id": 412,
                "limit_seconds": 7200,
                "counts": "today",
                "on_limit": "notify_and_pause",
                "pauses_timer": true,
                "warn_before_limit": true,
                "warning_sent": false,
                "limit_sent": false,
                "tracked_seconds": 5400,
                "remaining_seconds": 1800
            }
        },
        {
            "id": 413,
            "title": "Write release notes",
            "jira_key": null,
            "project": { "id": 9, "name": "Billing" },
            "tracked_seconds_today": 0,
            "tracked_seconds_all_time": 0,
            "pinned_today": false,
            "requested_by": null,
            "calendar_event_id": null,
            "timebox": null
        }
    ]
}
```

| Field                       | Type            | Description                                                                                          |
| --------------------------- | --------------- | ---------------------------------------------------------------------------------------------------- |
| `jira_key`                  | string or null  | Jira issue key, only for tasks imported from Jira.                                                   |
| `pinned_today`              | boolean         | Whether the caller pinned the task for their current calendar day, in the timezone of their profile. |
| `requested_by`              | object or null  | `id`, `name` and `avatar` of the member who requested the task.                                      |
| `calendar_event_id`         | string or null  | Google Calendar event the task was created from.                                                     |
| `timebox`                   | object or null  | The caller's own timebox. See [Timeboxes](/docs/api/timeboxes) for the base fields.                  |
| `timebox.tracked_seconds`   | integer or null | Time counted toward the limit: today's time for `counts: today`, all-time for `counts: all_time`.    |
| `timebox.remaining_seconds` | integer or null | `limit_seconds - tracked_seconds`. Negative once the limit is exceeded.                              |

### Errors

| Status | When                                                              |
| ------ | ----------------------------------------------------------------- |
| `403`  | The caller is not a member of the organization.                   |
| `404`  | Unknown organization slug.                                        |
| `422`  | Invalid `from` or `to`. Field errors are keyed by parameter name. |

```json
{
    "message": "The window cannot span more than 48 hours.",
    "errors": {
        "to": ["The window cannot span more than 48 hours."]
    }
}
```

Other `422` messages: `The window must report when it starts.` (`from` missing), `The window must report when it ends.` (`to` missing), `The window must end after it starts.` and `The to must be an ISO 8601 instant carrying a time zone, such as 2026-09-04T13:00:00.000Z.` (the field name changes with the parameter).

A `403` has the body `{"message": "This action is unauthorized."}` and an unknown organization answers `404` with `{"message": ""}`.
