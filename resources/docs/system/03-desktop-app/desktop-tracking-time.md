---
title: Track time
section: Desktop App
order: 4
description: Start, pause, switch and stop a timer, use the menu bar, and read your totals and today's timeline.
---

Only one timer runs at a time. Starting a task stops the one that is running.

## Start a timer

1. Make sure [Screen Recording](/docs/desktop-permissions#allow-screen-recording) is allowed.
2. Pick a task in the sidebar. You can press `/` to search, `↑` and `↓` to move, and `Enter` to start.
3. The Timer shows the task and the running time.

## Start from a Jira link

If your organization set up the **Start Chronos timer** link in Jira (see [Integrations](/docs/integrations#start-the-timer-from-a-jira-work-item)), click it on a work item. Your browser opens Chronos, then the desktop app:

- If the app is closed, it opens and starts the timer.
- If another task is running, Chronos switches to the work item's task.
- If that task is paused, the timer resumes.

The browser may ask whether to open Chronos. Allow it. As with any timer, Screen Recording must be allowed. If the timer can't start, Chronos shows a message with the reason.

## Pause, switch and stop

- **Pause or resume:** use the timer button, or press `Space`.
- **Switch task:** start another task. The first one is stopped and saved.
- **Stop:** choose **Stop timer** from the menu bar icon.

## When a project is archived

An admin can archive a project while you track time on it. Your timer keeps running, and all of that time is saved. Once you pause or stop it, you can't resume it or start a new timer on the project: the timer stays stopped, the time you tracked before the archive is kept, and the project and its tasks leave your list. Ask an admin to restore the project if you still need it.

## Use the menu bar

Chronos adds an icon to the macOS menu bar with the running time next to it. Click it to:

- see the current task and the time worked today,
- pause, resume or stop the timer,
- start a task from **Today** or **Recently timed**, or search for one,
- choose **Open Chronos**, **Sign out** or **Quit Chronos**.

## Answer the idle question

If you don't use the keyboard or mouse for a while, Chronos asks **Are you still working?** Your organization sets how long that takes. The default is 5 minutes.

- **Working:** the timer keeps running.
- **Not working:** the timer pauses from the moment you went idle.

Chronos doesn't ask while you are on a call in Zoom, Microsoft Teams, Google Meet, Slack or Discord.

## Read your totals

The Timer page shows three cards:

| Card               | Shows                                                         |
| ------------------ | ------------------------------------------------------------- |
| Worked today       | Time tracked today, and how close you are to your daily goal. |
| Tracked this week  | This week compared with last week.                            |
| Tracked this month | This month compared with last month.                          |

Your daily goal comes from the target hours your organization set for you. If none applies, the card shows only the time worked. Days follow your Mac's time zone.

## Read today's timeline

Below the cards, a table lists today's entries with **Project**, **Task**, **Started**, **Ended** and **Total**. The running entry counts up live. Before you track anything it says **No time tracked today**.

Time you just tracked shows at once, even if you are offline.

If the list can't refresh, you see **Not up to date**. Choose **Try again**.

Totals on the web can take a moment to catch up after you stop or switch.

## Fix a time entry

Chronos can't edit entries. Press `e` to open the web app and correct the entry there.

## Keyboard shortcuts

Press `?` in the app to see them.

| Keys    | Action                            |
| ------- | --------------------------------- |
| `/`     | Search                            |
| `↑` `↓` | Move between tasks                |
| `Enter` | Start the selected task           |
| `Space` | Pause or resume                   |
| `e`     | Edit time (opens the web app)     |
| `c`     | Create a task (opens the web app) |
| `⌘ K`   | Open the command palette          |
| `⌘ [`   | Collapse or expand the sidebar    |
| `p`     | Open the profile menu             |
| `?`     | Show the shortcuts                |
