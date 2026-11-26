---
title: Signing key
section: Auth & account
order: 3
description: GET /api/auth/signing-key returns the per-member key used to sign tracking payloads.
---

Returns the member's payload signing key. The desktop app uses it to sign tracking requests that the server verifies. The same key is returned on every call until it is rotated, and the server creates one on first use.

## Endpoint

| Property       | Value                                          |
| -------------- | ---------------------------------------------- |
| Method         | `GET`                                          |
| Path           | `/api/auth/signing-key`                        |
| Route name     | `api.auth.signing-key`                         |
| Authentication | Sanctum access token (`Authorization: Bearer`) |
| Rate limit     | `api`: 60 requests per minute per member       |

## Parameters

This endpoint takes no parameters.

## Request

```bash
curl https://<your-chronos-domain>/api/auth/signing-key \
  -H "Accept: application/json" \
  -H "Authorization: Bearer <access-token>"
```

## Response

`200 OK`, with the header `Cache-Control: no-store`.

```json
{
  "key_id": "01kb2m7q4x9d3v8e5t6y1z0abc",
  "key": "q3v9Zk1m0Xw8nB5tR2yLc7HfJ4aPdS6uEoGiNx1TvUw="
}
```

| Field    | Type   | Notes                                                    |
| -------- | ------ | -------------------------------------------------------- |
| `key_id` | string | Lowercase ULID identifying the key.                      |
| `key`    | string | Base64 encoding of 32 random bytes.                      |

> [!NOTE]
> The key is rotated when the member logs out through [Logout](/docs/api/logout) or when an administrator runs the `signing-key:rotate` console command. Fetch it again after a rotation. Do not cache the response in shared storage.

## Errors

| Status | When                                       |
| ------ | ------------------------------------------ |
| `401`  | The token is missing, invalid or revoked.  |
| `429`  | More than 60 requests in a minute.         |

```json
{
  "message": "Unauthenticated."
}
```

Authentication, the error format and rate limits are covered in the Guides section.
