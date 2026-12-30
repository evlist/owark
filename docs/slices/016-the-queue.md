<!--
SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
SPDX-License-Identifier: GPL-3.0-or-later
-->

# Slice 016: the queue

State: coded on 2026-12-30.

Depends on: 009, 014.

The table of slice 014 is there to check the copies. This page tells whether the
machine moves forward, and in which order.

## Page: Tools > owark queue

- **Now**: the address being captured and since when; the state of the service
  (asked when the page is shown); the last run, the next one, the last problem
  and when it was met.
- **Next**: what is due, in the order it will be taken: what was asked, what was
  published, what was collected. One line for each capture to make, with the
  attempts. The first 100.
- **To be tried again**: what failed or was asked to wait, with the reason and
  the time.
- **Time left**, estimated from the pace of the last captures.
- Two actions on a line: **Do first** and **Remove from the queue**.

A removed line keeps the copy it had, if it was asked again; else its state is
`removed`. It is not collected again, and erasing the captures leaves it so.
"Capture again", in the table, brings it back.

## Also

- The problem of a run is forgotten as soon as the service answers, instead of
  staying until the end of the next run.
- Times are shown in the time zone of the site.

## Tried

On 2026-12-30, on a throwaway WordPress: the tests of the plugin (order, both
actions, erasing, the problem forgotten), and in a browser the page, "Do first",
"Remove from the queue" and the removed line in the table. Not tried: a queue of
some thousands of lines, the display of a capture under way in a browser, a
frozen service on the page.
