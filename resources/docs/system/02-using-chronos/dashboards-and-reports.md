---
title: Dashboards, reports and screencasts
section: Using Chronos
order: 5
description: See your time on a dashboard, dig into reports, and review or delete screencasts.
---

## Find your numbers

Dashboards give a quick picture. Reports let you dig deeper and export. Screencasts are the screenshots captured while time is tracked.

## Who sees what

| Page                                   | Who sees it                                    |
| -------------------------------------- | ---------------------------------------------- |
| **User** dashboard                     | Everyone                                       |
| **Team** dashboard                     | Owner, and roles with **View team dashboard**  |
| **Company** dashboard                  | Owner, and roles with **View team dashboard**  |
| **Reports**                            | Owner, and roles with **View team dashboard**  |
| Security data on the Company dashboard | Owner, and roles with **View security events** |
| The **Suspicious activity** report tab | Owner, and roles with **View security events** |
| Your own screencasts                   | Everyone                                       |
| Other people's screencasts             | Owner, Workspace Admin\*, Product Manager\*    |

What you can open follows the permissions of your role, set on **Roles**. The Owner always has every permission. By default, Workspace Admin\* and Product Manager\* have **View team dashboard**, and Workspace Admin\* also has **View security events**.

With **View team dashboard**, you open the Company, Team and User dashboards and Reports. Owners and Workspace Admins\* see the whole organization. Every other role with it, Product Manager\* or a role your organization created, sees the projects they are part of and the people they manage. Without it, you open the User dashboard only. The User dashboard always shows your own time, whatever your role.

\* Default role names. Each organization can rename its roles. See [Members and roles](/docs/members-and-roles).

## Open a dashboard

1. Click **Dashboard** in the sidebar.
2. Use the tabs at the top to switch between the dashboards you can open.
3. Pick a period, such as **Today** or **Past 7 days**. Choose **Date range** for your own dates.

Times use your time zone. See [Time and time off](/docs/time-and-time-off).

### What each dashboard shows

**User** is your own time.

- **Time tracked**, **Productive usage**, **Meeting time**, **Idle minutes** and **Manual time**.
- A timeline of one day, with **Timeline report** to open that day.
- Your recent screencasts and top websites, applications and tasks.
- **Export** downloads your time as a CSV file.

**Team** compares the people you manage. Owners and Workspace Admins\* compare everyone in the organization.

- Filter by **Project**, **Role** and people.
- **Compare people** ranks everyone by tracked, productive, idle and meeting time.
- **Unusual activity** points out things worth a look.
- **Export** downloads a CSV file.

**Company** is an overview of the organization. Owners and Workspace Admins\* see everyone. A Product Manager\* sees the projects they are part of and the people they manage.

- A short checklist helps new organizations get started: add a project, add a task and invite your team.
- **Tracked hours**, **Time by project** and **Utilization by team**.
- **Overwork signals**, **Manual time** and **Focus time**.
- **Needs attention** lists people with a lot of manual time.
- **Risk and security**, only with **View security events**: the **External devices connected**, **Suspicious commands** and **Suspicious activity patterns** cards, and the latest security events. Click a card to see the people behind it, highest first. **Suspicious commands** counts commands flagged as suspicious, whatever their review status (git remote changes aren't included). It matches the **Suspicious activity** report for the same period and team, except that the card also counts deactivated and former members. **Suspicious activity patterns** shows how much of the tracked time was artificial activity, such as a mouse jiggler: each minute the desktop app flagged as artificial input in the period, as a percentage of the tracked time, across all projects and without time off. Any typing resets the check, so the share is a minimum. Its list shows each person's percentage of their own tracked time. Without the permission, the section isn't shown.
- **Agent coverage**, in the same section, shows how many of your organization's computers running the desktop app reported in the selected period, as a percentage rounded down. It counts the computers of current members who match the **Role** filter. A computer that hasn't reported for more than 30 days before the period starts is treated as retired and no longer counted. Click the card to see the computers that didn't report, with the person, the computer name and when it was last seen. Until a desktop app has reported, the card shows **No devices registered yet**.

## Use reports

1. Click **Reports** in the sidebar.
2. Pick a period: **Yesterday**, **This week**, **Last week** (the default), **This month**, or a custom range of up to 45 days.
3. Narrow the data with **Team**, **Person** and **Project**.
4. Open a tab.

| Tab                     | What it tells you                                                                                                  |
| ----------------------- | ------------------------------------------------------------------------------------------------------------------ |
| **Overview**            | Tracked time, activity and manual time per person, with flags such as **Below expected** or **Low activity**.      |
| **Today**               | Who is working right now, and who is on a pause or off.                                                            |
| **Activity baseline**   | How each person's activity compares with their usual level.                                                        |
| **Apps & meetings**     | Time in meetings and the top unproductive apps and sites.                                                          |
| **Manual time**         | Time added by hand, with a log of every change and its reason.                                                     |
| **Paid time off**       | Who had paid time off in the period.                                                                               |
| **Estimates**           | Jira story-point estimates against tracked time.                                                                   |
| **Suspicious activity** | Events flagged by the desktop app, such as an external device being connected. Only with **View security events**. |

Manual time is only the time someone added by hand, and every report and dashboard shows the same figure. Shortening, moving or splitting tracked time does not make it manual time.

Most tabs have **Export CSV**. The file follows your filters. A large **Estimates** export is emailed to you instead of downloaded.

> [!TIP]
> Keep the filters narrow when you only need one team. The CSV matches what you see on screen.

## Review screencasts

1. Click **Screencasts** in the sidebar.
2. If you can see other people's screencasts, pick a person. Your own name is the default.
3. Choose **Day**, **Week** or **Month**, and step with the arrows.
4. Use **All** or **Low activity** to filter.
5. Click a thumbnail to open it. Use the arrows to move between captures.

Screenshots are only taken while a timer is running. Whether they are taken, blurred, or how often is set in [Organization settings](/docs/organization-settings).

## Delete a screencast

1. Open a screencast, or tick thumbnails in the grid.
2. Click **Delete**.
3. Click **Delete screencast** to confirm.

Deleting a screencast also removes that time from the person's total. Chronos shows the effect before you confirm. Click **Undo** in the message that appears right after to restore it.

> [!WARNING]
> **Undo** only works for a few seconds. After that, the deletion is final.

Owner and Workspace Admin can delete their own screencasts. For other roles, an admin must turn on **Members can delete their own screenshots**. Owner, Workspace Admin and Product Manager can also delete teammates' screencasts.
