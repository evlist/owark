<!--
SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
SPDX-License-Identifier: GPL-3.0-or-later
-->

# Slice 001: the `capture` command

State: **written, to be validated; nothing coded.** Depends on: nothing. Everything here is *proposed* unless marked otherwise.

## Goal

One image, one command: from a URL to a self-contained copy of the rendered page, run by hand.

```bash
docker compose run --rm owark capture 'https://example.org/page' > result.tar
```

## Content

- `singlefile_container/`: `Dockerfile`, `compose.yaml`, the command and its tests.
- **Fixed versions** of the base image, Chromium and SingleFile.
- **Chromium is launched by us, with its sandbox**, as a non-root user. SingleFile CLI 2.0.83 adds `--no-sandbox` and `--single-process` when it launches the browser itself (read in `lib/constants.js` and `lib/browser.js`), so it must not.
- Output, a tar archive on standard output:
  - `page.html`: the copy;
  - `page.png`, **optional** (decided): screenshot of the whole page, only when asked for with `--screenshot`, **made in the same visit**;
  - `meta.json`: requested URL, final URL, HTTP status, title, date (UTC), versions of the tools, size and SHA-256 of the files produced, error.
- A failure still returns `meta.json` with the error, and a non-zero exit code.
- Only `http:` and `https:` are accepted. `file:` is refused unless a setting of the container names a directory it may read from (needed by slice 004).
- Limits on duration and size of a capture.
- Window size is a setting (default 1280 x 900).

## To settle first

A short trial, before the rest of the code: how to get the copy and the screenshot from one visit, with the sandbox.

1. Our own Node driver of Chromium, injecting SingleFile's scripts. Full control (needed by slice 002 to read headers before keeping anything), but it may mean rewriting how SingleFile CLI fetches resources.
2. SingleFile CLI attached to our Chromium (`--browser-remote-debugging-URL`), and the screenshot taken beside it. Less code; to check that the screenshot can be taken in the same tab.

Also to check: the `seccomp` profile Docker needs for the sandbox; the licence notice if our code imports SingleFile (AGPL).

## Tests

On pages served locally by the tests, without access to the outside:

- content written by JavaScript is in the copy;
- an image loaded on scroll is in the copy;
- the copy opened without network and without JavaScript loads nothing;
- accents of a page that is not in UTF-8;
- no `page.png` without `--screenshot`, one with it;
- a 404 and an unreachable address give `meta.json` with the error;
- `file:` is refused by default;
- Chromium runs with its sandbox (checked on the running process).

## Not in this slice

Refusals (`robots.txt`, `noarchive`: slice 002, so until then capture only pages one may archive), the service and the network isolation (003), the old archives (004), WordPress.
