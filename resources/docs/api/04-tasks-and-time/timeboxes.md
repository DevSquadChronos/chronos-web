---
title: Timeboxes
section: Tasks & Time
order: 4
description: Create, change and remove the caller's time limit on a task.
---

A timebox is a personal time limit a member sets on a task. Each member has at most one timebox per task and other members' timeboxes are never visible or editable. The desktop app uses it to notify, or to notify and pause the timer, when the limit is reached.

All three endpoints require a Sanctum access token and organization membership, and are rate limited by the `tracker-sync` limiter. See the Authentication and Rate limiting guides.

## Path parameters

| Name           | Type    | Required | Description                                                                |
| -------------- | ------- | -------- | -------------------------------------------------------------------------- |
| `organization` | string  | yes      | Organization slug. An unknown slug returns `404`, a non-member gets `403`. |
| `taskId`       | integer | yes      | Task id. Must be numeric, otherwise the route does not match (`404`).      |

## Body parameters (create and update)

| Name                | Type    | Required | Rules                                                                                        | Description                                                                                        |
| ------------------- | ------- | -------- | -------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------- |
| `limit_seconds`     | integer | yes      | `required`, integer, min 60, multiple of 60, max 86400 for `today` or 3600000 for `all_time` | Time limit in seconds, in whole minutes.                                                           |
| `counts`            | string  | yes      | `required`, one of `today`, `all_time`                                                       | `today` counts the caller's time on the current day, `all_time` counts all their time on the task. |
| `on_limit`          | string  | yes      | `required`, one of `notify`, `notify_and_pause`                                              | What happens when the limit is reached. `notify_and_pause` also pauses the timer.                  |
| `warn_before_limit` | boolean | yes      | `required`, boolean                                                                          | Send a warning 10 minutes before the limit.                                                        |

## The timebox object

```json
{
    "task_id": 412,
    "limit_seconds": 7200,
    "counts": "today",
    "on_limit": "notify_and_pause",
    "pauses_timer": true,
    "warn_before_limit": true,
    "warning_sent": false,
    "limit_sent": false
}
```

| Field          | Type    | Description                                                                                                                                                                  |
| -------------- | ------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `pauses_timer` | boolean | `true` when `on_limit` is `notify_and_pause`.                                                                                                                                |
| `warning_sent` | boolean | The 10-minute warning was already reported. Always `false` when `warn_before_limit` is `false`.                                                                              |
| `limit_sent`   | boolean | The limit notification was already reported. For `counts: today` the flag resets each day in the caller's timezone, for `all_time` it stays set until the timebox is edited. |

## Create a timebox

```text
POST /api/organizations/{organization}/tasks/{taskId}/timebox
```

```bash
curl -X POST "https://<your-chronos-domain>/api/organizations/acme/tasks/412/timebox" \
  -H "Accept: application/json" \
  -H "Content-Type: application/json" \
  -H "Authorization: Bearer <your-access-token>" \
  -d '{"limit_seconds": 7200, "counts": "today", "on_limit": "notify_and_pause", "warn_before_limit": true}'
```

`201 Created`

```json
{
    "timebox": {
        "task_id": 412,
        "limit_seconds": 7200,
        "counts": "today",
        "on_limit": "notify_and_pause",
        "pauses_timer": true,
        "warn_before_limit": true,
        "warning_sent": false,
        "limit_sent": false
    }
}
```

## Update a timebox

```text
PATCH /api/organizations/{organization}/tasks/{taskId}/timebox
```

Takes the same body as create, and every field is still required. The update replaces the settings and arms both notifications again, so `warning_sent` and `limit_sent` come back `false`.

```bash
curl -X PATCH "https://<your-chronos-domain>/api/organizations/acme/tasks/412/timebox" \
  -H "Accept: application/json" \
  -H "Content-Type: application/json" \
  -H "Authorization: Bearer <your-access-token>" \
  -d '{"limit_seconds": 10800, "counts": "all_time", "on_limit": "notify", "warn_before_limit": false}'
```

`200 OK`

```json
{
    "timebox": {
        "task_id": 412,
        "limit_seconds": 10800,
        "counts": "all_time",
        "on_limit": "notify",
        "pauses_timer": false,
        "warn_before_limit": false,
        "warning_sent": false,
        "limit_sent": false
    }
}
```

## Delete a timebox

```text
DELETE /api/organizations/{organization}/tasks/{taskId}/timebox
```

No body.

```bash
curl -X DELETE "https://<your-chronos-domain>/api/organizations/acme/tasks/412/timebox" \
  -H "Accept: application/json" \
  -H "Authorization: Bearer <your-access-token>"
```

`204 No Content` with an empty body.

## Errors

| Status | When                                                                                                                                                                                            |
| ------ | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `403`  | The caller is not a member of the organization. Body: `{"message": "This action is unauthorized."}`.                                                                                            |
| `404`  | Unknown organization slug, or the task is not in the caller's [task list](/docs/api/list-tasks). Also on update and delete when the caller has no timebox on the task. Body: `{"message": ""}`. |
| `422`  | Create and update: validation failed. Create: the caller already has a timebox on the task.                                                                                                     |

```json
{
    "message": "The limit seconds field must be a multiple of 60.",
    "errors": {
        "limit_seconds": ["The limit seconds field must be a multiple of 60."]
    }
}
```

Creating a second timebox on the same task is reported on `task_id`:

```json
{
    "message": "This task already has a timebox.",
    "errors": {
        "task_id": ["This task already has a timebox."]
    }
}
```
