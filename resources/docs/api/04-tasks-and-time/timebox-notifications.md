---
title: Report a timebox notification
section: Tasks & Time
order: 5
description: Tell Chronos that the app showed a timebox warning or limit notification.
---

## Report a timebox notification

```text
POST /api/organizations/{organization}/tasks/{taskId}/timebox/notifications
```

The desktop app calls this after it showed a notification for the caller's [timebox](/docs/api/timeboxes), so the same notification is not shown again. Reporting a notification that is already recorded keeps the first record and still returns `200`. For a timebox that counts `today` the record is per calendar day in the caller's timezone, for `all_time` it stays until the timebox is edited.

Requires a Sanctum access token and organization membership. Rate limited by the `tracker-sync` limiter. See the Authentication and Rate limiting guides.

### Path parameters

| Name           | Type    | Required | Description                                                                |
| -------------- | ------- | -------- | -------------------------------------------------------------------------- |
| `organization` | string  | yes      | Organization slug. An unknown slug returns `404`, a non-member gets `403`. |
| `taskId`       | integer | yes      | Task id. Must be numeric, otherwise the route does not match (`404`).      |

### Body parameters

| Name   | Type   | Required | Rules                                 | Description                                                                                                      |
| ------ | ------ | -------- | ------------------------------------- | ---------------------------------------------------------------------------------------------------------------- |
| `kind` | string | yes      | `required`, one of `warning`, `limit` | `warning` is the 10-minute warning, `limit` is the time-is-up notification. `warning` needs `warn_before_limit`. |

### Example request

```bash
curl -X POST "https://<your-chronos-domain>/api/organizations/acme/tasks/412/timebox/notifications" \
  -H "Accept: application/json" \
  -H "Content-Type: application/json" \
  -H "Authorization: Bearer <your-access-token>" \
  -d '{"kind": "warning"}'
```

### Response

`200 OK` with the updated timebox.

```json
{
    "timebox": {
        "task_id": 412,
        "limit_seconds": 7200,
        "counts": "today",
        "on_limit": "notify_and_pause",
        "pauses_timer": true,
        "warn_before_limit": true,
        "warning_sent": true,
        "limit_sent": false
    }
}
```

### Errors

| Status | When                                                                                                                                                       |
| ------ | ---------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `403`  | The caller is not a member of the organization. Body: `{"message": "This action is unauthorized."}`.                                                       |
| `404`  | Unknown organization slug, the task is not in the caller's [task list](/docs/api/list-tasks), or the caller has no timebox on it. Body: `{"message": ""}`. |
| `422`  | `kind` is missing or not one of `warning`, `limit`, or `kind` is `warning` on a timebox with `warn_before_limit` set to `false`.                           |

```json
{
    "message": "This timebox has no 10-minute warning.",
    "errors": {
        "kind": ["This timebox has no 10-minute warning."]
    }
}
```
