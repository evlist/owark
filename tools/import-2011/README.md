<!--
SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
SPDX-License-Identifier: GPL-3.0-or-later
-->

# Taking in the copies of the 2011 plugin

[Slice 027](../../docs/slices/027-old-copies.md). It lives on the branch
`migration-from-legacy`. The old table and files are only read. Try it on a copy
of the site first.

## Before

- Save the old files with `cp -a`: their dates are part of what is taken in.
- WordPress 6.2 or later, with the plugin of this branch in place of the old one.
  Leave **Capture** off in its settings.
- Docker, and the image of the service: `docker compose build` in
  `singlefile_container/`.

## Steps

`wp` runs where WordPress is; `convert.sh` on a machine with Docker and the old
files.

```bash
wp owark links collect
wp owark import list > manifest.jsonl
./convert.sh manifest.jsonl /path/to/owark-archives out --dry-run
./convert.sh manifest.jsonl /path/to/owark-archives out
wp owark import run /path/to/out --dry-run
wp owark import run /path/to/out
```

`convert.sh` can be stopped and run again: what is converted stays. It writes
`out/report.jsonl`, one line for each copy of the table: `converted`,
`no directory` (not on disk), `no page` (an image or another file, or a page not
recognised) or `failed`, with why. A directory deeper than the table says is
taken when only one ends that way. `run` can be run again
too, also after more links are collected.

To start over one copy, remove its `.tar` from `out` and run `convert.sh` again;
`run` does not replace a copy already stored.

## Test

`./test.sh` (Docker): made-up old archives, a throwaway WordPress.
