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

### Start the timer from a Jira work item

A Jira automation rule can add a **Start Chronos timer** link to every work item. A member clicks it in Jira and the Chronos desktop app opens with the timer running on that work item's task. Chronos can't add the rule for you, so set it up once for each Jira project.

**Who sets it up:** someone who can manage projects in Chronos (Owner and Workspace Admin\*) opens the guide, and a Jira project admin creates the rule in Jira. It can be the same person.

1. Open the Chronos project linked to the Jira project and click **Jira automation guide**. The guide is only shown on projects that are linked to Jira and not archived.
2. Click the automation settings link for the Jira project. Jira opens on the project's automation settings.
3. Create a rule with the trigger **Work item created**.
4. Add the action **Add web link to work item**. Paste the link address the guide gives you and use the link text **Start Chronos timer**.
5. Save the rule and turn it on.

From then on, every new work item gets the link. In Jira's new issue view it appears under **Attachments**.

To add the link to the open work items created before the rule, the guide gives you a JQL query for a second rule with a manual trigger. Run that rule only once: running it again adds the link a second time.

**What members see:** clicking the link opens Chronos in the browser, which opens the desktop app. If the app doesn't open, click **Open Chronos app**. If the work item has no Chronos task yet, Chronos creates it first. The timer doesn't start, and the page says why, when:

- the member isn't in the Chronos project,
- the work item is done or is an epic, its Jira project isn't linked to a Chronos project, or the Chronos project is archived,
- Chronos can't reach Jira. Try again in a moment, or check the Jira connection.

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
