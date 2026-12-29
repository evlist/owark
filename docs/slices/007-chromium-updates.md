<!--
SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
SPDX-License-Identifier: GPL-3.0-or-later
-->

# Slice 007: the container updates its Chromium

State: **coded on 2026-12-29; 64 tests pass** and a real update was tried in a development session. Not tried on a server. Depends on: 003.

## Goal

Chromium receives the security fixes without anything around the container: no scheduled task, no script on the server, no access to Docker (**decided** 2026-12-29). The administrator runs `docker compose up -d` once.

## Content

- The image takes the `chromium` package of Debian, instead of the one of `playwright-core` (**decided**).
- A **supervisor**, the only process run as root, starts the service as `node` and, at start then every hour (`OWARK_UPDATE_INTERVAL`), asks Debian for a newer Chromium.
- When there is one, the service is **frozen**: the captures under way end, those waiting are turned away, then Chromium is updated and the tests run. It opens again only if they pass.
- The tests also run at every start: a restart does not open what failed them.
- A frozen service answers `POST /capture` with 503, `Retry-After` and why; `GET /health` tells the same, for the administration page of WordPress:

| Field | Content |
|---|---|
| `status` | `ok` or `frozen` |
| `reason` | `starting`, `chromium-update`, `update-failed`, `tests-failed` |
| `since` | since when |
| `current`, `available` | installed version of Chromium, and the newer one |
| `report` | the end of the output of what failed |
| `checkedAt`, `checkError` | last time Debian was asked, and why it could not be |

- `POST /update` asks for a check now (a "retry" button of the plugin).
- *Proposed:* when Debian cannot be reached, the service goes on with its Chromium and tells it in `checkError`.

## What it costs

The container of the service is no longer read-only, and its supervisor keeps the capabilities `apt` needs. The service and Chromium still run without root: a page leaving the sandbox cannot change the browser without a second flaw.

The instance for the old archives has no network and cannot update: rebuild the image before a conversion.

## Tried (development session, 2026-12-29)

- An image built with `156.0.8078.79` found `156.0.8078.159`, froze, updated, passed the tests and opened, in about a minute, with the capabilities of the Compose file; the service then ran as uid 1000 with no capability.
- Without any network it opens after the tests, about a minute, with `checkError`.
- *Not tried:* a failed update or failed tests in a real container (the states are tested with fakes), the hourly check over time.

## Frames of other sites

The Chromium of Debian runs each site in a process of its own, where our driver does not install SingleFile: the frames of other sites were missing from the copy. It is launched with `--disable-site-isolation-trials`, which gives the behaviour of the previous browser (*proposed*). A page exploiting a flaw of Chromium could then read what the other sites of that one page sent: each capture has its own browser, without cookie nor account.

## Open

- Keeping the isolation, by teaching the driver to reach the processes of the frames (not tried).
- Only Chromium and what its new version requires are updated. The other packages wait for a rebuild of the image.

## Tests

The supervisor and the frozen service, without network. A real update in a container: an image built with the older Chromium of Debian updates to the fix.
