---
title: Users
section: External API
order: 2
description: List every member of the organization, including deactivated ones.
---

## List users

```text
GET /api/external/users
```

Returns all members of the organization ordered by `id`, including deactivated members. The response is not paginated and the endpoint takes no query string or body. Use a user `id` as `user_id` in the other endpoints.

### Example request

```bash
curl "https://<your-chronos-domain>/api/external/users" \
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
        },
        {
            "id": 2,
            "name": "Sam Lee",
            "email": "sam@example.com",
            "timezone": "UTC",
            "deactivated_at": "2026-08-30T12:00:00.000Z",
            "active": false,
            "deleted_at": null
        }
    ]
}
```

| Field            | Type           | Description                                           |
| ---------------- | -------------- | ----------------------------------------------------- |
| `id`             | integer        | User id.                                              |
| `name`           | string         | Display name.                                         |
| `email`          | string         | Email address.                                        |
| `timezone`       | string         | IANA time zone of the user, `UTC` when none is set.   |
| `deactivated_at` | string or null | When the member was deactivated in this organization. |
| `active`         | boolean        | `false` when `deactivated_at` is set.                 |
| `deleted_at`     | null           | Always `null`. Reserved for compatibility.            |

### Errors

| Status | When                        |
| ------ | --------------------------- |
| `401`  | Missing or unknown API key. |
| `429`  | Rate limit exceeded.        |
