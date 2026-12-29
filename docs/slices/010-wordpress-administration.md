<!--
SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
SPDX-License-Identifier: GPL-3.0-or-later
-->

# Slice 010: administration of the copies and refusals

State: **written, to be validated; nothing coded.** Depends on: 009.

## Content

- The list of links with their state; a refusal shows all the service told ([slice 002](002-refusals.md)), escaped, and when to try again.
- The state of the service (`GET /health`): frozen, why, since when, the report; a button asking for a new check (`POST /update`).
- Trying a link again, or excluding it.
