<!--
SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
SPDX-License-Identifier: GPL-3.0-or-later
-->

# Slice 003: the service on a Unix socket

State: **coded on 2026-12-29; 57 tests pass** in the restricted container, without network. Tried on a server through `request` (2026-12-29); not from another container. Depends on: 001, 002. Everything here is *proposed* unless marked otherwise.

## Goal

The capture stays running and is called by another container, without any port (**decided**: socket first).

## Content

- A `serve` command of the image: HTTP on the socket `OWARK_SOCKET` (default `/run/owark/owark.sock`), in a volume shared with the caller.
- `POST /capture`, a JSON body `{ "url": "…", "screenshot": false, "gzip": false }`: answers **200** with the same tar archive as the command. A capture that failed or was refused is also a 200: `meta.json` tells it (all about a refusal: [slice 002](002-refusals.md), for the administration page of WordPress), and a header `Owark-Result: ok | error | refused` saves opening the archive.
- With `gzip`, the copy comes compressed: `page.html.gz`, and `meta.json` gives the size and hash of both forms (added 2026-12-29).
- `GET /health`.
- 400 for a wrong request, 413 for a body too large, **503 with `Retry-After`** when the queue is full.
- **One capture at a time**, a queue of limited length (`OWARK_QUEUE`, default 10). A caller that goes away cancels its capture.
- **Requests to one site are spaced out** (`OWARK_SITE_DELAY`, default 10 seconds). The service does not retry: `retryAfter` is given back to the caller.
- One browser per capture, as the command.
- A second instance, same image, with `OWARK_FILE_ROOT` and no network, serves the `file:` captures (slice 005).
- A test with `curl --unix-socket`, documented.

## Checked (development session, `test/socket-access.sh`)

- A caller of the group of the socket (`OWARK_SOCKET_GID`, 33 for `www-data`), through the volume mounted **read-only**, is answered; another user is denied. The socket has the mode 660.

## Tests

Without network, through the socket: a capture, a refusal, a failure, wrong requests, a full queue, a caller that goes away, the delay between two requests to one site, a restart over an old socket file.
