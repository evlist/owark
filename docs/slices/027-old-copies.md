<!--
SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
SPDX-License-Identifier: GPL-3.0-or-later
-->

# Slice 027: taking in the copies of the 2011 plugin

State: coded on 2027-01-01 on the branch `migration-from-legacy`, which is not
meant to be merged; tried on made-up archives, not on the real ones. How to run
it: [`tools/import-2011/`](../../tools/import-2011/README.md). Depends on: 001, 009, 017, 011. What is
known of the old copies: [`old-archives.md`](../design/old-archives.md).

**Decided:** the site which holds them is a site of its own, whose articles still
have the original addresses. The capture service makes the copy and its
thumbnail from the old files, and the copy is attached to the link.

## A command and a script

**Decided:** on a branch of its own, `migration-from-legacy`, not meant for
`master`: the WordPress side is a WP-CLI command of the plugin, `wp owark
import`, and the conversion a script in `tools/import-2011/`. The new plugin is
first installed there, and the links collected.

1. **`list`** writes, from the old table, what is to be converted. The table is
   only read.
2. **A script, on the host**, converts each one with the `capture` command of the
   image (`--gzip --thumbnail`), in a container **without network** which sees
   the old files read-only and may read nothing else. It writes one archive per
   copy.
3. **`run`** stores them with the storage of the plugin and attaches them to
   their links.

Each step can be run twice, has `--dry-run` and ends with a report: converted,
failed, without a link any more.

The only change in the plugin: a copy is stored at the date its metadata give,
not at the time it is written.

## Metadata

**Decided:** those of the capture of then, never those of the conversion.

| What | From |
|---|---|
| address, instead of `file:…` | the old table |
| date of the capture | the old table |
| encoding | the old table, else the page |
| title | the page |
| program which saved it | wget, with the name the 2011 plugin gave |
| last change of the page, when the server told it | the date of the saved file (wget sets it), if the copies of the directory kept it |

No `file:` address stays, neither in the metadata nor in the comment SingleFile
writes at the head of the copy. The conversion is noted apart, with its date and
versions. The headers of the answer were not saved.

## Rules (*proposed*)

- The old files and table are never changed.
- The scripts of the old pages run during the conversion, without network; none
  stays in the copy.
- Each article citing the address gets, as if it had been captured, the copy made
  closest to its publication: the old table names no article, and this one is the
  most like the page cited.
- Every row of the table is tried, whatever wget returned: a missing image made
  it fail. The page is found by its name; only a row wget was happy with may take
  the largest page of the directory, and the report says so.
- A copy whose address no article cites is stored, and seen by administrators
  only.

## Which copy is shown

**Decided:** that of the article, chosen as above. Capturing stays off on that
site. Elsewhere the latest copy of the link is shown; the others are in the
archives page.

## Checks

A converted copy shows accents and styles; one of each odd shape (no
`index.html`, `?` in a name, no declared encoding); running twice adds nothing;
the old directory is as before; no `file:` in a copy or its metadata.
