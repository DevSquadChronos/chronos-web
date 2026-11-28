---
title: List project members
section: External API
group: Members
order: 5
description: List the members assigned to a project.
---

All project member endpoints live under `/api/external/projects/{projectId}/members`. `projectId` must be numeric. A project that does not exist in your organization answers `404`.

## List project members

```text
GET /api/external/projects/{projectId}/members
```

Returns the members assigned to the project ordered by `id`. The response is not paginated and has the same shape as [List users](/docs/api/users).

### Example request

```bash
curl "https://<your-chronos-domain>/api/external/projects/4/members" \
  -H "Accept: application/json" \
  -H "Authorization: Bearer <your-api-key>"
```

### Response

`200 OK`

```json
{
    "data": [
        {
            "id": 1,
            "name": "Ora Sporer",
            "email": "ora@example.com",
            "timezone": "America/Sao_Paulo",
            "deactivated_at": null,
            "active": true,
            "deleted_at": null
        }
    ]
}
```

### Errors

| Status | When                                                                            |
| ------ | ------------------------------------------------------------------------------- |
| `401`  | Missing or unknown API key.                                                     |
| `404`  | The project does not exist in your organization, or `projectId` is not numeric. |
| `429`  | Rate limit exceeded.                                                            |
