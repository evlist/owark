<!--
SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
SPDX-License-Identifier: GPL-3.0-or-later
-->

# Slice 022: checking the links

State: coded on 2026-12-31, tests pass; not tried on a server.

Depends on: 008, 012, 016.

Links break long after they were copied. The plugin asks each address again, from
time to time, to know which ones answer.

## The checker

- **Decided:** entirely in PHP, without the capture service, with a user agent of
  its own.
- *Proposed:* the user agent of a Chromium followed by
  `owark-link-checker (+<address of USER_AGENTS.md>)`. PHP does not behave as
  Chromium on the network: compare on real links with a plain user agent before
  keeping it, as some protections may answer it more refusals.
- **Decided:** `robots.txt` is respected. The rules for `owark-link-checker`, else
  for `owark`, else for `*`. A forbidden address is *not checkable*, not broken.
- It asks for the headers, and for the page when the server does not answer that;
  it keeps nothing of it (slice 023 compares it).
- One request at a time, spaced out by site.
- The addresses come from the contents, some from comments: the requests use the
  "safe" functions of WordPress, which refuse private addresses, also after a
  redirection. This protects less than the isolation of the capture service.

## What an answer says

| Answer | Result |
|---|---|
| 2xx | answers |
| 404, 410, no such site | gone |
| 403, 429, a protection against robots | unknown |
| permanent redirection | answers, the new address is shown |
| anything else | fails for now |

A site which cannot be reached, or whose `robots.txt` answers 5xx, fails: the page
is not asked, and after 4 times the link is broken.

## When

- **Decided:** after a failure the checks go on, at a long interval.
- **Decided:** a link which answers, every month; a failing one, every week,
  broken after 4 failures in a row; a broken one, every month, without end.
- **Decided:** these intervals and the number of failures are settings.
- A broken link which answers again becomes *suspect* (slice 023).

## In the table

The state of the address (answers, fails, broken, not checkable, unknown), the
date of the last check and since when; the "Broken" view of slice 012 shows both.
A link has one state, whatever the number of its copies and articles.

## The two robots

- *Proposed:* `USER_AGENTS.md` at the root of the repository: for each robot, its
  name, its purpose, what it reads, how often, how to stop it in `robots.txt`, and
  where to write.
- **Decided:** the robot of the captures is renamed `owark-archiver`, without the
  user agent of Chromium before it:
  `owark-archiver/<version> (+<address of USER_AGENTS.md>)`. It changes the
  capture service too.
- *Proposed:* in `robots.txt` and `X-Robots-Tag` it obeys `owark-archiver`, and
  still `owark`.

## Tried

On 2026-12-31, on a throwaway WordPress: the tests, the pages in a browser, the
update of a base of the previous version, and four public addresses over HTTPS.
The two user agents have not been compared on real links
(`wp owark check url <address> [--plain]` does it).
