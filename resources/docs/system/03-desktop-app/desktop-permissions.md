---
title: Allow macOS permissions
section: Desktop App
order: 2
description: Why Chronos asks for macOS permissions and how to turn each one on.
---

macOS asks you to approve some things before Chronos can do them. You manage all of them in **System Settings > Privacy & Security**.

| Permission                               | Needed to track time? | Why Chronos asks                                                            |
| ---------------------------------------- | --------------------- | --------------------------------------------------------------------------- |
| Screen Recording                         | Yes                   | To take screenshots and to recognize which meeting app you are in.          |
| Documents, Desktop and Downloads folders | No                    | To notice changes to Git projects, unless your organization turns that off. |
| Removable volumes                        | No                    | To list file names on USB drives, unless your organization turns that off.  |
| Notifications                            | No                    | To show idle reminders and timebox alerts.                                  |

Which checks run is decided by your organization. See [What the app records](/docs/desktop-monitoring).

## Allow Screen Recording

Without this permission you can't start a timer. Chronos shows **Screen recording permission required**.

1. In the message, choose **Open System Settings**. You can also open **System Settings > Privacy & Security > Screen Recording**.
2. Turn on **Chronos**.
3. If macOS asks you to quit and reopen Chronos, do it.

The message closes by itself once the permission is on.

> [!TIP]
> After an update, if tracking is still blocked, remove Chronos from the Screen Recording list and add it again.

## Allow folder access

This is optional. It only matters if your organization monitors Git remote changes.

1. When macOS asks to let Chronos access **Documents**, **Desktop** or **Downloads**, choose **Allow**.
2. To change it later, open **System Settings > Privacy & Security > Files & Folders** and turn on those folders for **Chronos**.

If you say no, the Timer shows **Some folders aren't monitored**. Time tracking keeps working.

## Allow removable volumes

This is optional. It only matters if your organization monitors USB drives.

1. When macOS asks to let Chronos access removable volumes, choose **Allow**.
2. To change it later, open **System Settings > Privacy & Security > Files & Folders** and turn on removable volumes for **Chronos**.

If you say no, time tracking keeps working.

## Allow notifications

1. Open **System Settings > Notifications**.
2. Choose **Chronos** and turn on **Allow Notifications**.
