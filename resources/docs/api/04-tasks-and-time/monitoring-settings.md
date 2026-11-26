---
title: Monitoring settings
section: Tasks & Time
order: 10
description: Fetch the monitoring rules that apply to the signed-in member.
---

## Monitoring settings

```text
GET /api/organizations/{organization}/monitoring-settings
```

Returns the monitoring settings the desktop app must follow for the caller. The values are resolved from the most specific level that sets them: the member's own setting, then their role's setting, then the organization's setting, then the built-in defaults.

Requires a Sanctum access token and organization membership. Rate limited by the `tracker-read` limiter. See the Authentication and Rate limiting guides.

### Path parameters

| Name           | Type   | Required | Description                                                                |
| -------------- | ------ | -------- | -------------------------------------------------------------------------- |
| `organization` | string | yes      | Organization slug. An unknown slug returns `404`, a non-member gets `403`. |

The endpoint takes no query string or body.

### Example request

```bash
curl "https://<your-chronos-domain>/api/organizations/acme/monitoring-settings" \
  -H "Accept: application/json" \
  -H "Authorization: Bearer <your-access-token>"
```

### Response

`200 OK`

```json
{
    "monitoringSettings": {
        "screenshotCapture": true,
        "screenshotInterval": 10,
        "blurScreenshots": false,
        "idleReminder": 5,
        "usbMonitoring": true,
        "gitRemoteMonitoring": true
    }
}
```

> [!NOTE]
> This endpoint uses camelCase keys, unlike the other endpoints in this section, which use snake_case.

| Field                 | Type    | Description                                                                  |
| --------------------- | ------- | ---------------------------------------------------------------------------- |
| `screenshotCapture`   | boolean | Whether the app captures screenshots.                                        |
| `screenshotInterval`  | integer | Minutes between screenshots. One of `5`, `10`, `15`.                         |
| `blurScreenshots`     | boolean | Whether captured screenshots are blurred.                                    |
| `idleReminder`        | integer | Minutes of inactivity before the idle reminder. One of `3`, `5`, `10`, `15`. |
| `usbMonitoring`       | boolean | Whether USB device events are reported.                                      |
| `gitRemoteMonitoring` | boolean | Whether Git remote events are reported.                                      |

When nothing is configured the defaults are: capture on, interval `10`, blur off, idle reminder `5`, USB monitoring on, Git remote monitoring on.

### Errors

| Status | When                                                                                                 |
| ------ | ---------------------------------------------------------------------------------------------------- |
| `403`  | The caller is not a member of the organization. Body: `{"message": "This action is unauthorized."}`. |
| `404`  | Unknown organization slug. Body: `{"message": ""}`.                                                  |
