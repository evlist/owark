<!--
SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
SPDX-License-Identifier: GPL-3.0-or-later
-->

# CLAUDE.md

Instructions for Claude Code sessions working in this repository.

## Read first

1. `docs/IA.md`: architecture, constraints, validation, current state.
2. `docs/slices/README.md`: the slices of work, done and planned.
3. `docs/design/README.md`: the reasoning behind the decisions; every point is marked decided, proposed or open. Do not assume a point that is not marked decided. The cross-project context is in the repository `evlist/shared-room`.

## Language

- Talk to Eric in **French**.
- Everything stored in the repository (code, comments, documentation, commit messages) is in **English**.

## Rules

- **This repository is public.** No server name, path, address or other detail of Eric's infrastructure, and nothing copied from a private repository.
  - The code and the Compose files take what depends on a server from variables; `.env.example` holds made-up values only.
  - The values of a server stay in its untracked `.env` and `compose.override.yaml`; host files (firewall, resolver), and whatever mentions Eric's servers (choices, trial results), go to the private repositories.
  - A secret is in a file of mode 600, never in a repository, preferably not in an environment variable.
  - Before every push, search the changes **and the commit messages** for the names, addresses and paths of the servers. No protection may rest on their being unknown.
- Small vertical slices, test first when practical; document a slice in `docs/slices/` before coding it, and note its dependencies.
- Every file carries an SPDX header (GPL-3.0-or-later) or is covered by `REUSE.toml`; keep `reuse lint` clean.
- In `singlefile_container/`: run the tests with `docker compose build && docker compose run --rm -T test`; a bug gets a test that fails without its fix.
- In `wordpress/`: WordPress coding standards, no `phpcs:ignore` outside tests; capability and nonce checks, translatable strings and `uninstall` handling come with the feature.
- A step that migrates data is a command that can be run twice, with `--dry-run`, a report and a way to check the result.
- Anti-robot protections are never got around (`docs/design/refusal.md`).
- Say what ran only under automated tests and what was never tried on a real server or site.
- Never ask for, store or commit tokens or passwords. Do not create repositories, pull requests or push to another branch unless asked.
