---
title: List organizations
section: Auth & account
order: 7
description: GET /api/organizations lists the organizations the member belongs to.
---

Returns every organization the signed-in member is an active member of, with their role in each. The desktop app uses the `slug` to build organization-scoped paths such as `/api/organizations/{slug}/tasks`.

## Endpoint

| Property       | Value                                                                                            |
| -------------- | ------------------------------------------------------------------------------------------------ |
| Method         | `GET`                                                                                            |
| Path           | `/api/organizations`                                                                             |
| Route name     | `api.organizations.index`                                                                        |
| Authentication | Sanctum access token (`Authorization: Bearer`)                                                   |
| Rate limit     | `tracker-read`: 120 requests per minute per member by default (set by `DTT_APP_READ_RATE_LIMIT`) |

## Parameters

This endpoint takes no parameters.

## Request

```bash
curl https://<your-chronos-domain>/api/organizations \
  -H "Accept: application/json" \
  -H "Authorization: Bearer <access-token>"
```

## Response

`200 OK`

```json
{
    "organizations": [
        {
            "id": 3,
            "slug": "acme-co",
            "name": "Acme Co",
            "role": "owner",
            "is_current": true
        },
        {
            "id": 9,
            "slug": "globex",
            "name": "Globex",
            "role": "member",
            "is_current": false
        }
    ]
}
```

| Field        | Type           | Notes                                                                                        |
| ------------ | -------------- | -------------------------------------------------------------------------------------------- |
| `id`         | integer        | Organization id.                                                                             |
| `slug`       | string         | Use it as `{organization}` in organization-scoped paths.                                     |
| `name`       | string         | Display name.                                                                                |
| `role`       | string or null | The member's role slug: `owner`, `admin`, `manager`, `member`, or the slug of a custom role. |
| `is_current` | boolean        | `true` for the organization the member last selected in the web app.                         |

Organizations are sorted by `name`. Memberships that were deactivated are left out. A member with no active membership gets `"organizations": []`.

## Errors

| Status | When                                      |
| ------ | ----------------------------------------- |
| `401`  | The token is missing, invalid or revoked. |
| `429`  | Over the `tracker-read` limit.            |

```json
{
    "message": "Unauthenticated."
}
```

Authentication, the error format and rate limits are covered in the Guides section.
