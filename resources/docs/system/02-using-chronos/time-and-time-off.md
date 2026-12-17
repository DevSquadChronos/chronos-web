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
- Changing only the project, task or reason keeps any time removed by deleting screencasts. Changing the times recounts the entry, still without the deleted screencasts inside the new times.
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

1. Click **Time off** in the sidebar. If you can approve time off, make sure **My requests** is selected at the top right.
2. Choose **Full day** or **Part of day**.
3. With **Full day**, click the first day, then the last day. With **Part of day**, click one day and set the hours with **−** and **+**, from 1h up to 8h, one hour at a time.
4. Click the button, which reads what you are asking for, for example **Request 3 days · 24h** or **Request 4h on Tue, Dec 29**.

A full day counts as 8h for everyone, whatever your weekly hours, as the page subtitle says. Days you already requested show a dot on the calendar: amber while pending, teal once approved.

Approvers are notified. Some limits apply:

- Up to 31 days per request.
- No days in the past, and none more than a year ahead.
- Weekends are skipped.
- A day that already has a request or time off can't be requested again.
- If your organization sets a yearly allowance, you can only request time off you still have. See [Check your time off balance](#check-your-time-off-balance).

### Check your time off balance

When an Owner or Workspace Admin\* sets a **Yearly time-off allowance (hours)** in [Organization settings](/docs/organization-settings), the **My requests** card shows how many hours you have available this year. It is worked out like this:

> available = yearly allowance − approved hours − pending hours

For example, with 160h allowed, 32h approved and 24h waiting for approval, you have 104h available. Requesting 29–31 Dec (24h) leaves 80h.

- Pending and approved requests use your balance. A request that is rejected or withdrawn gives its hours back.
- Each day counts against the year it falls in, and the balance starts again on 1 January.
- Weekends use no hours.
- Without an allowance there is no limit and no balance is shown.

If the days you pick need more hours than you have, the button reads **Not enough time off** and can't be clicked. A message tells you what to do:

- **You have 6h available and this asks for 16h. Pick fewer days, or switch to Part of day.** Choose fewer days, or ask for part of a single day.
- **You've used all your time off for 2026. It resets on 1 Jan.** Nothing is left this year. You can still request days in the next year.

With **Part of day**, the hours you ask for can't be more than your available balance.

### Follow or withdraw a request

**My requests** shows each request as **Pending**, **Approved** or **Rejected**. When an approver gives a reason for rejecting it, the reason shows under the request, and only you see it.

To withdraw a pending request, point at it, click the withdraw icon, then **Withdraw request**. You can't withdraw a request that has been decided.

## Approve a time off request

Owner, Workspace Admin\* and Product Manager\* can approve requests.

1. Open **Time off**, then click **Requests** at the top right. The number next to it is how many requests are waiting for you.
2. Find the request in **To approve**.
3. Click **Approve** and confirm with **Approve request**, or click **Reject**, optionally type a reason, and confirm with **Reject request**. The person is notified, and sees your reason if you gave one.

**Approved** lists the latest 50 approved requests, latest days first, with the date each one was approved and who approved it. You can't decide on your own requests, so they don't appear in **To approve**.

Owners and Workspace Admins\* can turn time off requests on or off in [Organization settings](/docs/organization-settings). When they are off, **Time off** is hidden for everyone.

\* Default role names. Each organization can rename its roles. See [Members and roles](/docs/members-and-roles).
