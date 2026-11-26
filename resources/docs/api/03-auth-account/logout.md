---
title: Logout
section: Auth & account
order: 5
description: POST /api/auth/logout revokes the current access token and rotates the signing key.
---

Ends the desktop session. The access token used for the request stops working immediately and the member's signing key is discarded, so the next call to [Signing key](/docs/api/signing-key) issues a new one. Other access tokens of the same member are not touched.

## Endpoint

| Property       | Value                                          |
| -------------- | ---------------------------------------------- |
| Method         | `POST`                                         |
| Path           | `/api/auth/logout`                             |
| Route name     | `api.auth.logout`                              |
| Authentication | Sanctum access token (`Authorization: Bearer`) |
| Rate limit     | No route-specific limit                        |

## Parameters

This endpoint takes no parameters.

## Request

```bash
curl -X POST https://<your-chronos-domain>/api/auth/logout \
  -H "Accept: application/json" \
  -H "Authorization: Bearer <access-token>"
```

## Response

`200 OK` with an empty JSON object.

```json
[]
```

> [!NOTE]
> The body is serialized from an empty PHP array, so it is `[]` rather than `{}`. Treat any `200` as success and ignore the body.

## Errors

| Status | When                                       |
| ------ | ------------------------------------------ |
| `401`  | The token is missing, invalid or revoked.  |

```json
{
  "message": "Unauthenticated."
}
```

Authentication, the error format and rate limits are covered in the Guides section.
