<!--
SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
SPDX-License-Identifier: GPL-3.0-or-later
-->

# Slice 015: judging the copies, managing the links

State: written on 2027-01-01, not coded.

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

- **Decided:** "Mark all links of this site as broken", for a domain which was
  sold or is gone. The site is the name of the host without "www.", as in the
  Archives page.
- **Proposed:** a page first lists the links and their articles, each can be left
  out; then each takes the decision "broken", undone as today ("Let the checker
  decide", also grouped).
- **Proposed:** "Mark as broken" and "Mark as OK" as grouped actions too.
- **Proposed:** WP-CLI, with `--dry-run`, which can be run twice.

**Open:**

- The links of that site collected later: marked too (the site is remembered), or
  only those there now?
- Subdomains of the site: with it or not?
- The state of the copy in the link checker, with its action, or a link to the
  Archives page.

## Also

- **Proposed:** a link, or a site, no longer archived.

## Checks

One copy unusable and another taking its place; all unusable; a whole site marked
then given back; nothing of another site touched; capabilities and nonces.
