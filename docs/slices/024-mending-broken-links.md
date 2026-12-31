<!--
SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
SPDX-License-Identifier: GPL-3.0-or-later
-->

# Slice 024: mending the broken links

State: coded on 2026-12-31, tests pass; tried on a server (replacing, removing,
the new address captured).

Depends on: 022, 023. The replacement by our copy depends on 011.

**Decided:** an administrator can update the broken links.

## Actions, from the table

- Replace the address by a new one (the one of a permanent redirection is
  offered).
- Remove the link, keeping its text.
- Set aside: the link is fine, or is to stay as it is. Since slice 011, the
  decision "OK": the link goes on being checked.
- *Not coded:* replace by our copy, once readers can see copies (slice 011). Showing them the
  page of others is publishing it again: a question of rights to settle there.

## Writing in the articles

- Every article holding the link, listed and shown before anything changes;
  each one can be left out.
- Only the address of the link, in the blocks and the classic content; a revision
  of each article is kept. Links in comments are shown, not changed.
- Capability to edit each article, and a nonce.
- The same as a WP-CLI command, with `--dry-run`, which can be run twice.

- **Decided:** the date of modification of an article does not change.
- **Decided:** the new address is captured before the rest, one copy for the
  articles mended.
- A place in the page (`#…`) follows the new address; a button whose link is
  removed keeps its element.
- `wp owark mend replace <url> <new-url>` and `wp owark mend remove <url>`.
