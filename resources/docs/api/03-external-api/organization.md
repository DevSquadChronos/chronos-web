---
title: Organization
section: External API
order: 1
description: Fetch the organization that owns the API key.
---

## Get the organization

```text
GET /api/external/organization
```

Returns the organization the API key belongs to. Use it to verify a key or to read the organization's name and slug.

### Example request

```bash
curl "https://<your-chronos-domain>/api/external/organization" \
  -H "Accept: application/json" \
  -H "Authorization: Bearer <your-api-key>"
```

### Response

`200 OK`

```json
{
    "data": {
        "id": 12,
        "slug": "acme",
        "name": "Acme Inc.",
        "timezone": "UTC"
    }
}
```

| Field      | Type    | Description                                                                            |
| ---------- | ------- | -------------------------------------------------------------------------------------- |
| `id`       | integer | Organization id.                                                                       |
| `slug`     | string  | URL-safe organization identifier.                                                      |
| `name`     | string  | Display name.                                                                          |
| `timezone` | string  | Always `UTC`. Organizations have no time zone setting yet; see each user's `timezone`. |

### Errors

| Status | When                        |
| ------ | --------------------------- |
| `401`  | Missing or unknown API key. |
| `429`  | Rate limit exceeded.        |
