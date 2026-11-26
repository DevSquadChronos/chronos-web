---
title: Pin and unpin a task
section: Tasks & Time
order: 3
description: Pin a task to the caller's current day, or remove the pin.
---

Pins are per member and per calendar day, in the timezone of the caller's profile. A task pinned today shows `pinned_today: true` in [List tasks](/docs/api/list-tasks).

Both endpoints require a Sanctum access token and organization membership, and are rate limited by the `tracker-sync` limiter. See the Authentication and Rate limiting guides.

## Path parameters

| Name           | Type    | Required | Description                                                                |
| -------------- | ------- | -------- | -------------------------------------------------------------------------- |
| `organization` | string  | yes      | Organization slug. An unknown slug returns `404`, a non-member gets `403`. |
| `taskId`       | integer | yes      | Task id. Must be numeric, otherwise the route does not match (`404`).      |

Neither endpoint takes a query string or a body.

## Pin a task

```text
PUT /api/organizations/{organization}/tasks/{taskId}/pin
```

Pins the task for today. Pinning an already pinned task is a no-op and still returns `200`.

```bash
curl -X PUT "https://<your-chronos-domain>/api/organizations/acme/tasks/412/pin" \
  -H "Accept: application/json" \
  -H "Authorization: Bearer <your-access-token>"
```

`200 OK`

```json
{
    "task_id": 412,
    "pinned_today": true
}
```

## Unpin a task

```text
DELETE /api/organizations/{organization}/tasks/{taskId}/pin
```

Removes today's pin. Unpinning a task that is not pinned is a no-op and still returns `200`.

```bash
curl -X DELETE "https://<your-chronos-domain>/api/organizations/acme/tasks/412/pin" \
  -H "Accept: application/json" \
  -H "Authorization: Bearer <your-access-token>"
```

`200 OK`

```json
{
    "task_id": 412,
    "pinned_today": false
}
```

## Errors

| Status | When                                                                                                                                        |
| ------ | ------------------------------------------------------------------------------------------------------------------------------------------- |
| `403`  | The caller is not a member of the organization. Body: `{"message": "This action is unauthorized."}`.                                        |
| `404`  | Unknown organization slug, or the task does not exist or is not in the caller's [task list](/docs/api/list-tasks). Body: `{"message": ""}`. |
