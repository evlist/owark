<!--
SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
SPDX-License-Identifier: GPL-3.0-or-later
-->

# Slices

A slice is documented here before it is coded.

| Slice | Content | Depends on | State |
|---|---|---|---|
| [001](001-capture-command.md) | `capture` command: our own image, from a URL to `page.html`, `meta.json` and, if asked, `page.png` | none | coded, tests pass and tried on a server |
| [002](002-refusals.md) | Respect of refusals | 001 | coded, tests pass; not tried on a server |
| [003](003-service-socket.md) | Service on a Unix socket | 001, 002 | coded, tried on a server |
| [004](004-deployment.md) | Isolated deployment | 003 | public part coded; nothing applied |
| 005 | Conversion of the old archives by an external script that calls the service | 001, 004 | planned |
| [006](006-service-tcp.md) | The same service over TCP | 003 | later, if needed |
| [007](007-chromium-updates.md) | The container updates its Chromium | 003 | coded, tried on a server; no real update there yet |
| [008](008-wordpress-links.md) | The WordPress plugin collects the links; settings | 003 | coded, tried on a throwaway WordPress |
| [009](009-wordpress-copies.md) | Captures, storage and display of the copies | 008, 004 | coded, tried on a throwaway WordPress |
| [010](010-wordpress-administration.md) | One copy for each article; a page to follow the collection | 009 | coded, tried on a throwaway WordPress |
| [011](011-display.md) | How the readers see the links and their copies | 010, 022, 024 | coded, tried on a server |
| [012](012-broken-links.md) | Broken links found while copying | 009, 014 | coded, tests pass and tried on a server |
| [013](013-cookie-banners-and-purge.md) | Cookie banners refused; captures erased | 003, 010 | coded, tried on a throwaway WordPress |
| [014](014-checking-the-archives.md) | Checking the archives: a sortable table, filters, grouped capture | 010, 013 | coded, tried on a throwaway WordPress |
| [015](015-managing-the-links.md) | Judging the copies, managing the links | 011, 014, 022, 029 | link checker part coded, tests pass; not tried on a server |
| [016](016-the-queue.md) | The queue: what comes next, do first, remove | 009, 014 | coded, tried on a throwaway WordPress |
| [017](017-thumbnails.md) | A thumbnail of each captured page | 003, 014 | coded, tried on a throwaway WordPress |
| [018](018-capture-failures.md) | Pages which failed to be captured | 003 | coded, tests pass and tried on a server |
| [019](019-pdf-documents.md) | PDF documents kept as they are | 002, 003, 009 | coded, tests pass and tried on a server |
| [020](020-consent-screens-and-endless-pages.md) | Consent screens of Google and YouTube, pages which never finish | 013, 018 | coded, tests pass and tried on a server |
| [021](021-waiting-with-a-ticket.md) | Several sites on one service: waiting with a ticket | 003, 009 | coded, tests pass and tried on a server |
| [022](022-checking-the-links.md) | Checking the links, in PHP; the two robots | 008, 012, 016 | coded, tried on a server |
| [023](023-links-leading-elsewhere.md) | Links which now lead elsewhere | 022 | proposed |
| [024](024-mending-broken-links.md) | Mending the broken links | 022 (our copy: 011) | coded, tried on a server |
| [025](025-one-menu.md) | One menu for all the pages | 010, 016 | coded, tried on a server |
| [026](026-reports.md) | The reports of the readers | 011 | written, not coded |
| [027](027-old-copies.md) | Taking in the copies of the 2011 plugin | 001, 009, 011, 017 | proposed |
| [028](028-web-archive.md) | The copies of the Web Archive | 011, 022, 024 (judging a copy: 015) | written, not coded |
| [029](029-doubtful-certificates.md) | Pages whose certificate cannot be verified | 003, 009, 010, 011 | coded, tried on a server |

**Decided** (2026-12-28): the conversion comes after the isolated deployment, so that it runs in a secured environment. It does not complicate the container: it is an external script that uses the same mechanisms as the WordPress plugin will.

**Decided** (2026-12-29): the service accepts both a Unix socket and TCP, in separate slices: the socket first, TCP later if needed.
