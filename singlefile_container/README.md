<!--
SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
SPDX-License-Identifier: GPL-3.0-or-later
-->

# Capture container

From a URL to a self-contained copy of the rendered page: Chromium, launched with its sandbox, and SingleFile.

```bash
cd singlefile_container
docker compose build
docker compose run --rm -T owark capture 'https://example.org/page' > result.tar
docker compose run --rm -T owark capture --screenshot 'https://example.org/page' > result.tar
tar -xf result.tar    # meta.json, page.html and, if asked, page.png
```

`-T` is needed: without it Compose may attach a terminal, which spoils the archive.

| Exit code | Meaning |
|---|---|
| 0 | captured |
| 1 | failed: `error` of `meta.json` tells why |
| 2 | wrong call |
| 3 | the site refuses: `refusal` of `meta.json` gives the reason and, if asked, the delay (`retryAfter`) |

With 1 and 3 there is no file but `meta.json`.

## Refusals

The command announces itself as `owark/1.9 (+https://github.com/evlist/owark)` and keeps no copy of a page its site does not want archived: `robots.txt`, `noarchive`, 401, 403, 429 ([slice 002](../docs/slices/002-refusals.md)). A site can forbid it by the name `owark`.

**The network is not isolated yet** (slice 004): the container reaches whatever the host's default Docker network reaches, internal addresses included. Capture only addresses you trust.

## Settings (environment variables)

| Name | Default | Meaning |
|---|---|---|
| `OWARK_FILE_ROOT` | empty | Directory that `file:` URLs may be read from. Empty: `file:` is refused. |
| `OWARK_WIDTH`, `OWARK_HEIGHT` | 1280, 900 | Window of the browser. |
| `OWARK_TIMEOUT` | 90000 | Longest duration of a capture, in milliseconds. |
| `OWARK_MAX_BYTES` | 52428800 | Largest file returned. |

## Tests

```bash
docker compose build && docker compose run --rm -T test
```

They run without network, on pages they serve themselves.

## Licences

The files of this directory are GPL-3.0-or-later, except `seccomp.json` (Docker's default profile, Apache-2.0, with one rule added). The command loads code of [SingleFile CLI](https://github.com/gildas-lormeau/single-file-cli), which is AGPL-3.0-or-later: the obligations of the AGPL apply to the image, in particular to a modified version offered as a service. `src/singlefile.mjs` relies on internal modules of SingleFile CLI: check it when changing the pinned version.
