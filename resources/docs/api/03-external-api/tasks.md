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

Returns the organization's tasks ordered by `id`. Combine `modified_since` with the cursor to sync changes incrementally. Send the same filters on every page.

### Query parameters

| Name             | Type    | Required | Description                                                                     |
| ---------------- | ------- | -------- | ------------------------------------------------------------------------------- |
| `cursor`         | string  | no       | `meta.next_cursor` of the previous page. Omit for the first page.               |
| `limit`          | integer | no       | Items per page, `1` to `200`. Default `200`.                                    |
| `project_id`     | integer | no       | Only tasks of this project. Must be a project of your organization.             |
| `modified_since` | string  | no       | ISO 8601 instant with a time zone. Only tasks updated at or after this instant. |

### Example request

```bash
curl "{{ app_url }}/api/external/tasks?project_id=4&modified_since=2026-09-01T00:00:00Z" \
  -H "Accept: application/json" \
  -H "Authorization: Bearer <your-api-key>"
```

### Response

`200 OK`, cursor based (see [Conventions](/docs/api/conventions#pagination)).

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
        "first": null,
        "last": null,
        "prev": null,
        "next": null
    },
    "meta": {
        "path": "{{ app_url }}/api/external/tasks",
        "per_page": 200,
        "next_cursor": null,
        "prev_cursor": null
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

| Status | When                                                                                                                      |
| ------ | ------------------------------------------------------------------------------------------------------------------------- |
| `401`  | Missing or unknown API key.                                                                                               |
| `422`  | Invalid query, for example an unknown `project_id`, a `modified_since` without a zone or a `cursor` that is not a string. |
| `429`  | Rate limit exceeded.                                                                                                      |
