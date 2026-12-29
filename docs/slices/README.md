<!--
SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
SPDX-License-Identifier: GPL-3.0-or-later
-->

# Slices

A slice is documented here before it is coded.

| Slice | Content | Depends on | State |
|---|---|---|---|
| [001](001-capture-command.md) | `capture` command: our own image, from a URL to `page.html`, `meta.json` and, if asked, `page.png` | none | coded, tests pass and tried on a server |
| [002](002-refusals.md) | Respect of refusals | 001 | coded, tests pass; not tried on a server |
| 003 | Service on a Unix socket, then its isolated deployment | 001, 002 | planned |
| 004 | Conversion of the old archives by an external script that calls the service | 001, 003 | planned |

**Decided** (2026-12-28): the conversion comes after the isolated deployment, so that it runs in a secured environment. It does not complicate the container: it is an external script that uses the same mechanisms as the WordPress plugin will.
