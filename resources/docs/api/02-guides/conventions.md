---
title: Conventions
section: Guides
order: 4
description: Formats and behaviours shared by all endpoints - JSON, timestamps, IDs, time windows and pagination.
---

## JSON

Requests with a body are JSON (`Content-Type: application/json`). Field names are `snake_case`.

## Timestamps

### In requests

Timestamp fields (`from`, `to`, `start`, `end`, `modified_since`) must be an ISO 8601 instant that **carries a time zone**. Four forms are accepted:

```text
2026-09-04T13:00:00Z
2026-09-04T13:00:00.000Z
2026-09-04T13:00:00+02:00
2026-09-04T13:00:00.000+02:00
```

A date without a time, a time without an offset, or a space instead of `T` is rejected with `422`:

```json
{
    "message": "The from must be an ISO 8601 instant carrying a time zone, such as 2026-09-04T13:00:00.000Z.",
    "errors": {
        "from": [
            "The from must be an ISO 8601 instant carrying a time zone, such as 2026-09-04T13:00:00.000Z."
        ]
    }
}
```

### In responses

Timestamps are returned in UTC with milliseconds:

```text
2026-09-04T13:00:00.000Z
```

> [!TIP]
> Parse timestamps with a full ISO 8601 parser instead of a fixed format string, and convert to UTC before comparing.

### Time zones

The API stores and compares instants in UTC. Windows such as `from` and `to` are exact instants, so your client decides where a "day" starts by choosing the instants. Each user has a `timezone` (see [Users](/docs/api/users)) you can use to compute their local day. The organization itself reports `UTC` as its time zone.

## Time windows

Endpoints that take `from` and `to` use a **half-open** window `[from, to)`: an entry starting exactly at `from` is included, one starting exactly at `to` is not. `to` must be after `from`, and the window length is limited:

| Endpoint                                                  | Maximum window |
| --------------------------------------------------------- | -------------- |
| [Worklog](/docs/api/worklog) and [Stats](/docs/api/stats) | 31 days        |
| [Time entries](/docs/api/time-entries)                    | 45 days        |

A window that is too long or ends before it starts is rejected with `422` on the `to` field.

## IDs

Server ids (`user_id`, `project_id`, task and time entry `id`) are integers. Organizations have no id or slug in the URL: the API key selects the organization.

## Pagination

List endpoints come in three flavors:

| Endpoint                                   | Pagination                                                        |
| ------------------------------------------ | ----------------------------------------------------------------- |
| `GET /users`, `GET /projects/{id}/members` | None: the full list is returned in `data`                         |
| `GET /projects`, `/time-entries`           | Page based: `page` and `limit` (default and maximum 200)          |
| `GET /tasks`                               | Cursor based: `limit` (default and maximum 200) and `cursor`      |
| `GET /activity/worklog`                    | Cursor based: `per_page` (default 500, maximum 1000) and `cursor` |

### Page based

Page based responses add `links` and `meta` blocks in the Laravel paginator shape. Request the next page with `page=<n + 1>` until `meta.current_page` equals `meta.last_page`:

```bash
curl "{{ app_url }}/api/external/projects?page=2&limit=100" \
  -H "Accept: application/json" \
  -H "Authorization: Bearer <api-key>"
```

```json
{
    "data": [],
    "links": {
        "first": "{{ app_url }}/api/external/projects?page=1",
        "last": "{{ app_url }}/api/external/projects?page=3",
        "prev": "{{ app_url }}/api/external/projects?page=1",
        "next": "{{ app_url }}/api/external/projects?page=3"
    },
    "meta": {
        "current_page": 2,
        "from": 101,
        "last_page": 3,
        "path": "{{ app_url }}/api/external/projects",
        "per_page": 100,
        "to": 200,
        "total": 250
    }
}
```

### Cursor based

Send back the `next_cursor` value of `meta` as `cursor`, with the same filters, to get the next page:

```bash
curl "{{ app_url }}/api/external/activity/worklog?from=2026-09-01T00:00:00Z&to=2026-09-02T00:00:00Z&per_page=100" \
  -H "Accept: application/json" \
  -H "Authorization: Bearer <api-key>"
```

```json
{
    "data": [],
    "links": {
        "first": null,
        "last": null,
        "prev": null,
        "next": null
    },
    "meta": {
        "path": "{{ app_url }}/api/external/activity/worklog",
        "per_page": 100,
        "next_cursor": null,
        "prev_cursor": null
    }
}
```

When `next_cursor` is `null` there are no more pages. `links.next` holds a ready-made URL for the next page, keeping your other query parameters.

> [!TIP]
> Cursors are opaque. Store them as is and do not build or modify them.

## Empty responses

Some calls answer `204 No Content` without a body, such as adding or removing project members.
