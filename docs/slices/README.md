<!--
SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
SPDX-License-Identifier: GPL-3.0-or-later
-->

# Slices

None is started. A slice is documented here before it is coded.

*Proposed* order, the first three being enough to recover the old archives without touching WordPress:

| Slice | Content | Depends on |
|---|---|---|
| 001 | `capture` command: our own image with fixed versions of Chromium and SingleFile, sandbox kept; `https:` or `file:` URL to `page.html`, `page.png`, `meta.json`; tests on local pages | none |
| 002 | Respect of refusals | 001 |
| 003 | Conversion of the old archives, without network, with `--dry-run`, resumable, with a report | 001 |
| 004 | Service on a Unix socket, then its isolated deployment | 001, 002 |
