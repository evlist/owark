<!--
SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
SPDX-License-Identifier: GPL-3.0-or-later
-->

# Slice 014: checking the archives collected

State: **asked for (2026-12-29); being coded.** Depends on: 010, 013.

The page under Tools becomes the table of WordPress, to check the copies and manage the links.

## One line for each copy

**Decided.** A line is a copy (or the capture waited for), with all the articles sharing it. A link has several lines when articles have their own copies. Its other copies are linked from the line.

## Sorting, searching, filtering

- Sortable: link, **site** (the host without `www.`, so that the pages of a site stay together), article date, state, capture date, HTTP status, size.
- Search in the addresses, the titles of the pages and of the articles.
- Filters: state, site, and what to check: **redirected** (more than `http`/`https`, `www.` or a final `/`), a cookie banner seen and not refused, the reason of a refusal. A banner nobody recognised cannot be found this way.
- Lines on a page as chosen in the screen options, 200 at most.

## Grouped actions

"Capture again" on the lines checked. Judging copies, erasing them and excluding links come next ([slice 015](015-managing-the-links.md)).

## Data

`site` on the links, `redirected` and `banner` on the captures, deduced from what is stored. Filled when the plugin is updated, and by `wp owark links reindex [--dry-run]`, which can be run again.
