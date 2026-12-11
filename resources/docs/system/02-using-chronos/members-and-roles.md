---
title: Members and roles
section: Using Chronos
order: 2
description: Invite teammates, let a company domain join, change roles, deactivate members and manage what each role can do.
---

## Who can do what

Use **Members** to manage the people in your organization and **Roles** to decide what each role can do.

- **Members** (invite, deactivate, reactivate): Owner, Workspace Admin\* and Product Manager\*.
- **Roles** (change a member's role, create or edit roles): Owner and Workspace Admin\*.

These are the default roles. Your organization can change what each role can do. If a page is missing from your sidebar, ask an admin.

- **Owner**: everything, including the Company, Team and User dashboards for the whole organization and the security events. The Owner always has every permission, including ones Chronos adds later. The Owner role can't be changed.
- **Workspace Admin**\*: manages settings, members, roles, projects and alerts. Reviews team time, approves time off and reviews security events. Opens the Company, Team and User dashboards for the whole organization.
- **Product Manager**\*: manages members, reviews team time, approves time off and views team screencasts. Opens the Company, Team and User dashboards for their projects and the people they manage.
- **Developer**\*: tracks their own time and sees their own dashboard.

\* Default role names. Each organization can rename its roles, so the names in your organization may differ. The same applies to every page in this guide that mentions a role.

## Invite a teammate

1. Click **Members** in the sidebar, then **Invite Members**.
2. Type one or more email addresses under **Email addresses**.
3. Choose a **Role**.
4. Click **Send invitation**.

The invitation shows under the **Pending** tab. It expires after 7 days.

> [!NOTE]
> You can't invite someone as Owner. Chronos also refuses an address that is already a member or already has a pending invitation.

### Resend or cancel an invitation

1. Open the **Pending** tab.
2. Open the menu on the row.
3. Choose **Resend invitation** or **Cancel invitation**.

Wait a moment between resends. A cancelled link stops working.

## Let your company domain join

1. Open **Members**, then the **Self-join** tab.
2. Enter your **Google Workspace domain**, for example `acme.com`.
3. Choose the **Default role**.
4. Click **Approve domain**.

From now on, anyone who signs in with Google using that domain can join without an invitation. To stop this, remove the domain from the list. People who already joined keep their access.

> [!WARNING]
> If you enter a public email domain, Chronos asks you to confirm, because anyone with such an address could join.

## Change a member's role

1. Open **Members** and click the person's name.
2. Open **Assign role** and pick a role.

The change applies at once. You can't change an Owner's role or your own.

## Deactivate or reactivate a member

1. Open **Members** and open the menu on the person's row.
2. Choose **Deactivate**, then **Deactivate member**.

To bring them back, open the **Deactivated** tab and choose **Reactivate**.

> [!WARNING]
> A deactivated person loses access immediately. Their tracked time and screencasts are kept. You can't deactivate yourself or an Owner.

## Change what a role can do

1. Open **Roles**. You see one row per action and one column per role.
2. Flip a switch. It saves immediately.

> [!NOTE]
> Owner permissions are fixed. Everyone can always open their own User dashboard. A role you create with **View team dashboard** opens the Company and Team dashboards and Reports like a Product Manager\*, for the projects its members are part of.

Turning off **View team dashboard** for a role takes away the Company and Team dashboards and Reports from it. Turning off **View security events** hides the security data on the Company dashboard, the **Suspicious activity** report tab and the **Security** page.

### Create a role

1. Open **Roles** and click **Create Role**.
2. Enter a name and choose what the role can do.
3. Click **Create role**.

### Rename or delete a role

- To rename, click the role's name at the top of its column.
- To delete, click the trash icon next to a custom role, then **Delete role**.

People with a deleted role move to Developer. Invitations not yet accepted and allowed domains that used the role also move to Developer. The four default roles can't be deleted.
