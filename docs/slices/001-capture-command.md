<!--
SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
SPDX-License-Identifier: GPL-3.0-or-later
-->

# Slice 001: the `capture` command

State: **coded on 2026-12-28; 18 automated tests pass** in the restricted container, without network. Depends on: nothing. **Tried on Eric's server on 2026-12-28** (below). See [`singlefile_container/`](../../singlefile_container/README.md). Everything here is *proposed* unless marked otherwise.

## Goal

One image, one command: from a URL to a self-contained copy of the rendered page, run by hand.

```bash
docker compose run --rm -T owark capture 'https://example.org/page' > result.tar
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
- Only `http:` and `https:` are accepted. `file:` is refused unless a setting of the container names a directory it may read from (needed by the conversion of the old archives).
- Limits on duration and size of a capture.
- Window size is a setting (default 1280 x 900).

## Settled by a trial (2026-12-28)

**Our own Node driver** of Chromium injects SingleFile's scripts, rather than SingleFile CLI attached to our browser: the status is known before anything is kept, the screenshot is taken in the same visit, and what the page cannot fetch is read by the network stack of Chromium.

- The sandbox needs, under Docker, the default `seccomp` profile plus `chroot`, `clone`, `clone3`, `setns`, `unshare`, with no capability, `no-new-privileges` and a read-only file system. Whether all five are needed was not checked.
- An image that a script loads only on scroll was missed, also by SingleFile CLI 2.0.83: the page is scrolled through before the capture (at most 100 windows).
- The trial used SingleFile CLI 2.0.83, the newest that runs on Node 22. The command uses **2.39.0** on Node 24.
- Importing SingleFile's code puts the image under the obligations of the AGPL.

## Found on real pages

Tried from the development session, through its proxy (a throwaway build), not on Eric's server:

- A response header sent twice made the capture wait until its time limit (fixed, with a test).
- `www.wikipedia.org` and a page of MDN: complete copies; the MDN one took 65 seconds there.
- An article of `en.wikipedia.org` answered 429: reported as `HTTP 429`, no copy.

## On Eric's server

2026-12-28, the repository as pushed:

- The image builds and the 18 tests pass: the sandbox of Chromium works there.
- `https://fr.wikipedia.org/wiki/Nantes`, with `--screenshot`: status 200, no error, hashes as announced. The copy opens without network and JavaScript, with correct accents and every visible image. `page.html` 7 MB, `page.png` 23 MB (75,890 pixels high).
- 58 of its 254 images have no source in the copy, all in hidden blocks (alternative maps and the like): probably never loaded, as Chromium does not load a lazy image while it is hidden.

*To consider later:* a lighter screenshot (smaller, JPEG or WebP).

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

Refusals (`robots.txt`, `noarchive`: slice 002, so until then capture only pages one may archive), the service (003), the network isolation (004), the old archives (005), WordPress.
