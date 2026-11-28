---
title: Edit time
section: External API
group: Activity
order: 11
description: Add a manual time entry on a project for a member, taking over the finished time it overlaps.
---

## Edit time

```text
POST /api/external/activity/edit-time
```

Adds a manual time entry (source `manual`) for a member on a project and, optionally, a task. The new entry takes over the member's finished time in its range: overlapping finished entries are trimmed, split or deleted, and the change is recorded with your `reason`.

To record paid time off, use [Add PTO](/docs/api/pto). Edit time no longer creates PTO entries.

Rules:

- `project_id` is **required**. The member must be assigned to the project and the project must not be archived.
- `task_id` is optional. When given, the task must belong to that project and cannot be a one-off task.
- The range must end after it starts, **cannot end in the future** and lasts at most 24 hours.
- The range is refused while a running timer of the member overlaps it. The desktop app owns that entry.
- The range is refused when it overlaps a PTO of the member. A PTO is locked and is never overwritten. A range that only touches a PTO's edge is accepted.
- A refused request changes nothing.

### Body

| Name         | Type    | Required | Description                                                                                  |
| ------------ | ------- | -------- | -------------------------------------------------------------------------------------------- |
| `user_id`    | integer | yes      | Member the time is for. Must belong to your organization.                                    |
| `start`      | string  | yes      | ISO 8601 instant with a time zone.                                                           |
| `end`        | string  | yes      | ISO 8601 instant with a time zone. After `start`, not in the future, at most 24 hours later. |
| `project_id` | integer | yes      | Project the member is assigned to. Not archived.                                             |
| `task_id`    | integer | no       | Task of that project. `null` or omitted for no task.                                         |
| `reason`     | string  | yes      | Up to 500 characters.                                                                        |

### Example request

```bash
curl -X POST "https://<your-chronos-domain>/api/external/activity/edit-time" \
  -H "Accept: application/json" \
  -H "Authorization: Bearer <your-api-key>" \
  -H "Content-Type: application/json" \
  -d '{
    "user_id": 1,
    "start": "2026-09-04T12:00:00Z",
    "end": "2026-09-04T13:30:00Z",
    "project_id": 4,
    "task_id": 31,
    "reason": "Forgot to track the call"
  }'
```

### Response

`201 Created`

```json
{
    "data": {
        "id": 902,
        "user_id": 1,
        "start": "2026-09-04T12:00:00.000Z",
        "end": "2026-09-04T13:30:00.000Z",
        "seconds": 5400,
        "source": "manual",
        "project": { "id": 4, "name": "Mobile app" },
        "task": { "id": 31, "name": "Fix login redirect" },
        "reason": "Forgot to track the call"
    }
}
```

The entry has the same shape as the [Worklog](/docs/api/worklog) items.

### Errors

| Status | When                                                                                                                                                                                                                           |
| ------ | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| `401`  | Missing or unknown API key.                                                                                                                                                                                                    |
| `409`  | `code` is `overlaps_pto`: the range overlaps a PTO of the member. A PTO cannot be overwritten.                                                                                                                                 |
| `409`  | `code` is `running_entry_overlaps`: a timer running for the member overlaps the range. Retry after it stops.                                                                                                                   |
| `422`  | Missing or malformed fields, an unknown `user_id`, `end` not after `start`, `end` in the future, a range over 24 hours, `reason` too long, a project the member is not assigned to or archived, or a task not of that project. |
| `429`  | Rate limit exceeded.                                                                                                                                                                                                           |

```json
{
    "message": "Ora Sporer has a PTO on 2026-09-04T12:00:00Z that overlaps the time. A PTO is locked and cannot be overwritten.",
    "code": "overlaps_pto"
}
```
