---
title: Create project
section: External API
group: Projects
order: 4
description: Create a project in the organization.
---

## Create a project

```text
POST /api/external/projects
```

Creates a project in the organization.

### Body

| Name          | Type   | Required | Description                                                   |
| ------------- | ------ | -------- | ------------------------------------------------------------- |
| `name`        | string | yes      | Up to 255 characters. Must be unique within the organization. |
| `description` | string | no       | Up to 1000 characters.                                        |

### Example request

```bash
curl -X POST "https://<your-chronos-domain>/api/external/projects" \
  -H "Accept: application/json" \
  -H "Authorization: Bearer <your-api-key>" \
  -H "Content-Type: application/json" \
  -d '{"name": "Customer portal", "description": "Self-service portal"}'
```

### Response

`201 Created`

```json
{
    "data": {
        "id": 15,
        "name": "Customer portal",
        "slug": null,
        "archived": false,
        "jira_keys": []
    }
}
```

### Errors

| Status | When                                                     |
| ------ | -------------------------------------------------------- |
| `401`  | Missing or unknown API key.                              |
| `422`  | Invalid body, for example a missing or duplicate `name`. |
| `429`  | Rate limit exceeded.                                     |
