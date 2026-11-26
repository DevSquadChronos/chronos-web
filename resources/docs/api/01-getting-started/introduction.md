---
title: Introduction
section: Getting Started
order: 1
description: What the Chronos API is, where it lives and how requests are authenticated.
---

The Chronos API gives programmatic access to the same time tracking data you see in the web app. Two groups of endpoints exist today, each with its own audience and authentication method.

## Base URL

Every endpoint is served under the `/api` prefix of your Chronos domain:

```text
https://<your-chronos-domain>/api
```

Replace `<your-chronos-domain>` with the domain your organization uses to open Chronos.

> [!NOTE]
> The API is versioned by route prefix only: everything lives under `/api` and no version segment such as `/v1` exists yet. Breaking changes will be announced in these docs.

## API groups

| Group                    | Prefix                                              | Authentication       | Intended for                                  |
| ------------------------ | --------------------------------------------------- | -------------------- | --------------------------------------------- |
| External integration API | `/api/external`                                     | Organization API key | Your own servers, scripts and reporting tools |
| Desktop app API          | `/api/organizations/{organization}` and `/api/auth` | Sanctum access token | The Chronos desktop tracker                   |

Both groups are rate limited. Requests over the limit receive a `429 Too Many Requests` response.

## Making a request

The API speaks JSON. Send `Accept: application/json` so errors are returned as JSON as well.

External integration requests authenticate with an organization API key sent as a bearer token:

```bash
curl https://<your-chronos-domain>/api/external/users \
  -H "Accept: application/json" \
  -H "Authorization: Bearer <your-api-key>"
```

A missing or unknown key is answered with `401 Unauthorized`.

> [!WARNING]
> An API key grants access to your whole organization's data. Keep it on the server side and never commit it to a repository.

## Next steps

More guides are on their way: authentication, the external integration endpoints, and the desktop app API reference.
