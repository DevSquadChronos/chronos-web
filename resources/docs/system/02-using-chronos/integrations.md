---
title: Integrations and API key
section: Using Chronos
order: 7
description: Connect Google Calendar, Jira and Time Doctor, and create, replace or revoke the organization API key.
---

## Open the Integrations page

Open **Settings**, then **Integrations**.

## Who can do this

- **Google Calendar**: everyone. It's connected to your own account.
- **Jira**, **Time Doctor** and **API access**: Owner and Workspace Admin\*.

\* Default role names. Each organization can rename its roles. See [Members and roles](/docs/members-and-roles).

**Slack** and **GitHub** are marked as coming soon.

## Connect Google Calendar

1. On the **Google Calendar** card, click **Connect**.
2. Sign in with Google.

Your meetings then show next to your tracked time. To stop, click **Disconnect**. Time you already tracked stays.

## Connect Jira

1. On the **Jira** card, click **Connect**.
2. Enter your **Jira site**, for example `yourcompany.atlassian.net`.
3. Sign in with Atlassian.

### Link Jira projects to Chronos projects

1. On the **Jira** card, click **Manage**.
2. Click **Sync now** to fetch your Jira projects.
3. For each Jira project, pick a Chronos project in the **Chronos project** column.
4. Optionally set **Hours / point**, how many hours one story point is worth.

New Jira projects start unlinked. Use the **Unlinked** filter to find them.

To disconnect, open the **Jira actions** menu on the Jira page and click **Disconnect**.

## Import from Time Doctor

1. On the **Time Doctor** card, click **Connect**.
2. Sign in with a Time Doctor owner or admin account.
3. If you manage more than one company, choose one under **Company**.
4. Click **Manage**, optionally set a **Start date** (up to a year back), and click **Start import**.

When it ends, the status says **Finished** or **Finished with failures**. Disconnecting keeps everything already imported.

## Create an API key

An API key lets other systems read your organization's data. It can also create projects, change project members, edit tracked time and add time off.

1. On the **API access** card, click **Generate key**.
2. Copy the key right away. Chronos shows it only once.

> [!WARNING]
> Treat the key like a password. Don't share it or put it in public code.

## Replace or revoke the key

- **Regenerate key** creates a new key. The old one stops working immediately.
- **Invalidate** removes the key. Every system using it loses access immediately.

Update your other systems straight away after either one.

Developers can find everything they need in the [API Reference](/docs/api), starting with [Authentication](/docs/api/authentication).
