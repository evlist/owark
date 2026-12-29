<!--
SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
SPDX-License-Identifier: GPL-3.0-or-later
-->

# Architecture

## Current state

The **capture command** and the **service on a Unix socket** exist and respect refusals (slices 001 to 003 and 007, the latter keeping Chromium up to date, [`../singlefile_container/`](../singlefile_container/README.md)); it has been tried on a server, and its network is not isolated. The **WordPress plugin** collects the links, has them captured, stores and shows the copies (slices 008 and 009, [`../wordpress/`](../wordpress/README.md)). The rest is not coded. The design is in [`design/`](design/README.md), the planned work in [`slices/`](slices/README.md).

## Parts

*Proposed.*

- **Capture container** (`singlefile_container/`): receives a URL, returns the copy and its metadata. Stateless.
- **WordPress side** (`wordpress/`): finds the links, keeps the queue, asks for captures, stores and shows them. No script of a copy runs when it is shown.

The container is called by WordPress and never calls it.

## Constraints

- **Decided:** JavaScript of a page must be run for its capture; a refusal to be archived is respected.
- The container runs unknown code and its output is not trusted ([`design/isolation.md`](design/isolation.md)).

## Validation

`reuse lint`, and `docker compose build && docker compose run --rm -T test` in `singlefile_container/`.
