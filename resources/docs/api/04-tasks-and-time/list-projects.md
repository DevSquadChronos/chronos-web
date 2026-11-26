---
title: List projects
section: Tasks & Time
order: 7
description: Fetch the projects the signed-in member can create tasks in.
---

## List projects

```text
GET /api/organizations/{organization}/projects
```

Returns the live (not archived) projects the caller is a member of, ordered by name. The built-in Google Calendar project is not listed. Use a project `id` as `project_id` in [Create a task](/docs/api/create-task).

Requires a Sanctum access token and organization membership. Rate limited by the `tracker-read` limiter. See the Authentication and Rate limiting guides.

### Path parameters

| Name           | Type   | Required | Description                                                                |
| -------------- | ------ | -------- | -------------------------------------------------------------------------- |
| `organization` | string | yes      | Organization slug. An unknown slug returns `404`, a non-member gets `403`. |

The endpoint takes no query string or body.

### Example request

```bash
curl "https://<your-chronos-domain>/api/organizations/acme/projects" \
  -H "Accept: application/json" \
  -H "Authorization: Bearer <your-access-token>"
```

### Response

`200 OK`

```json
{
    "projects": [
        { "id": 9, "name": "Billing" },
        { "id": 4, "name": "Mobile app" }
    ]
}
```

### Errors

| Status | When                                                                                                 |
| ------ | ---------------------------------------------------------------------------------------------------- |
| `403`  | The caller is not a member of the organization. Body: `{"message": "This action is unauthorized."}`. |
| `404`  | Unknown organization slug. Body: `{"message": ""}`.                                                  |
