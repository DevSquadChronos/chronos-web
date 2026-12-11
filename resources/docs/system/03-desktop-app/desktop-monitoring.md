---
title: What the app records
section: Desktop App
order: 6
description: What Chronos records while you work, and how your organization controls it.
---

Your organization's admin decides what Chronos records. You can't change it in the app.

| What                | When                       | Can your admin turn it off? |
| ------------------- | -------------------------- | --------------------------- |
| Screenshots         | While a timer runs         | Yes                         |
| Activity counts     | While a timer runs         | No                          |
| Apps and websites   | While a timer runs         | No                          |
| Meeting app         | While a timer runs         | No                          |
| Idle reminder       | While a timer runs         | Yes, it sets the time       |
| Suspicious activity | While a timer runs         | No                          |
| USB drives          | Whenever you are signed in | Yes                         |
| Git remote changes  | Whenever you are signed in | Yes                         |

## Screenshots

At regular intervals, Chronos takes a picture of each screen connected to your Mac. Your admin chooses the interval and whether pictures are blurred. They appear under **Screencasts** in the web app.

## Activity counts

Chronos counts keystrokes and mouse movements. It never records which keys you press or what you type.

## Meeting app

When you are on a call, Chronos records which app you use: Zoom, Microsoft Teams, Google Meet, Slack, Discord or another app. It doesn't record window titles.

## Idle reminder

After a period without activity, Chronos asks if you are still working. See [Track time](/docs/desktop-tracking-time#answer-the-idle-question).

## Suspicious activity

While a timer runs, Chronos looks for two things:

- Commands you run in Terminal that match a list of risky commands. Secrets in them are hidden.
- Keyboard or mouse input that looks automated.

## USB drives

This is on unless your admin turns it off. Chronos records when a USB drive is connected, with the drive's vendor, model, vendor and product IDs, volume name, UUID, capacity and file system. It also records the name, folder path and size of each file on it. It never reads what is inside the files. This happens even when no timer is running.

## Git remote changes

This is on unless your admin turns it off. Chronos reports when a Git project on your Mac changes where it sends code. It records the folder of the project and the old and new remote addresses. This happens even when no timer is running.

> [!NOTE]
> Everything above is sent to your organization's Chronos. People with the right access can see it in the web app. If you have questions about what is turned on, ask your Chronos administrator.
