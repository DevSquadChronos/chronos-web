---
title: Organizations & tenancy
section: Guides
order: 2
description: How the organization slug scopes desktop API requests and what membership failures look like.
---

Chronos is multi-tenant: projects, tasks and time entries live inside an organization. How a request picks its organization depends on the API group.

| API group                | Organization comes from                                 |
| ------------------------ | ------------------------------------------------------- |
| Desktop app API          | The `{organization}` slug in the URL path               |
| External integration API | The organization that owns the API key, no path segment |

## The organization slug

Desktop endpoints that work with organization data live under a path segment holding the organization **slug**, not its numeric id:

```text
/api/organizations/{organization}/tasks
/api/organizations/{organization}/projects
```

Once the slug resolves, every read and write of that request is scoped to that organization. The same user token works for every organization the user belongs to; only the slug changes.

### Discover the slugs

`GET /api/organizations` lists the organizations the caller is an active member of, ordered by name. It is not scoped to a single organization and takes no slug.

```bash
curl https://<your-chronos-domain>/api/organizations \
  -H "Accept: application/json" \
  -H "Authorization: Bearer <token>"
```

```json
{
    "organizations": [
        {
            "id": 1,
            "slug": "torp-mcdermott-and-orn-kpfp",
            "name": "Torp, McDermott and Orn",
            "role": "member",
            "is_current": false
        }
    ]
}
```

`role` is the caller's role in that organization and `is_current` marks the organization last selected in the web app. Organizations where the member has been deactivated are not listed.

## Membership failures

Two different things can go wrong, and they look different.

### Unknown slug: `404`

If no organization has that slug, the request ends with `404` and an **empty** message:

```bash
curl https://<your-chronos-domain>/api/organizations/does-not-exist/projects \
  -H "Accept: application/json" \
  -H "Authorization: Bearer <token>"
```

```json
{
    "message": ""
}
```

### Not a member: `403`

If the organization exists but the caller is not an active member of it, the request is refused with `403`:

```json
{
    "message": "This action is unauthorized."
}
```

This also applies to members who were deactivated in that organization.

> [!NOTE]
> A slug that does not exist and a slug the caller may not use are distinguishable: `404` with an empty message versus `403`. Do not rely on `404` alone to mean "this organization is not yours".

## Resources outside your reach

Referencing a project or task the caller cannot use does not produce `403` or `404`. It is a validation failure on the field that carried the id, with status `422`:

```json
{
    "message": "The selected project is not available.",
    "errors": {
        "project_id": ["The selected project is not available."]
    }
}
```

Tasks submitted with a tracking session fail the same way, on `task_id`, with the message `The selected task is not available in this organization.` See [Errors & validation](/docs/api/errors) for the full error shape.

> [!TIP]
> After a `422` on `project_id` or `task_id`, refresh the project and task lists for that organization instead of retrying: the item was removed, archived or the caller left the project.

## Tracking data belongs to its owner

Tracking sessions are tied to the user that created them. Submitting an existing `client_session_id` that belongs to another user is refused with `403`, and so is attaching screenshots or time reports to it.

## External API: one key, one organization

Requests to `/api/external/*` have no slug. The API key identifies the organization, and every query is scoped to it. A user id passed to an external endpoint must belong to that organization, otherwise validation fails with `422`. To read data from several organizations, use one API key per organization.
