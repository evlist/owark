<!--
SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
SPDX-License-Identifier: GPL-3.0-or-later
-->

# Slice 012: broken links found while copying

State: coded on 2026-12-31, tests pass; not tried on a server.

Depends on: 009, 014.

A link which fails when it is copied may be gone for good, or only for now.

## Gone

- The page answers 404 or 410, or the name of the site does not exist.
- It is tried 4 times in a row, 1, 2 then 4 days apart: a week, against hours
  for the other failures.
- Then its state is **Broken**, a view of the table with the cause and the
  articles. The former copies stay on the line.
- Any other outcome in between starts the count again.

## Suspect

A page which sends to the home page of a site counts as copied, but is likely
gone. The table says so, and a filter lists them.

## Not in this slice

- **Decided** (2026-12-31): looking for broken links apart from copying comes
  later, with what to do with them. Few are expected to be found while copying
  once the old links are done.
- Changing the articles; proposing a copy of the Internet Archive.
- A page can also be gone behind a normal answer (a domain bought again, a page
  replaced): the answer alone will not tell.
