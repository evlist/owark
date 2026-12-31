<!--
SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
SPDX-License-Identifier: GPL-3.0-or-later
-->

# Slice 027: taking in the copies of the 2011 plugin

State: proposed on 2026-12-31, not coded. Depends on: 001, 009, 017, 011. What is
known of the old copies: [`old-archives.md`](../design/old-archives.md).

**Decided:** the site which holds them is a site of its own, whose articles still
have the original addresses. The capture service makes the copy and its
thumbnail from the old files, and the copy is attached to the link.

## Three steps (*proposed*)

The new plugin is first installed there, and the links collected.

1. **`wp owark import list`** writes, from the old table, what is to be converted:
   address, date, encoding, directory. The table is only read.
2. **A script, on the host**, converts each one with the `capture` command of the
   image (`--gzip --thumbnail`), in a container **without network** which sees
   the old files read-only and may read nothing else. It writes one archive per
   copy.
3. **`wp owark import run`** stores them as the other copies, with their date and
   address of then, and attaches them to their links.

Each step can be run twice, has `--dry-run` and ends with a report: converted,
failed, without a link any more.

## Rules (*proposed*)

- The old files and table are never changed.
- The scripts of the old pages run during the conversion, without network; none
  stays in the copy.
- An imported copy does not change what is to be captured.
- A copy whose address no article cites is stored, and seen by administrators
  only.

## Which copy is shown (*open*)

A link may then have an old copy and a recent one, and a recent one may show a
domain sold since. *Proposed:* the copy made closest to the date of the article.
Today it is that of the article, else the last one stored, which an import would
make wrong.

## Checks

A converted copy shows accents and styles; one of each odd shape (no
`index.html`, `?` in a name, no declared encoding); running twice adds nothing;
the old directory is as before.
