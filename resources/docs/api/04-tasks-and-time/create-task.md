---
title: Create a task
section: Tasks & Time
order: 2
description: Create a task in one of your projects and pin it for today.
---

## Create a task

```text
POST /api/organizations/{organization}/tasks
```

Creates a task in a project the caller belongs to and pins it for the caller's current day. The caller becomes the task's requester.

Requires a Sanctum access token and organization membership. Rate limited by the `tracker-sync` limiter. See the Authentication and Rate limiting guides.

### Path parameters

| Name           | Type   | Required | Description                                                                |
| -------------- | ------ | -------- | -------------------------------------------------------------------------- |
| `organization` | string | yes      | Organization slug. An unknown slug returns `404`, a non-member gets `403`. |

### Body parameters

| Name          | Type    | Required | Rules                                           | Description                                                                                         |
| ------------- | ------- | -------- | ----------------------------------------------- | --------------------------------------------------------------------------------------------------- |
| `title`       | string  | yes      | `required`, string, max 255                     | Task title.                                                                                         |
| `description` | string  | no       | nullable, string, max 1000                      | Optional description.                                                                               |
| `project_id`  | integer | yes      | `required`, integer, live project you belong to | Project to create the task in. Archived projects and projects you are not a member of are rejected. |

### Example request

```bash
curl -X POST "https://<your-chronos-domain>/api/organizations/acme/tasks" \
  -H "Accept: application/json" \
  -H "Content-Type: application/json" \
  -H "Authorization: Bearer <your-access-token>" \
  -d '{"title": "Fix invoice rounding", "description": "Totals are off by one cent.", "project_id": 9}'
```

### Response

`201 Created`

```json
{
    "task": {
        "id": 414,
        "title": "Fix invoice rounding",
        "jira_key": null,
        "project": { "id": 9, "name": "Billing" },
        "tracked_seconds_today": 0,
        "tracked_seconds_all_time": 0,
        "pinned_today": true,
        "requested_by": { "id": 12, "name": "Sam Rivera", "avatar": null },
        "calendar_event_id": null,
        "timebox": null
    }
}
```

The task has the same shape as in [List tasks](/docs/api/list-tasks).

### Errors

| Status | When                                                              |
| ------ | ----------------------------------------------------------------- |
| `403`  | The caller is not a member of the organization.                   |
| `404`  | Unknown organization slug.                                        |
| `422`  | Validation failed. Field errors are keyed by body parameter name. |

```json
{
    "message": "The selected project is not available.",
    "errors": {
        "project_id": ["The selected project is not available."]
    }
}
```

A missing `title` or `project_id` returns the standard `The title field is required.` style messages. A `403` has the body `{"message": "This action is unauthorized."}` and an unknown organization answers `404` with `{"message": ""}`.
