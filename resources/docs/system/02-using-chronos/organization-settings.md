---
title: Organization settings
section: Using Chronos
order: 6
description: Rename the organization, set security and monitoring rules, set work hours and targets, create alerts and delete the organization.
---

## Who can do what

Open **Settings** in the sidebar. Which tabs you see depends on your role.

| Tab or page                           | Who                      |
| ------------------------------------- | ------------------------ |
| **General** and **Monitoring**        | Owner, Workspace Admin\* |
| **Work hours** and **Danger zone**    | Owner                    |
| **Target hours** and **Integrations** | Everyone                 |

\* Default role names. Each organization can rename its roles. See [Members and roles](/docs/members-and-roles).

## Rename the organization

1. Open **Settings**, then **General**.
2. Change the **Name** and click **Save**.

## Require two-factor authentication

1. On **General**, find the **Security** card.
2. Switch on **Require two-factor authentication** and click **Save**.

People without it are asked to set it up the next time they sign in. The desktop app is the same: signing in shows a page asking them to set up two-factor first. This applies to their desktop sign-in for all of their organizations, not only this one. A desktop app that is already signed in keeps working until its session expires, which can take up to 30 days, or until the member signs in again. Turning it off later doesn't remove it from accounts that already use it.

## Allow time off requests

On **General**, use the **Time off** card to switch **Allow members to request paid time off**, then click **Save**. See [Time and time off](/docs/time-and-time-off).

## Set a yearly time off allowance

The allowance is how many hours of paid time off each member can take per calendar year. It is the same number for everyone in the organization.

1. On **General**, find the **Time off** card.
2. Enter the hours in **Yearly time-off allowance (hours)**, for example `160`.
3. Click **Save**.

Members then see how many hours they have left on the **Time off** page, and can't request more than that. The balance starts again on 1 January. Leave the field empty to remove the limit. Changing the number applies to everyone straight away and doesn't change requests that were already made. See [Time and time off](/docs/time-and-time-off#check-your-time-off-balance).

## Choose what the desktop app records

Monitoring controls what the desktop app captures. Members can't change it for themselves.

1. Open **Settings**, then **Monitoring**.
2. Change the settings below.
3. Click **Save**.

| Setting                                      | What it does                                            |
| -------------------------------------------- | ------------------------------------------------------- |
| **Screenshot capture**                       | Takes screenshots while a timer is running.             |
| **Blur screenshots**                         | Blurs them to protect sensitive content.                |
| **Screenshot interval**                      | How often: every 5, 10 or 15 minutes.                   |
| **Idle reminder after**                      | Reminds people after 3, 5, 10 or 15 idle minutes.       |
| **USB device monitoring**                    | Records when external storage is connected or removed.  |
| **Git remote monitoring**                    | Records when a Git remote is added, changed or removed. |
| **Members can delete their own screenshots** | Lets people remove screenshots of their own activity.   |

### Different rules for a role or a person

1. Open **Monitoring by role** or **Monitoring by person**.
2. Click **Customize** next to the role or person.
3. For each setting, pick a value or keep **Inherit from organization**.
4. Click **Save**.

A person's own rules win over their role's rules, and a role's rules win over the organization's. The last setting in the table is organization-wide only.

> [!WARNING]
> **Clear overrides** can't be undone. It sends every setting back to the organization's value.

## Set expected work hours

Only the Owner can do this. Expected hours are used for utilization on the Company dashboard and as each person's target in the weekly team summary email.

1. Open **Settings**, then **Work hours**.
2. Set the **Workspace default (hours a week)** and click **Save**.
3. To give someone different hours, change the number next to their name and click **Save**. Click **Use default** to undo it.

## Set your target hours

Your target is a personal goal, not a rule for everyone. The weekly team summary email uses expected work hours instead.

1. Open **Settings**, then **Target hours**.
2. Under **Default target**, pick your **Hours per workday**. It saves right away, and you can undo it for a few seconds.
3. To set a different goal for one month, click **Add month**, pick the **Month**, choose **Set target as** and click **Save target**.

## Set up alerts

Alerts remind people about their own tracking with a message you write. They arrive as desktop app notifications, so people who aren't running the desktop app don't get them.

| Type                | When it fires                                              |
| ------------------- | ---------------------------------------------------------- |
| **Hours on a task** | Every time someone adds a set number of hours to one task. |
| **Task estimate**   | When tracked time reaches a share of the task's estimate.  |
| **Idle time**       | When idle time passes a share of the time tracked today.   |

1. Click **Alerts** in the sidebar, then **New alert**.
2. Enter an **Alert name** and pick a **Type**.
3. Set the options under **Trigger**.
4. Under **Applies to**, choose the projects and people.
5. Write the **Message**. Use **Insert** to add details such as the task name or hours.
6. Under **Notify**, tick who should be told: **The person tracking**, **Project manager** or **Admins**.
7. Click **Create alert**.

To change an alert, open the menu on its row and choose **Edit**, **Pause**, **Duplicate** or **Delete**. A paused alert sends nothing until you resume it.

## Connect your tools

Jira, Time Doctor, Google Calendar and API keys are on the **Integrations** tab. See [Integrations and API key](/docs/integrations).

## Delete the organization

1. Open **Settings**, then **Danger zone**.
2. Click **Delete organization**.
3. Type the organization name and click **Delete organization**.

> [!WARNING]
> This is permanent. Members, projects, tasks, tracked time and screenshots are all removed.
