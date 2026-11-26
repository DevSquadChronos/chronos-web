---
title: Track a calendar event
section: Tasks & Time
order: 6
description: Find or create the task that represents one of the caller's Google Calendar events.
---

## Track a calendar event

```text
POST /api/organizations/{organization}/calendar/events/{eventId}/task
```

Looks up the Google Calendar event on the caller's connected calendar and returns the task that represents it, creating the task the first time. Use it to start tracking time on a meeting. The caller must have connected Google Calendar in Chronos.

Requires a Sanctum access token and organization membership. Rate limited by the `tracker-sync` limiter. See the Authentication and Rate limiting guides.

### Path parameters

| Name           | Type   | Required | Description                                                                                          |
| -------------- | ------ | -------- | ---------------------------------------------------------------------------------------------------- |
| `organization` | string | yes      | Organization slug. An unknown slug returns `404`, a non-member gets `403`.                           |
| `eventId`      | string | yes      | Google Calendar event id, 1 to 1024 characters of `A-Z`, `a-z`, `0-9`, `_` and `-`. Other ids do not match the route (`404`). |

The endpoint takes no query string or body.

### Example request

```bash
curl -X POST "https://<your-chronos-domain>/api/organizations/acme/calendar/events/q7k2m9d0x4/task" \
  -H "Accept: application/json" \
  -H "Authorization: Bearer <your-access-token>"
```

### Response

`201 Created` when the task was created by this call, `200 OK` when it already existed. The body is the same in both cases.

```json
{
  "task": {
    "id": 420,
    "title": "Sprint planning",
    "jira_key": null,
    "project": { "id": 15, "name": "Google Calendar" },
    "tracked_seconds_today": 0,
    "tracked_seconds_all_time": 0,
    "pinned_today": false,
    "requested_by": null,
    "calendar_event_id": "q7k2m9d0x4",
    "timebox": null
  }
}
```

The task has the same shape as in [List tasks](/docs/api/list-tasks), with time totals measured over the caller's current day.

### Errors

| Status | When                                                                                  | Body `message`                                                  |
| ------ | ------------------------------------------------------------------------------------- | --------------------------------------------------------------- |
| `403`  | The caller is not a member of the organization.                                       | `This action is unauthorized.`                                  |
| `404`  | Unknown organization slug.                                                            | empty string                                                    |
| `404`  | The event is not in the caller's calendar.                                            | `This event is not in your calendar.`                           |
| `409`  | The caller has not connected Google Calendar.                                         | `Connect Google Calendar to track its events.`                  |
| `409`  | Google revoked the access Chronos had to the calendar.                                | `Chronos lost access to Google Calendar. Connect again.`        |
| `503`  | Google Calendar could not be reached.                                                 | `We couldn't reach Google Calendar. Try again in a few minutes.` |

```json
{
  "message": "Connect Google Calendar to track its events."
}
```
