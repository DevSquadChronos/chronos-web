---
title: Authentication
section: Guides
order: 1
description: Generate an organization API key, send it with every request, and learn how it scopes your data.
---

Every request sends an organization API key as a bearer token in the `Authorization` header.

```text
Authorization: Bearer <your-api-key>
Accept: application/json
```

## Get an API key

An organization admin generates the key in the web app. An organization has one key at a time. It belongs to exactly one organization, so requests never carry an organization id or slug: the key alone decides which organization's data you read and write.

### 1. Open the API access card

Go to **Settings → Integrations**. The **API access** card sits next to Jira, Time Doctor and Google Calendar. Until a key exists, it offers a **Generate key** button.

![The Integrations tab in Settings, with the API access card showing a Generate key button](/images/docs/external-api/01-integrations-api-access-card.png)

### 2. Generate and copy the key

Click **Generate key**. A dialog shows the key once, and a toast confirms **API key generated**. Click **Copy** and store the key somewhere safe, such as a secrets manager, before you click **Done**.

![The API key dialog showing the new key with a Copy button](/images/docs/external-api/02-api-key-dialog.png)

> [!NOTE]
> Keys are stored as a hash. The plain key is shown only when it is generated or regenerated, so store it securely right away. If you lose it, [regenerate](#regenerate-or-invalidate-the-key) it.

### 3. Check the card status

After you close the dialog, the card shows a **Connected** status, who generated the key and when, and when it was last used. **Last used** reads `never` until the first successful request.

![The API access card in its Connected state with Regenerate key and Invalidate actions](/images/docs/external-api/03-api-access-connected.png)

## Make your first request

[Organization](/docs/api/organization) is a good first call: it returns the organization that owns the key.

```bash
curl https://<your-chronos-domain>/api/external/organization \
  -H "Accept: application/json" \
  -H "Authorization: Bearer <your-api-key>"
```

A `200` response means the key works, and **Last used** on the card updates.

## Regenerate or invalidate the key

Use the actions on the **Connected** card:

- **Regenerate key** creates a new key and shows it once, like the first time. The old key stops working immediately, so update every system that uses it.
- **Invalidate** asks for confirmation, then removes the key. Every system using it loses access immediately. You can generate a new key at any time.

![The Invalidate the API key confirmation dialog](/images/docs/external-api/04-invalidate-confirmation.png)

> [!NOTE]
> To rotate a key, regenerate it, deploy the new key, and check that **Last used** moves forward. If a key leaks, invalidate it first and generate a new one afterwards.

## Unauthenticated requests

A missing, empty, mistyped, regenerated or invalidated key is answered with `401`:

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

See [Errors](/docs/api/errors) for the other error responses.

## Scope of a key

- Every endpoint is scoped to the organization that owns the key. Ids from another organization (a project, a task or a user) are treated as unknown: they fail validation with `422`, or answer `404` when they are part of the URL.
- A key gives access to **all** members and projects of the organization.
- Requests are rate limited per key and per IP address. See [Rate limiting](/docs/api/rate-limiting).

> [!WARNING]
> Keep API keys on the server side. Never embed one in a browser or mobile app, and never commit it to a repository. If a key leaks, regenerate or invalidate it in the web app.
