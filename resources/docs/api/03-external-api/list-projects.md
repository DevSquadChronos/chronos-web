---
title: List projects
section: External API
group: Projects
order: 3
description: List the organization's projects with their Jira keys.
---

## List projects

```text
GET /api/external/projects
```

Returns the organization's projects ordered by `id`, with the Jira project keys linked to each one. Archived projects are included unless you exclude them.

### Query parameters

| Name               | Type    | Required | Description                                                                             |
| ------------------ | ------- | -------- | --------------------------------------------------------------------------------------- |
| `page`             | integer | no       | Page number, at least `1`. Default `1`.                                                 |
| `limit`            | integer | no       | Items per page, `1` to `200`. Default `200`.                                            |
| `search`           | string  | no       | Case-insensitive match on part of the project name, up to 255 characters.               |
| `include_archived` | boolean | no       | `true`, `false`, `1` or `0`. Default `true`. Pass `false` to list only active projects. |

### Example request

```bash
curl "https://<your-chronos-domain>/api/external/projects?search=mobile&include_archived=false" \
  -H "Accept: application/json" \
  -H "Authorization: Bearer <your-api-key>"
```

### Response

`200 OK`, page based (see [Conventions](/docs/api/conventions#pagination)).

```json
{
    "data": [
        {
            "id": 4,
            "name": "Mobile app",
            "slug": null,
            "archived": false,
            "jira_keys": ["MOB"]
        }
    ],
    "links": {
        "first": "https://<your-chronos-domain>/api/external/projects?page=1",
        "last": "https://<your-chronos-domain>/api/external/projects?page=1",
        "prev": null,
        "next": null
    },
    "meta": {
        "current_page": 1,
        "from": 1,
        "last_page": 1,
        "path": "https://<your-chronos-domain>/api/external/projects",
        "per_page": 200,
        "to": 1,
        "total": 1
    }
}
```

| Field       | Type            | Description                                      |
| ----------- | --------------- | ------------------------------------------------ |
| `id`        | integer         | Project id.                                      |
| `name`      | string          | Project name.                                    |
| `slug`      | null            | Always `null`. Reserved for compatibility.       |
| `archived`  | boolean         | `true` when the project is archived.             |
| `jira_keys` | array of string | Linked Jira project keys, sorted alphabetically. |

### Errors

| Status | When                                            |
| ------ | ----------------------------------------------- |
| `401`  | Missing or unknown API key.                     |
| `422`  | Invalid query, for example `limit` above `200`. |
| `429`  | Rate limit exceeded.                            |
