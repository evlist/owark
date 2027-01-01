<!--
SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
SPDX-License-Identifier: GPL-3.0-or-later
-->

# Slice 015: judging the copies, managing the links

State: coded on 2027-01-01, tests pass; not tried on a server. "Not faithful" is
recorded, but offers nothing from the Web Archive until slice 028.

Depends on: 011 (unusable copies), 014 (the Archives page), 022 (the link checker),
029 (erasing one copy).

Two judgements which are not the same: **of a copy** (it does not show the page)
and **of a link** (the address is no longer good). Each is made where it is seen.

## From the Archives page

That is where a bad copy shows, by its image. On a line, and as grouped actions:

- "Declare the copy unusable" and "Show the copy again". It judges **that copy**:
  readers no longer have it, another copy of the link takes its place if there is
  one. The administrator still sees it, and is told. "Show the copy again" also
  lifts what the menu of a link (slice 011) withheld, which is all its copies.
- "Not faithful" (on a line only): still offered.
- "Erase the copy", after a confirmation. The attempt stays in the history.
- "Stop archiving" and "Archive again": no new capture of the link; its copies
  stay, and it goes on being checked. For a whole site: filter, select, apply.
  Links added later are archived: the exclusions of the settings are for those.

Filters find the copies unusable, those not faithful, and the links no longer
archived. "Capture again" works on a judged line: the new copy is not judged.

## From the link checker

"Mark as broken", "Mark as OK" and "Let the checker decide" judge the address, on a
line and as grouped actions. A domain which was sold or is gone: filter or search
its name, select the lines, apply. No action of its own for a whole site.

The page is aligned with the Archives page: the image of the latest copy, columns
which sort (site and HTTP status added), filters (site; redirected, sent to a home
page, checker in disagreement, without copy, copy unusable, HTTP status), search by
address or title of an article, and the number of lines of a page. A grouped action
takes those of one page only. Judging a copy is done from the Archives page.

## Checks

One copy unusable and another taking its place; all unusable; several links marked
then given back; those not chosen untouched; capabilities and nonces.
