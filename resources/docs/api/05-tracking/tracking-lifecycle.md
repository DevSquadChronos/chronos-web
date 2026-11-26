---
title: Tracking lifecycle
section: Tracking
order: 1
description: How a desktop client starts, syncs and closes a tracking session, and what the server enforces along the way.
---

The tracker endpoints let a client report work as it happens: one **tracking session** per task, made of one or more **periods** (the spans where the timer actually ran), plus the activity, screenshots and app usage captured inside it. All paths are relative to `https://<your-chronos-domain>/api/organizations/{organization}`, where `{organization}` is the organization slug.

> [!NOTE]
> Authentication, the error format and rate limit numbers are covered by the Authentication, Errors and Rate limits guides. This section only lists what is specific to tracking.

## Endpoints at a glance

| Endpoint                                              | Purpose                                      | Limiter        | Response |
| ----------------------------------------------------- | -------------------------------------------- | -------------- | -------- |
| `GET tracking/sessions/active`                        | Read the caller's latest session             | `tracker-read` | `200`    |
| `POST tracking/sessions`                              | Create or replace a session (upsert)         | `tracker-sync` | `202`    |
| `POST tracking/sessions/{clientSessionId}/screenshots` | Upload one screenshot (multipart)            | `tracker-sync` | `202`    |
| `POST tracking/sessions/{clientSessionId}/activity`   | Report one activity sample                   | `tracker-sync` | `202`    |
| `POST tracking/sessions/{clientSessionId}/app-usage`  | Report time spent in apps and sites          | `tracker-sync` | `202`    |
| `PATCH tracking/sessions/{clientSessionId}/time`      | Report elapsed time since the last report    | `tracker-sync` | `202`    |

The device and security event endpoints (USB devices, Git remotes, suspicious activity) are independent of sessions; see their own pages at the end of this section.

## Flow

1. **Resume.** On start-up call `GET tracking/sessions/active`. It returns the caller's most recent session, or `{"session": null}`. Check `status` before continuing it.
2. **Start.** Generate a UUID v4 on the client and send `POST tracking/sessions` with it as `client_session_id`, the `task_id`, the session `started_at`, `status: "running"` and one open period (`ended_at: null`).
3. **Report.** While the timer runs, send `activity`, `app-usage` and `screenshots` requests using the same `client_session_id` in the path, and periodic `time` reports.
4. **Pause, resume, stop.** Send the full session again with `POST tracking/sessions`: close the open period (`ended_at` set) and use `status: "paused"`, or add a new open period to resume. Every upsert carries **all** periods of the session, see [Idempotency](#idempotency).

## Idempotency

The client generates every identifier, so any request can be retried safely after a network failure.

| Identifier          | Where                                      | Retry behavior                                                                                       |
| ------------------- | ------------------------------------------ | ---------------------------------------------------------------------------------------------------- |
| `client_session_id` | Session upsert body, `{clientSessionId}`   | A session is keyed by this UUID and the user. Re-sending replaces its state; no duplicate is created. |
| `client_id`         | Screenshot body                            | Re-uploading the same `client_id` updates the existing screenshot instead of adding another one.      |
| `captured_at`       | Activity body                              | A second activity sample with the same `captured_at` for the session is ignored.                      |
| `client_event_id`   | USB, Git remote and suspicious activity    | Replaying an id never records a second event.                                                         |

A session that already exists for another user is rejected with `403`.

## Asynchronous processing

Session writes are accepted, not applied, when the response arrives. The five session endpoints store the submission and answer `202 Accepted` with an empty body; a queue worker applies them afterwards.

- Submissions for one `client_session_id` are processed **in the order they were received**, one at a time.
- Child submissions (activity, app usage, screenshots, time) are only applied once the session exists. Send the upsert first; the server accepts a child request while the upsert is still pending.
- A submission that is rejected while being applied (for example the task is no longer available, the user left the organization, or a screenshot falls outside every period) is **not reported back** to the client. Use `GET tracking/sessions/active` to confirm the state the server holds.

A child request for a session that neither exists nor has a pending upsert from the same user is refused immediately: `404` for activity, app usage and time, `403` for screenshots.

## Payload signature

The session endpoints (`POST tracking/sessions`, its screenshots, activity and app usage children, and `PATCH …/time`) go through a payload signature check. The check only rejects requests when the deployment enforces it, but clients should **always send the headers**.

| Header               | Value                                                          |
| -------------------- | -------------------------------------------------------------- |
| `X-Signature`        | `v1=` followed by the lowercase hex HMAC-SHA256 of the string below |
| `X-Signature-Key-Id` | The `key_id` returned by `GET /api/auth/signing-key`           |

The HMAC key is the base64-decoded `key` from the same response. The signed string is four lines joined by `\n`:

```text
v1
<HTTP method>
<request path, without the query string>
<body digest>
```

- **JSON body:** the body digest is the hex SHA-256 of the raw request body, byte for byte.
- **Multipart body:** the digest is the hex SHA-256 of these lines joined by `\n`: every form field as `name=value`, sorted by name, then every file as `name_sha256=<hex SHA-256 of the file>`, sorted by name. Nested fields use dot notation.

```bash
BODY='{"elapsed_ms":60000,"captured_at":"2026-09-04T13:01:00+00:00"}'
PATH_ONLY="/api/organizations/acme/tracking/sessions/3f1c2a8e-6d1b-4b7e-9d0a-5c2f8e7b1a44/time"
DIGEST=$(printf '%s' "$BODY" | openssl dgst -sha256 -hex | awk '{print $NF}')
SIGNED=$(printf 'v1\nPATCH\n%s\n%s' "$PATH_ONLY" "$DIGEST")
KEY_HEX=$(printf '%s' "$SIGNING_KEY" | base64 -d | xxd -p -c 256)
SIGNATURE=$(printf '%s' "$SIGNED" | openssl dgst -sha256 -mac HMAC -macopt hexkey:"$KEY_HEX" -hex | awk '{print $NF}')

curl -X PATCH "https://<your-chronos-domain>$PATH_ONLY" \
  -H "Accept: application/json" \
  -H "Authorization: Bearer <token>" \
  -H "Content-Type: application/json" \
  -H "X-Signature: v1=$SIGNATURE" \
  -H "X-Signature-Key-Id: $SIGNING_KEY_ID" \
  -d "$BODY"
```

When enforcement is on, failures answer with a JSON body carrying a `code`:

| Status | `code`                   | Meaning                                                                   |
| ------ | ------------------------ | ------------------------------------------------------------------------- |
| `400`  | `signature_missing`      | No `X-Signature` header.                                                  |
| `409`  | `signature_key_outdated` | The key id is missing or no longer current. Fetch the signing key again.  |
| `400`  | `signature_invalid`      | The signature does not match the request.                                 |

## Device and security events

USB device events, Git remote events and suspicious activity reports are sent with their own `client_event_id` and do not need a session. They are covered on the USB device events, Git remote events and Suspicious activity events pages.
