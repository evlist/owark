<!--
SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
SPDX-License-Identifier: GPL-3.0-or-later
-->

# Slice 009: the plugin captures, stores and shows the copies

State: **coded on 2026-12-29**; tried on a throwaway WordPress with the real service, not on a site of Eric's. Depends on: 008, 004.

## Capturing

- What is captured is a link for an article ([slice 010](010-wordpress-administration.md)). A scheduled task, every minute, asks the service for one capture at a time, **compressed**, and goes on for five minutes (**decided**: PHP only waits, the work is in the container). Never two runs at once; a lock silent for fifteen minutes is taken over. Erasing the captures also drops the one being made. Off until the setting "capture the pages" is checked (*proposed*).
- A frozen, busy or absent service: nothing is recorded, the next run tries again.
- An attempt is **counted before it is made**: an address which exhausts the memory of PHP or of the service does not stay first, and is given up after 5.
- A refusal is final, unless the site says when to come back (429, `robots.txt` out of order). A failure is tried again, later each time, 5 times in all.
- `wp owark capture run [--limit=N] [--dry-run]` does the same by hand.

## Storing

**Decided** (2026-12-29): the pages are public, so the names need not be secret; a copy must only never be served as HTML without our headers. Hence compressed files with an extension no server knows, in a readable hierarchy, and **every copy of a link is kept**:

```
uploads/owark/com.example.www/blog-my-article-3f9a1c2e/
    20261229T183000Z.owark        the page, gzip
    20261229T183000Z.meta.owark   meta.json, gzip
```

The reversed host, the path cleaned and shortened, 8 characters of the hash of the whole address, the date and time (UTC). The address is the one asked; where it led is in the metadata. Direct access is also refused by `.htaccess` (**decided** with the deployment).

A table `owark_captures` has one row for each attempt: link, date, outcome, HTTP status, final address, title, file, sizes, hashes, refusal code, date to retry, and the whole `meta.json`.

## Showing

- `?owark_copy=<id>` serves a copy with `Content-Security-Policy: sandbox`, not to be indexed, with a line telling where it comes from and its date.
- To an administrator only, until [slice 011](011-display.md) gives the rules.

## Uninstalling

*Proposed:* the tables go, **the files stay**: they are archives, and their metadata is beside them.

## Tried (development session, 2026-12-29)

`sh wordpress/tests/real-wordpress/run.sh`: copies, refusals, a failure, a second copy of a link, who may see one, and the scheduled task run by Apache on a page of 8 MB. A copy shown in a browser asked nothing outside and ran no script; the file itself answered 403. *Not tried:* pages of the web, very large pages, a frozen service, multisite, a server which is not Apache.
