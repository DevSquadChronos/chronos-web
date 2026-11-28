---
title: Introduction
section: Getting Started
order: 1
description: What the Chronos External API is, where it lives and how requests are authenticated.
---

The Chronos External API gives your own servers, scripts and reporting tools programmatic access to the time tracking data of your organization: members, projects, tasks, time entries and tracked-time statistics. It can also create projects, manage project members, add manual time and add paid time off (PTO).

## Base URL

Every endpoint is served under the `/api/external` prefix of your Chronos domain:

```text
https://<your-chronos-domain>/api/external
```

Replace `<your-chronos-domain>` with the domain your organization uses to open Chronos.

> [!NOTE]
> The API is versioned by route prefix only: no version segment such as `/v1` exists yet. Breaking changes will be announced in these docs.

## Making a request

The API speaks JSON. Send `Accept: application/json` and your organization API key as a bearer token:

```bash
curl https://<your-chronos-domain>/api/external/users \
  -H "Accept: application/json" \
  -H "Authorization: Bearer <your-api-key>"
```

A missing or unknown key is answered with `401 Unauthorized`. See [Authentication](/docs/api/authentication).

> [!WARNING]
> An API key grants access to your whole organization's data. Keep it on the server side and never commit it to a repository.

## Endpoints

| Resource        | Endpoints                                                                                                                                                                                                                        |
| --------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Organization    | [`GET /organization`](/docs/api/organization)                                                                                                                                                                                    |
| Users           | [`GET /users`](/docs/api/users)                                                                                                                                                                                                  |
| Projects        | [`GET /projects`](/docs/api/list-projects), [`POST /projects`](/docs/api/create-project)                                                                                                                                         |
| Project members | [`GET /projects/{projectId}/members`](/docs/api/list-project-members), [`POST /projects/{projectId}/members`](/docs/api/add-project-members), [`DELETE /projects/{projectId}/members/{userId}`](/docs/api/remove-project-member) |
| Tasks           | [`GET /tasks`](/docs/api/tasks)                                                                                                                                                                                                  |
| Time entries    | [`GET /time-entries`](/docs/api/time-entries)                                                                                                                                                                                    |
| Activity        | [`GET /activity/worklog`](/docs/api/worklog), [`POST /activity/edit-time`](/docs/api/edit-time), [`POST /activity/pto`](/docs/api/pto)                                                                                           |
| Stats           | [`GET /stats/total`](/docs/api/stats)                                                                                                                                                                                            |

## Next steps

Read the guides on [Authentication](/docs/api/authentication), [Conventions](/docs/api/conventions), [Errors & validation](/docs/api/errors) and [Rate limiting](/docs/api/rate-limiting) before you start building.
