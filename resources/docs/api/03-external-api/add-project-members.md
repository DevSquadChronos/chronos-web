---
title: Add project members
section: External API
group: Members
order: 6
description: Assign one or more members to a project.
---

## Add project members

```text
POST /api/external/projects/{projectId}/members
```

Assigns one or more members to the project.

### Body

| Name       | Type             | Required | Description                                                                                            |
| ---------- | ---------------- | -------- | ------------------------------------------------------------------------------------------------------ |
| `user_ids` | array of integer | yes      | At least one id, without duplicates. Every id must belong to an **active** member of the organization. |

### Example request

```bash
curl -X POST "https://<your-chronos-domain>/api/external/projects/4/members" \
  -H "Accept: application/json" \
  -H "Authorization: Bearer <your-api-key>" \
  -H "Content-Type: application/json" \
  -d '{"user_ids": [1, 2]}'
```

### Response

`204 No Content`, empty body.

If any id is not an active member of the organization, nothing is added and the request fails with `422`:

```json
{
    "message": "One or more selected members are not active members of this organization.",
    "errors": {
        "user_ids": [
            "One or more selected members are not active members of this organization."
        ]
    }
}
```

### Errors

| Status | When                                                                            |
| ------ | ------------------------------------------------------------------------------- |
| `401`  | Missing or unknown API key.                                                     |
| `404`  | The project does not exist in your organization, or `projectId` is not numeric. |
| `422`  | Invalid `user_ids`.                                                             |
| `429`  | Rate limit exceeded.                                                            |
