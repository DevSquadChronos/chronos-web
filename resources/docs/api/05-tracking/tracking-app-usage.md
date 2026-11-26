---
title: Report app usage
section: Tracking
order: 6
description: Send the time spent in applications and websites during a capture window.
---

Reports how long the user spent in each application or website during one capture window.

## Request

`POST /api/organizations/{organization}/tracking/sessions/{clientSessionId}/app-usage`

| Auth                                   | Rate limit     | Signature                                              |
| -------------------------------------- | -------------- | ------------------------------------------------------ |
| Bearer token, organization member only | `tracker-sync` | `X-Signature` headers, see the Tracking lifecycle page |

> [!NOTE]
> See the Authentication, Rate limits and Errors guides for the shared behavior.

The caller must own the session. If the session does not exist yet, the request is accepted only while the same user has a pending session upsert for that `clientSessionId`; otherwise it fails with `404`.

## Parameters

### Path

| Name              | Type   | Description                                              |
| ----------------- | ------ | -------------------------------------------------------- |
| `organization`    | string | The organization slug.                                   |
| `clientSessionId` | string | The `client_session_id` used when upserting the session. |

### Body (JSON)

| Field                  | Type    | Required | Rules                                                                                           |
| ---------------------- | ------- | -------- | ----------------------------------------------------------------------------------------------- |
| `captured_at`          | string  | yes      | Date with offset, format `Y-m-d\TH:i:sP`: `2026-09-04T13:05:00+00:00` or `…Z`. No milliseconds. |
| `entries`              | array   | yes      | 1 to 50 entries.                                                                                |
| `entries.*.kind`       | string  | yes      | `application` or `website`.                                                                     |
| `entries.*.identifier` | string  | yes      | Up to 255 characters. Trimmed and lowercased by the server before validation.                   |
| `entries.*.seconds`    | integer | yes      | 1 to 3600.                                                                                      |

Extra rules, checked after the field rules pass:

- For `website` entries the identifier must be a bare domain: no scheme, port, path, query, credentials or whitespace (none of `/ ? # @ :`).
- The same `kind` and `identifier` pair cannot appear twice in one request.

## Example request

```bash
curl -X POST https://<your-chronos-domain>/api/organizations/acme/tracking/sessions/3f1c2a8e-6d1b-4b7e-9d0a-5c2f8e7b1a44/app-usage \
  -H "Accept: application/json" \
  -H "Authorization: Bearer <token>" \
  -H "Content-Type: application/json" \
  -H "X-Signature: v1=<signature>" \
  -H "X-Signature-Key-Id: <key-id>" \
  -d '{
    "captured_at": "2026-09-04T13:05:00+00:00",
    "entries": [
      { "kind": "application", "identifier": "Visual Studio Code", "seconds": 240 },
      { "kind": "website", "identifier": "github.com", "seconds": 60 }
    ]
  }'
```

## Response

`202 Accepted` with an empty body.

## Errors

| Status        | When                                                                         |
| ------------- | ---------------------------------------------------------------------------- |
| `400` / `409` | Signature headers missing, invalid or outdated, only when enforcement is on. |
| `403`         | Not a member, or the session belongs to another user.                        |
| `404`         | The session does not exist and the user has no pending upsert for it.        |
| `422`         | A rule above failed.                                                         |

Example `422`:

```json
{
    "message": "A site must be a bare domain, without scheme, port, path, query or credentials.",
    "errors": {
        "entries.1.identifier": [
            "A site must be a bare domain, without scheme, port, path, query or credentials."
        ]
    }
}
```

A duplicate pair fails with `The same app or site is listed more than once.` on `entries`.
