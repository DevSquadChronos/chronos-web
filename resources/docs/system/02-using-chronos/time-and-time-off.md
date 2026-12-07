---
title: Time and time off
section: Using Chronos
order: 4
description: Review and fix a day of tracked time, edit a teammate's time, and request or approve time off.
---

## Review your day

**Edit time** is where you review a day and fix it. **Time off** is where you ask for days off.

1. Click **Edit time** in the sidebar.
2. Use the previous and next day buttons, or the date picker, to change the day.
3. Read the timeline at the top and the **Intervals** table below it.

Gaps between entries show as **Not working** rows. An entry still being tracked shows **Running**. Changed rows are marked as adjusted.

## Add time you forgot to track

1. On a **Not working** row, click the pencil button.
2. Set **Time started** and **Time ended**.
3. Pick a **Project** and a **Task**. To make a new task just for this entry, type a name and choose **Create one-off task**.
4. Fill in the **Reason**.
5. Click **Add interval**.

## Change or remove an entry

1. To change it, click the pencil button on the row, edit the times, project, task or reason, then click **Save changes**.
2. To remove it, click the remove button, enter a reason and click **Remove entry**.

The rules:

- An entry must end after it starts and can't be in the future.
- An entry must stay inside one day. To cover midnight, use two entries.
- If new time overlaps existing time, Chronos asks **Overwrite existing time?**. Overwriting can't be undone.
- A **Running** entry can't be changed.
- Time off entries are locked.

> [!NOTE]
> Time you add here counts as manual time in reports, not tracked time.

> [!TIP]
> Keyboard shortcuts: **↑ ↓** move between entries, **E** edits, **Enter** saves and **Esc** cancels.

## Set your time zone

Days are cut at midnight in your time zone. Chronos uses your browser's time zone until you pick one. To change it, use the time zone selector on the **Edit time** page. It applies to your whole account.

## Edit a teammate's time

1. On **Edit time**, open the **Member** selector.
2. Pick a person.
3. Review and edit their day the same way as your own.

You see:

- **Owner**: everyone.
- **Workspace Admin**\*: everyone except the Owner.
- **Product Manager**\*: people who share a project with you, only on those projects.

\* Default role names. Each organization can rename its roles. See [Members and roles](/docs/members-and-roles).

You can only review a deactivated member's time, not change it.

## Request time off

1. Click **Time off** in the sidebar.
2. Click the first day, then the last day. Click a single day to pick just that day.
3. For one day, choose **Full day** or **Part of day**.
4. Click **Request time off**.

Approvers are notified. Some limits apply:

- Up to 31 days per request.
- No days in the past, and none more than a year ahead.
- Weekends and other non-working days are skipped.
- A day that already has a request or time off can't be requested again.
- If your organization sets a yearly allowance, you can only request time off you still have. See [Check your time off balance](#check-your-time-off-balance).

### Check your time off balance

When an Owner or Workspace Admin\* sets a **Yearly time-off allowance (hours)** in [Organization settings](/docs/organization-settings), the **Request time off** card shows **Available this year**. It is worked out like this:

> available = yearly allowance − approved hours − pending hours

For example, with 160h allowed, 32h approved and 24h waiting for approval, you have 104h available. Requesting 29–31 Dec (24h) leaves 80h.

- Pending and approved requests use your balance. A request that is declined or cancelled gives its hours back.
- Each day counts against the year it falls in, and the balance starts again on 1 January.
- Weekends and other non-working days use no hours.
- Without an allowance there is no limit and no balance is shown.

If the days you pick need more hours than you have, the button reads **Not enough time off** and can't be clicked. A message tells you what to do:

- **You have 6h available and this asks for 16h. Pick fewer days, or switch to Part of day.** Choose fewer days, or ask for part of a single day.
- **You've used all your time off for 2026. It resets on 1 Jan.** Nothing is left this year. You can still request days in the next year.

With **Part of day**, the hours you ask for can't be more than your available balance.

### Follow or cancel a request

**My requests** shows each request as **Pending approval**, **Approved** or **Declined**. To withdraw a pending request, click **Cancel**, then **Cancel request**. You can't cancel a request that has been decided.

## Approve a time off request

Owner, Workspace Admin\* and Product Manager\* can approve requests.

1. Open **Time off**, then the **Approvals** tab.
2. Find the request under **Pending**.
3. Click **Approve**, or click **Decline** and confirm with **Decline request**.

**Upcoming time off** shows who on the team is away soon. You can't decide on your own requests. A declined request can still be approved later, unless the person has since used those hours: if their balance no longer covers it, Chronos refuses with a message saying how many hours they have left.

Owners and Workspace Admins\* can turn time off requests on or off in [Organization settings](/docs/organization-settings). When they are off, **Time off** is hidden for everyone.

\* Default role names. Each organization can rename its roles. See [Members and roles](/docs/members-and-roles).
