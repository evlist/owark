<!--
SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
SPDX-License-Identifier: GPL-3.0-or-later
-->

# Slice 020: consent screens and endless pages

State: coded on 2026-12-30, tests pass; the consent screen and the parked pages
not tried on a server.

Depends on: 013, 018.

## Consent screens of Google and YouTube

A whole page of its own, where the refusal by click may fail, leaving a "copy"
of that screen.

- The refusal is given in advance, as the cookie `SOCS` which these sites set
  when one rejects all. Its value is not documented: it is the same answer as the
  button, to be checked on a server where the screen shows.
- A capture which ends on a `consent.…` address is a failure, never a copy.

## Pages which never finish

Parked domains and others which keep loading or moving lose everything when the
time is over.

- After 60% of the time, loading is stopped and the page is taken as it is:
  no more scrolling, no more waiting.
- The error of a capture which still passes its time says what was being done.
