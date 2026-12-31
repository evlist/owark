<!--
SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
SPDX-License-Identifier: GPL-3.0-or-later
-->

# Slice 023: links which now lead elsewhere

State: proposed (2026-12-31).

Depends on: 022.

A domain sold or a site which changed answers 200: only clues can tell. Each one
makes the link **suspect**, with its reason; an administrator confirms (broken) or
sets it aside, and the same clue is not raised again.

## Clues

- A long outage, then an answer again.
- A redirection to another domain, or to a home page.
- Name servers of a parking service, or a page offering the domain for sale.
- A title and a text which have little left of those of **our copy**. The page
  read is compared and not kept. Probably the strongest clue; its threshold is to
  be set on real links.
- The registration of the domain.

## Registration and name servers

- Name servers: `dns_get_record()`, for every domain. A change is a weak clue:
  owners change their host too.
- RDAP, the successor of whois, is JSON over HTTPS; the list of the services is at
  <https://data.iana.org/rdap/dns.json>. A **registration later than our copy**
  means that the domain was dropped and taken again. A sale without a drop keeps
  the date and is not seen.
- On 2026-12-02 the list had `com`, `net`, `org`, `info`, `fr`, `fi`, `si`, `nl`,
  `pl`, `cz`, `no`, `uk` and `is`, and not `eu`, `de`, `es`, `it`, `hu`, `hr`,
  `lt`, `lv`, `ee`, `at`, `ch`, `be`, `pt` or `se`.

## Open

- Whois on port 43 for the others: each registry answers its own way, some
  restrict it, and the server may block the port. Not tried.
- Comparing the servers or the registration needs a first reading: nothing is
  known of the past, except the date of our copies.
