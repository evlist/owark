<!--
SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
SPDX-License-Identifier: GPL-3.0-or-later
-->

# Slice 010: one copy for each article, and a page to follow the collection

State: **coded on 2026-12-29**, tried on a throwaway WordPress with the real service, not on a site of Eric's. Depends on: 009.

## One copy for each article

**Decided:**

- A link collected when an article is published or changed is copied **if and only if it has not already been copied for that article**. The same link in several articles is copied once for each: the copy shown for an article is then close to its date.
- The articles a copy was made for are recorded.
- For links collected afterwards, freshness is not promised.

So what waits for a capture is a **link and an article** (table `owark_targets`), not a link. The links of a comment belong to its article. A copy stays when the link or the article goes.

*Proposed:* for links collected afterwards, **one copy serves all the articles** citing the link (capturing the same page several times in a row would gain nothing). The captures of what is published now come first.

## The page, under Tools

**Decided:** the links collected and the result of each capture; a button collecting the links of the existing contents.

*Proposed:* the collection goes on in the background (WP-Cron) on a large site. Until the rules of display exist ([slice 011](011-display.md)), only an administrator sees a copy.

## Left for later

The state of the service and the button asking it for a new check; trying a link again or excluding it.

## Tried (development session, 2026-12-29)

`sh wordpress/tests/real-wordpress/run.sh`, and the page used in a browser: button, list, details of a refusal, copy. *Not tried:* a site with many contents (the collection going on by WP-Cron), comments of several articles at once.
