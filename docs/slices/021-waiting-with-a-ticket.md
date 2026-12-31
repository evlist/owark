<!--
SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
SPDX-License-Identifier: GPL-3.0-or-later
-->

# Slice 021: waiting with a ticket

State: coded on 2026-12-31, tests pass; not tried on a server, nor with two sites.

Depends on: 003, 009.

Several sites may use one service. A request waited in the queue for as long as
the others took, past what its caller allows.

## Service

- `"wait": n` (1 to 60 seconds) in a request: if the capture is not ready after
  that, the answer is `202` with `{"ticket": …}`. The request keeps its place.
- `GET /capture/<ticket>` answers the same way: the capture, or `202` again, or
  `404` for a ticket it does not know.
- A capture nobody asks about for a minute is given up: a site which stops does
  not hold up the others. A result is given once.
- Without `wait`, as before.

## Plugin

- Asks with `wait: 30` and comes back with the ticket until the capture is there.
- A lost ticket (the service restarted) counts no attempt.
- A service which does not know the field is asked without it: plugin and
  container can be updated in any order.

**Decided** (2026-12-31): one queue for all. Each site sends one request at a
time, so they take turns already; a queue for each caller would need them to be
told apart.
