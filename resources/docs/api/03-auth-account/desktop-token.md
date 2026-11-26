---
title: Exchange a desktop code for a token
section: Auth & account
order: 1
description: POST /api/auth/desktop/token trades a one-time authorization code and its PKCE verifier for an access token.
---

The desktop app calls this endpoint after the browser sign-in hands it a one-time `code`. The app proves it started the flow by sending the PKCE `code_verifier` that matches the `code_challenge` it used when it opened the authorization page. On success you receive a Sanctum access token and the signed-in member.

## Endpoint

| Property       | Value                                                  |
| -------------- | ------------------------------------------------------ |
| Method         | `POST`                                                 |
| Path           | `/api/auth/desktop/token`                              |
| Route name     | `api.auth.desktop.token`                               |
| Authentication | None                                                   |
| Rate limit     | `desktop-token`: 10 requests per minute per IP address |

## Parameters

Send a JSON body.

| Name            | In   | Type   | Required | Rules                                                                                          |
| --------------- | ---- | ------ | -------- | ---------------------------------------------------------------------------------------------- |
| `code`          | body | string | yes      | `required`, `string`. The code from the browser callback.                                      |
| `code_verifier` | body | string | yes      | `required`, `string`, 43 to 128 characters, only `A-Z a-z 0-9 - . _ ~` (RFC 7636 section 4.1). |

## Request

```bash
curl -X POST https://<your-chronos-domain>/api/auth/desktop/token \
  -H "Accept: application/json" \
  -H "Content-Type: application/json" \
  -d '{
    "code": "<authorization-code>",
    "code_verifier": "<code-verifier>"
  }'
```

## Response

`200 OK`

```json
{
    "token": "42|AbCdEf0123456789exampleTokenValueNotReal",
    "member": {
        "id": 7,
        "email": "alex@example.com",
        "name": "Alex Example",
        "avatar": "https://example.com/avatars/alex.png"
    }
}
```

`avatar` is `null` when the member has none. Send the token as `Authorization: Bearer <access-token>` on every other desktop endpoint.

> [!WARNING]
> The plain-text token is returned only in this response and cannot be read again. Store it in the operating system's secure storage.

> [!NOTE]
> The authorization code is single use and expires 2 minutes after it is issued. It is consumed by the first request that gets past validation, even when that request then fails with `invalid_code_verifier`.

## Errors

| Status | When                                                                                                      |
| ------ | --------------------------------------------------------------------------------------------------------- |
| `400`  | The code is unknown, already used or expired, or its member no longer exists (`invalid_or_expired_code`). |
| `400`  | `code_verifier` does not match the challenge the code was issued for (`invalid_code_verifier`).           |
| `422`  | `code` or `code_verifier` is missing or malformed. The code is not consumed, so the client can retry.     |
| `429`  | More than 10 requests in a minute from the same IP address.                                               |

```json
{
    "error": "invalid_or_expired_code"
}
```

```json
{
    "error": "invalid_code_verifier"
}
```

```json
{
    "message": "The code verifier field must be at least 43 characters.",
    "errors": {
        "code_verifier": [
            "The code verifier field must be at least 43 characters."
        ]
    }
}
```

Authentication, the error format and rate limits are covered in the Guides section.
