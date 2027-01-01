<!--
SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
SPDX-License-Identifier: GPL-3.0-or-later
-->

# Slice 015: judging the copies, managing the links

State: the link checker part coded on 2027-01-01, tests pass; not tried on a
server. The Archives part is not coded.

Depends on: 011 (unusable copies), 014 (the Archives page), 022 (the link checker),
029 (erasing one copy).

Two judgements which are not the same: **of a copy** (it does not show the page)
and **of a link** (the address is no longer good). Each is made where it is seen.

## From the Archives page

That is where a bad copy shows, by its image.

- **Decided:** "Declare the copy unusable" there too, and "Show the copy again".
- **Proposed:** on a line and as a grouped action, it judges **that copy**: readers
  no longer have it, another copy of the link takes its place if there is one. The
  action of the menu of a link (slice 011) goes on withholding all its copies.
- **Proposed:** the line says "unusable", and a filter finds them.
- **Proposed:** grouped erasing of the copies chosen, with a confirmation.
- **Proposed:** a copy may also be said **not faithful**: still offered, and the
  Web Archive beside it (slice 028).

## From the link checker

Today: "Mark as broken" and "Mark as OK", which judge the address.

- **Decided:** "Mark as broken" and "Mark as OK" as grouped actions. A domain which
  was sold or is gone: search its name, select the lines, apply.
- **Decided:** no action of its own for a whole site.
- **Proposed:** "Let the checker decide" grouped too.
- **Proposed:** the number of lines a page shows can be chosen, as in the Archives
  page: fifty today, and a grouped action takes those of one page only.

**Decided:** the page is aligned with the Archives page: the image of the latest
copy, columns which sort (site and HTTP status added), filters (site; redirected,
sent to a home page, checker in disagreement, without copy, copy unusable, HTTP
status), search by address or title of an article.

**Open:** the state of the copy in the link checker, with its action, or a link to
the Archives page.

## Also

- **Proposed:** a link, or a site, no longer archived.

## Checks

One copy unusable and another taking its place; all unusable; several links marked
then given back; those not chosen untouched; capabilities and nonces.
