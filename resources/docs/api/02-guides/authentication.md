---
title: Authentication
section: Guides
order: 1
description: The two credential types, how the desktop app obtains an access token, and how to sign out.
---

Every request sends its credential as a bearer token in the `Authorization` header. Which credential you need depends on the API group.

| Credential           | Used for                                                                  | How you get it                              |
| -------------------- | ------------------------------------------------------------------------- | ------------------------------------------- |
| Organization API key | `/api/external/*`                                                         | Issued for your organization in the web app |
| Sanctum access token | `/api/auth/*`, `/api/calendar/*` and `/api/organizations/*` (desktop app) | The desktop token exchange described below  |

```text
Authorization: Bearer <token-or-api-key>
Accept: application/json
```

## Organization API keys

An API key belongs to exactly one organization and is looked up by its hash. A missing, empty or unknown key is answered with `401`:

```bash
curl https://<your-chronos-domain>/api/external/users \
  -H "Accept: application/json" \
  -H "Authorization: Bearer bad-key"
```

```json
{
    "message": "Unauthenticated."
}
```

## Desktop access tokens

The desktop app signs a user in with an authorization code flow protected by PKCE (RFC 7636). There are no usernames or passwords in the API: the user signs in to the web app in a browser, and the app trades a short-lived code for a token.

### 1. Create a code verifier and challenge

Generate a random `code_verifier` of 43 to 128 characters from `A-Z a-z 0-9 - . _ ~`. The `code_challenge` is the SHA-256 digest of the verifier, base64url encoded without padding (always 43 characters).

```bash
verifier=$(openssl rand -base64 48 | tr '+/' '-_' | tr -d '=\n')
challenge=$(printf '%s' "$verifier" | openssl dgst -sha256 -binary | openssl base64 -A | tr '+/' '-_' | tr -d '=')
```

### 2. Open the authorization page

Open this URL in the user's browser. The user must be signed in to the web app (and have a verified email).

```text
https://<your-chronos-domain>/auth/desktop/authorize
  ?state=<random-string>
  &code_challenge=<challenge>
  &code_challenge_method=S256
  &redirect_uri=dtt-app://auth/callback
```

| Parameter               | Rule                                                                                            |
| ----------------------- | ----------------------------------------------------------------------------------------------- |
| `state`                 | Required, up to 128 characters from `A-Z a-z 0-9 - . _ ~`. Echoed back unchanged.               |
| `code_challenge`        | Required, exactly 43 characters from `A-Z a-z 0-9 - _`.                                         |
| `code_challenge_method` | Required, must be `S256`.                                                                       |
| `redirect_uri`          | Required, must equal the configured callback exactly. The default is `dtt-app://auth/callback`. |

On success the page redirects the user to `redirect_uri?code=<code>&state=<state>`. Compare `state` with the value you sent before continuing.

> [!NOTE]
> An invalid request is answered with a `400` error page that does not say which rule failed. A session started through support impersonation is refused as well, so an impersonated session can never mint a token.

### 3. Exchange the code for a token

The code is 64 random characters, valid for **2 minutes** and usable **once**.

```bash
curl -X POST https://<your-chronos-domain>/api/auth/desktop/token \
  -H "Accept: application/json" \
  -H "Content-Type: application/json" \
  -d '{"code": "<code>", "code_verifier": "<verifier>"}'
```

```json
{
    "token": "<plain-text-token>",
    "member": {
        "id": 1,
        "email": "ora@example.com",
        "name": "Ora Sporer",
        "avatar": null
    }
}
```

Store the token securely. It is shown only once.

| Status | Body                                   | Meaning                                              |
| ------ | -------------------------------------- | ---------------------------------------------------- |
| `400`  | `{"error": "invalid_or_expired_code"}` | Unknown, expired or already used code                |
| `400`  | `{"error": "invalid_code_verifier"}`   | The verifier does not match the challenge            |
| `422`  | Standard validation error              | `code` or `code_verifier` missing or malformed       |
| `429`  | `{"message": "Too Many Attempts."}`    | More than 10 attempts per minute from one IP address |

> [!WARNING]
> A well-formed but wrong `code_verifier` still **consumes** the code. Start again from step 2. A malformed verifier (wrong length or characters) is rejected with `422` before the code is touched, so that case can be retried.

## Token lifetime and abilities

- The token is named `dtt-app` and carries no restricted abilities: it can call every endpoint of the desktop API for the user it belongs to.
- It expires **30 days** after it was issued (`SANCTUM_TOKEN_EXPIRATION`, in minutes, defaults to 43200 and may differ on a self-hosted install).
- There is no refresh endpoint. When a request answers `401`, run the flow again.

## Check the current user

`GET /api/auth/me` returns the signed-in member and their preferences. It is a cheap way to validate a stored token on startup.

```bash
curl https://<your-chronos-domain>/api/auth/me \
  -H "Accept: application/json" \
  -H "Authorization: Bearer <token>"
```

```json
{
    "member": {
        "id": 1,
        "email": "ora@example.com",
        "name": "Ora Sporer",
        "avatar": null
    },
    "preferences": {
        "track_reminder": {
            "enabled": false,
            "first_reminder_minutes": 2
        },
        "updated_at": null
    }
}
```

A missing, malformed, expired or revoked token returns `401`:

```json
{
    "message": "Unauthenticated."
}
```

## Sign out

`POST /api/auth/logout` deletes the token used for the request. Other tokens of the same user stay valid. The call also rotates the user's [payload signing key](#signing-tracking-requests).

```bash
curl -X POST https://<your-chronos-domain>/api/auth/logout \
  -H "Accept: application/json" \
  -H "Authorization: Bearer <token>"
```

```json
[]
```

## Signing tracking requests

Requests that submit tracking data (`/api/organizations/{organization}/tracking/sessions/...`) carry an HMAC signature so the server can detect tampered payloads.

1. Fetch your signing key with `GET /api/auth/signing-key`. The response is never cached.

    ```json
    {
        "key_id": "01m8c2vp6ke1m2bzhxs9vdtkcx",
        "key": "fZQgxHM1Du3ioWkpuVXKxqYEjRXTP4btWlFHw+YsYyc="
    }
    ```

    `key` is 32 random bytes, base64 encoded. Decode it to get the HMAC secret.

2. Build the string to sign, joined by newline characters:

    ```text
    v1
    <HTTP METHOD>
    <request path, without the query string>
    <sha256 hex digest of the raw request body>
    ```

    For `multipart/form-data` uploads the last line is the SHA-256 of the form fields sorted by name as `name=value` lines, followed by one `<file field>_sha256=<hex digest of the file>` line per file, also sorted by name.

3. Send the signature and the key id:

    ```text
    X-Signature: v1=<hex hmac-sha256 of the string to sign>
    X-Signature-Key-Id: <key_id>
    ```

Failures are reported as `{"code": "..."}`: `signature_missing` and `signature_invalid` with status `400`, and `signature_key_outdated` with status `409`. On `409` fetch the signing key again and resend.

> [!NOTE]
> Signature checking is only enforced when the server runs with `PAYLOAD_SIGNATURE_ENFORCE=true`, which is off by default. Always send the signature: enforcement can be switched on without a client change.
