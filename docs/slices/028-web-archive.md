<!--
SPDX-FileCopyrightText: 2027 Eric van der Vlist <vdv@dyomedea.com>
SPDX-License-Identifier: GPL-3.0-or-later
-->

# Slice 028: the copies of the Web Archive

State: written on 2027-01-01, not coded.

Depends on: 011 (the menu of a link), 022 (broken links), 024 (mending).
Judging a copy not faithful depends on 015.

When our copy is missing or falls short, the Wayback Machine of the Internet
Archive may have a better one. We link to it; we do not take it in.

## When it is offered

**Decided**, a link of an article is offered a copy of the Web Archive when:

1. it is broken and there is no usable copy of ours; or
2. our copy was made far from the publication of the article; or
3. our copy is not faithful.

**Proposed:**

- "Far": more than a year, a setting.
- "Not faithful": an administrator says so of one copy (slice 015), which is not
  the same as declaring it unusable (slice 011): it stays offered, beside the
  other. Nothing judges it by itself. Hints, to help find those to judge: a
  capture with an error, an old copy whose page was guessed or whose wget status
  was not 0 (slice 027).
- A copy of the Web Archive is offered only if it is closer to the article than
  ours, in case 2.

**Decided:** cases 2 and 3 hold for the links which are OK too. The blog is
public: telling the Internet Archive the links it holds is no concern.

## Which copy

- **Proposed:** the closest to the publication of the article, as for the old
  copies (slice 027). Only one the Web Archive says it served with success.
- None for an address which is already one of web.archive.org.

## Asking

- The availability interface,
  `https://archive.org/wayback/available?url=…&timestamp=YYYYMMDDhhmmss`
  (<https://archive.org/help/wayback_api.php>). It may answer nothing for a page
  which is archived: "none found" is not "none exists". To check before coding,
  and the list of all captures (CDX) as a second choice if it misses too many.
- Never while a page is shown: in the background, a few links at a time, about one
  request a second at most, waiting longer when told to (429).
- The answer is kept for each link and date, and asked again after some months
  when nothing was found.
- Nothing is sent but the address and the date, with our User-Agent.
- WP-CLI: a command to ask for the links which need it, with `--dry-run`, which
  can be run twice.

## In the page and the tools

- Menu of the link: "See on web.archive.org (date)", beside our copy when there
  is one, and saying both dates.
- A broken link without copy of ours: **proposed**, a click still leads to the
  address; the menu offers the Web Archive. The article is not changed.
- Mending (slice 024): "Replace with the copy of web.archive.org", for those who
  can edit the article, who sees it first.
- Link checker and archives pages: a filter for the links which have one.
- Off until turned on in the settings, which say that the addresses are sent to
  the Internet Archive.

## What this changes

- The Internet Archive learns the addresses of the links asked about, accepted
  above.
- We depend on its availability and on what it keeps: it withdraws pages when
  asked to.

## Not in this slice

- Asking the Web Archive to capture a page.
- Taking its copies into ours.

## Checks

The three cases and none of them; an empty answer, a 429, an unreachable service,
against a made-up interface in the tests; nothing asked when off; by hand on a
few old links.
