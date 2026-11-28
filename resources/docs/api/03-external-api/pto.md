---
title: Add PTO
section: External API
group: Activity
order: 12
description: Record paid time off for a member as a time entry.
---

## Add PTO

```text
POST /api/external/activity/pto
```

Records paid time off (PTO) for a member as a time entry with source `pto`. The new entry takes over the member's finished time in its range: overlapping finished entries are trimmed, split or deleted, and the change is recorded with your `reason`.

To add regular time on a project, use [Edit time](/docs/api/edit-time) instead.

Rules:

- A member gets **at most one PTO per local day**. The day is computed from `start` in the member's own time zone.
- A PTO lasts at most 24 hours and must end after it starts. Unlike [Edit time](/docs/api/edit-time), it may end in the future.
- A PTO has no project or task.
- A PTO is refused while a running timer of the member overlaps the range.
- A PTO is **locked**: once created, [Edit time](/docs/api/edit-time) refuses any range that overlaps it.
- A PTO added through the API never creates an approval request, and it is accepted even when the organization does not allow PTO requests.

### Body

| Name      | Type    | Required | Description                                                               |
| --------- | ------- | -------- | ------------------------------------------------------------------------- |
| `user_id` | integer | yes      | Member the PTO is for. Must belong to your organization.                  |
| `start`   | string  | yes      | ISO 8601 instant with a time zone.                                        |
| `end`     | string  | yes      | ISO 8601 instant with a time zone. After `start`, at most 24 hours later. |
| `reason`  | string  | yes      | Up to 500 characters.                                                     |

### Example request

```bash
curl -X POST "https://<your-chronos-domain>/api/external/activity/pto" \
  -H "Accept: application/json" \
  -H "Authorization: Bearer <your-api-key>" \
  -H "Content-Type: application/json" \
  -d '{
    "user_id": 1,
    "start": "2026-09-04T12:00:00Z",
    "end": "2026-09-04T20:00:00Z",
    "reason": "Public holiday"
  }'
```

### Response

`201 Created`

```json
{
    "data": {
        "id": 901,
        "user_id": 1,
        "start": "2026-09-04T12:00:00.000Z",
        "end": "2026-09-04T20:00:00.000Z",
        "seconds": 28800,
        "source": "pto",
        "project": null,
        "task": null,
        "reason": "Public holiday"
    }
}
```

The entry has the same shape as the [Worklog](/docs/api/worklog) items.

### Errors

| Status | When                                                                                                                   |
| ------ | ---------------------------------------------------------------------------------------------------------------------- |
| `401`  | Missing or unknown API key.                                                                                            |
| `409`  | The member already has a PTO on that local day. The body has no `code`.                                                |
| `409`  | `code` is `running_entry_overlaps`: a timer running for the member overlaps the range. Retry after it stops.           |
| `422`  | Missing or malformed fields, an unknown `user_id`, `end` not after `start`, a PTO over 24 hours, or `reason` too long. |
| `429`  | Rate limit exceeded.                                                                                                   |

Duplicate PTO:

```json
{
    "message": "Ora Sporer already has a PTO on 2026-09-04."
}
```

Running timer:

```json
{
    "message": "Ora Sporer has a timer running since 2026-09-04T13:00:00Z that overlaps the PTO.",
    "code": "running_entry_overlaps"
}
```
