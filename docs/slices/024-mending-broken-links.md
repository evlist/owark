<!--
SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
SPDX-License-Identifier: GPL-3.0-or-later
-->

# Slice 024: mending the broken links

State: proposed (2026-12-31).

Depends on: 022, 023. The replacement by our copy depends on 011.

**Decided:** an administrator can update the broken links.

## Actions, from the table

- Replace the address by a new one (the one of a permanent redirection is
  offered).
- Remove the link, keeping its text.
- Set aside: the link is fine, or is to stay as it is.
- Replace by our copy, once readers can see copies (slice 011). Showing them the
  page of others is publishing it again: a question of rights to settle there.

## Writing in the articles

- Every article holding the link, listed and shown before anything changes;
  each one can be left out.
- Only the address of the link, in the blocks and the classic content; a revision
  of each article is kept. Links in comments are shown, not changed.
- Capability to edit each article, and a nonce.
- The same as a WP-CLI command, with `--dry-run`, which can be run twice.

- **Decided:** the date of modification of an article does not change.

## Open

- Whether the new address is captured at once (*proposed:* yes).
