<!--
SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
SPDX-License-Identifier: GPL-3.0-or-later
-->

# Design

State of 2026-12-28. Each point is marked **decided** (by Eric), **proposed** or **open**.

- [`capture.md`](capture.md): how a page is captured, and what was tried.
- [`isolation.md`](isolation.md): isolating the capture, and showing a copy safely.
- [`refusal.md`](refusal.md): respecting a site that forbids archiving.
- [`old-archives.md`](old-archives.md): the copies made by the 2011 plugin.

## The 2011 plugin

It took the links from Broken Link Checker, archived them with `wget` in an hourly cron and replaced the broken links with `/owark/<id>`. It is no longer used. It is rewritten rather than fixed: the URL went unescaped into a shell command, third-party files were saved under their own names inside WordPress, copies were shown with their scripts on the site's origin, and nothing stopped requests to internal addresses.

## Open

- Which links are archived first, and how the list is extracted.
- Which difficult pages serve as the first test.
- Does the WordPress side stay a plugin of its own or become a module of `wp-otherguise`?
- Where the copies are stored and backed up.
