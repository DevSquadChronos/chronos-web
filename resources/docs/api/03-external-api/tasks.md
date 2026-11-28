---
title: Tasks
section: External API
order: 8
description: List the organization's tasks, optionally by project or by last modification.
---

## List tasks

```text
GET /api/external/tasks
```

Returns the organization's tasks ordered by `id`. Combine `modified_since` with paging to sync changes incrementally.

### Query parameters

| Name             | Type    | Required | Description                                                                     |
| ---------------- | ------- | -------- | ------------------------------------------------------------------------------- |
| `page`           | integer | no       | Page number, at least `1`. Default `1`.                                         |
| `limit`          | integer | no       | Items per page, `1` to `200`. Default `200`.                                    |
| `project_id`     | integer | no       | Only tasks of this project. Must be a project of your organization.             |
| `modified_since` | string  | no       | ISO 8601 instant with a time zone. Only tasks updated at or after this instant. |

### Example request

```bash
curl "https://<your-chronos-domain>/api/external/tasks?project_id=4&modified_since=2026-09-01T00:00:00Z" \
  -H "Accept: application/json" \
  -H "Authorization: Bearer <your-api-key>"
```

### Response

`200 OK`, page based (see [Conventions](/docs/api/conventions#pagination)).

```json
{
    "data": [
        {
            "id": 31,
            "project_id": 4,
            "name": "Fix login redirect",
            "jira_key": "MOB-212",
            "status": null,
            "active": true,
            "is_ad_hoc": false,
            "updated_at": "2026-09-03T14:21:08.000Z"
        }
    ],
    "links": {
        "first": "https://<your-chronos-domain>/api/external/tasks?page=1",
        "last": "https://<your-chronos-domain>/api/external/tasks?page=1",
        "prev": null,
        "next": null
    },
    "meta": {
        "current_page": 1,
        "from": 1,
        "last_page": 1,
        "path": "https://<your-chronos-domain>/api/external/tasks",
        "per_page": 200,
        "to": 1,
        "total": 1
    }
}
```

| Field        | Type           | Description                                          |
| ------------ | -------------- | ---------------------------------------------------- |
| `id`         | integer        | Task id.                                             |
| `project_id` | integer        | Project the task belongs to.                         |
| `name`       | string         | Task title.                                          |
| `jira_key`   | string or null | Jira issue key when the task was imported from Jira. |
| `status`     | null           | Always `null`. Reserved for compatibility.           |
| `active`     | boolean        | `false` when the task's project is archived.         |
| `is_ad_hoc`  | boolean        | `true` for tasks created on the fly while tracking.  |
| `updated_at` | string or null | Last modification, UTC with milliseconds.            |

### Errors

| Status | When                                                                                     |
| ------ | ---------------------------------------------------------------------------------------- |
| `401`  | Missing or unknown API key.                                                              |
| `422`  | Invalid query, for example an unknown `project_id` or a `modified_since` without a zone. |
| `429`  | Rate limit exceeded.                                                                     |
