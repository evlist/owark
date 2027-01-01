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

## Service

```bash
docker compose up -d --build service
docker compose exec -T service node /app/src/cli.mjs request 'https://example.org/page' > result.tar
docker compose exec -T service node /app/src/cli.mjs health
```

It listens on a Unix socket, in the volume `socket`, and on no port. From the host:

```bash
sudo curl --unix-socket "$(docker volume inspect -f '{{.Mountpoint}}' singlefile_container_socket)/owark.sock" \
    -d '{"url":"https://example.org/page","screenshot":false}' -D headers.txt http://owark/capture > result.tar
```

- The body is `{"url": "…", "screenshot": false, "gzip": false}`; with `gzip` (option `--gzip` of the commands) the copy comes as `page.html.gz`; with `thumbnail` (`--thumbnail`) the archive has `thumb.jpg`, the top of the page, 320 pixels wide ([slice 017](../docs/slices/017-thumbnails.md)). A PDF document comes as `document.pdf`, as received ([slice 019](../docs/slices/019-pdf-documents.md)). `POST /capture` answers 200 with the archive, also for a failure or a refusal: the header `Owark-Result` is `ok`, `error` or `refused`. 400, 405 and 413 are wrong requests; 503 with `Retry-After` means the queue is full.
- With `"anyCertificate": true` (`--any-certificate`), a page whose certificate is not accepted is taken again without verification; `certificate` of `meta.json` tells what is wrong with each host, and whether the copy is `doubtful`: a certificate for another name ([slice 029](../docs/slices/029-doubtful-certificates.md)).
- `GET /health` tells whether a capture is running and how many wait.
- The log (`docker compose logs service`) has a line when a capture starts, with its address, and one when it ends: outcome, HTTP status, reason, size, duration and memory of the process. A capture which takes the service down is the last one started.
- One capture at a time; a caller that goes away cancels its own.
- A caller which will not wait long sends `"wait": 30`: it gets `202` and a ticket, keeps its place and comes back with `GET /capture/<ticket>` ([slice 021](../docs/slices/021-waiting-with-a-ticket.md)).
- A caller mounts the volume (read-only is enough) and belongs to the group `OWARK_CALLER_GID` (33, `www-data`). `sh test/socket-access.sh` checks who may call.
- Old archives: a second instance without network, the only one allowed to read `file:` URLs, with its own socket: `OWARK_ARCHIVES=/path docker compose --profile files up -d files`.

| Setting of the service | Default | Meaning |
|---|---|---|
| `OWARK_SOCKET` | `/run/owark/owark.sock` | Path of the socket. |
| `OWARK_SOCKET_MODE`, `OWARK_SOCKET_GID` | 660, none | Rights on the socket. |
| `OWARK_QUEUE` | 10 | How many captures may wait. |
| `OWARK_SITE_DELAY` | 10000 | Milliseconds between two captures on one site. |

## Updates of Chromium

The service updates the Chromium of Debian by itself, at start and every hour, and is **frozen** meanwhile: `POST /capture` answers 503 with why, until the tests pass ([slice 007](../docs/slices/007-chromium-updates.md)). It opens about a minute after its start. `GET /health` tells the state; `POST /update` (or the command `update`) asks for a check now. `OWARK_UPDATE_INTERVAL`: seconds between two checks (3600).

The other commands and the instance for the old archives use the Chromium of the image: `docker compose build --pull --no-cache` brings it up to date.

## On a server

`compose.server.yaml` adds a network of its own, its resolver and a socket volume with a fixed name (`owark-socket`). The values go in `.env`, which is not versioned:

```bash
cp .env.example .env    # then put the values of the server
docker compose up -d --build service
docker compose exec -T service node /app/src/cli.mjs check
```

**This isolates nothing by itself:** the firewall of the host is what refuses. It must be in place first, and `check` is the proof: it fails if something of `OWARK_CHECK_BLOCKED` is reached, or something of `OWARK_CHECK_ALLOWED` is not. A target on which nothing listens passes whatever the rules: try each one without them. Run it again after a restart of Docker and of the machine.

On a server, start only the service named `service`; the other services of `compose.yaml` use the default network. The network has no IPv6.

## Refusals

The command announces itself as `owark-archiver/1.9 (+https://github.com/evlist/owark/blob/master/USER_AGENTS.md)` and keeps no copy of a page its site does not want archived: `robots.txt`, `noarchive`, 401, 403, 429 ([slice 002](../docs/slices/002-refusals.md)). A site can forbid it by the name `owark-archiver`, or `owark` ([USER_AGENTS.md](../USER_AGENTS.md)).

**The network is not isolated yet** (slice 004): the container reaches whatever the host's default Docker network reaches, internal addresses included. Capture only addresses you trust.

## Cookie banners

Before the page is collected, the banners [autoconsent](https://github.com/duckduckgo/autoconsent) (MPL-2.0) knows are answered **with a refusal**; `consent` of `meta.json` tells which one and whether it worked ([slice 013](../docs/slices/013-cookie-banners-and-purge.md)). One it does not know is refused too when it has a button which refuses; the rest stay in the copy.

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
