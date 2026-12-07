---
title: Install, update and remove
section: Desktop App
order: 1
description: What you need, how to install Chronos on a Mac, how to update it and how to remove it.
---

## What you need

- A Mac. Chronos works on Apple Silicon and Intel Macs.
- A Chronos account in your organization. If you don't have one, ask an owner or admin to invite you.
- An internet connection and a web browser. You sign in through your browser.

## Get the app

Ask your Chronos administrator for the download link.

## Install the app

1. Double-click the downloaded `.dmg` file.
2. Drag **Chronos** into the **Applications** folder.
3. Eject the disk image.
4. Open **Chronos** from **Applications**.

If you received a `.zip` file instead, unzip it and move **Chronos** into **Applications**.

> [!WARNING]
> Always run Chronos from **Applications**. Don't open it from the disk image or the Downloads folder.

## Open it the first time

macOS may block Chronos the first time you open it.

1. Try to open **Chronos**. When macOS blocks it, close the message.
2. Open **System Settings > Privacy & Security**.
3. Scroll to **Security** and choose **Open Anyway** next to Chronos.
4. Confirm. Enter your Mac password if asked.

Next, [allow the macOS permissions](/docs/desktop-permissions) and [sign in](/docs/desktop-sign-in).

## Update the app

Chronos looks for a new version shortly after it opens, and again every hour. When it finds one, it downloads it in the background and sends you a notification. Nothing is installed until you choose to.

1. When you see **Update ready**, open the profile menu in the sidebar (press `p`) and choose **Settings**.
2. Under **Updates**, click **Restart to update**.
3. If a timer is running, Chronos asks **Pause tracking and update?**. Confirm to pause the timer and continue, or click **Cancel** to change nothing.
4. Chronos closes, installs the new version and opens again. You stay signed in, and your timer stays paused.

To look for an update yourself, open **Settings** and click **Check for updates** under **Updates**. **About** shows the version you have now.

If the background download fails, **Updates** offers **Download & install** instead. Chronos also falls back to this when it can't replace itself, for example when it runs from a folder you can't write to. In that case it keeps the current version and opens the download page in your browser. Install the new version by hand:

1. Stop your timer and wait a moment so your time is sent.
2. Quit Chronos: choose **Quit Chronos** from the menu bar icon, or press `⌘ Q`.
3. Install the new version as described above. When macOS asks, choose **Replace**.
4. Open Chronos. You stay signed in.

macOS may ask you to allow the app again and to grant [Screen Recording](/docs/desktop-permissions#allow-screen-recording) again.

> [!NOTE]
> If **Check for updates** says "Could not reach the update server", check your internet connection and try again.

## Remove the app

1. [Sign out](/docs/desktop-sign-in#sign-out). This makes sure your tracked time is sent first.
2. Quit Chronos.
3. Move **Chronos** from **Applications** to the Trash.
4. Open **System Settings > Privacy & Security** and remove Chronos from any list where it appears.
