---
title: Remove project member
section: External API
group: Members
order: 7
description: Remove a member from a project.
---

## Remove a project member

```text
DELETE /api/external/projects/{projectId}/members/{userId}
```

Removes the member from the project. `userId` must be numeric. Time already tracked by the member is not affected.

### Example request

```bash
curl -X DELETE "https://<your-chronos-domain>/api/external/projects/4/members/2" \
  -H "Accept: application/json" \
  -H "Authorization: Bearer <your-api-key>"
```

### Response

`204 No Content`, empty body.

### Errors

| Status | When                                                                                        |
| ------ | ------------------------------------------------------------------------------------------- |
| `401`  | Missing or unknown API key.                                                                 |
| `404`  | The project does not exist in your organization, or `projectId` or `userId` is not numeric. |
| `429`  | Rate limit exceeded.                                                                        |
