<!--
SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
SPDX-License-Identifier: GPL-3.0-or-later
-->

# Slice 002: respecting refusals

State: **coded on 2026-12-29; the 44 tests pass** in the restricted container. Not tried on a server. Depends on: 001. The rule is **decided** ([`../design/refusal.md`](../design/refusal.md)); the choices below are *proposed*.

## Identity

`User-Agent: owark/1.9 (+https://github.com/evlist/owark)` on every request (**decided** 2026-12-29: version 1.9, as 1.0 was already published). No disguise.

## Refusals

| Signal | Effect |
|---|---|
| `robots.txt` disallows the address | the page is **not requested**; also checked for each redirection of the page |
| `robots.txt` answers 429 or 5xx | not requested |
| 401, 403, 429 on the page | no copy; `Retry-After` is kept |
| `cf-mitigated: challenge` header | no copy |
| `noarchive` in `X-Robots-Tag` or in `<meta name="robots">`, for all robots or for `owark` | no copy |

`robots.txt` is read as RFC 9309 says: the group named `owark`, else `*`; longest rule wins, `Allow` on a tie; `*` and `$`; a 4xx other than 429 means there is no rule.

A refusal is a normal result: `meta.json` has a `refusal`, no other file, and the exit code is **3**.

## What `meta.json` tells

**Decided** (2026-12-29): as much as possible about why, to react to it and to show it in an administration page of WordPress.

| Field of `refusal` | Content |
|---|---|
| `reason`, `code` | `robots`: `robots.disallow`, `robots.unavailable`; `http`: `http.401`, `http.403`, `http.429`; `challenge.cloudflare`; `noarchive`: `noarchive.header`, `noarchive.meta`. Codes are stable, to act on and translate |
| `detail` | a sentence in English |
| `url` | the address concerned (it may be a redirection) |
| `retryAfter`, `retryAt` | the header as sent, and the date it means |
| `robots` | address and status of `robots.txt`; group, rule and line that forbid |
| `http` | status, status text, the telling headers (never cookies), and for 401, 403, 429 and challenges an `excerpt` of the text shown |
| `noarchive` | where it was said (header or meta) and the exact value |

Beside it, `visited` lists the addresses the page went through.

**What a site wrote is not trusted:** it is cut to 500 characters, and whatever shows it must escape it. Nothing of the content of a `noarchive` page is kept.

## Limits

- Only the addresses of the page are checked, not those of its images, style sheets and frames: they are read as by any visit.
- A CAPTCHA or a verification page served with status 200 and no header is not recognised.
- A prohibition written only in terms of use is not detected.
- Spacing the requests to one site, and `Crawl-delay`, belong to the caller (service, slice 003): the command captures one page.
- `file:` captures are not concerned: they make no request to a site.

## Tests

On local pages: each signal of the table, rules of `robots.txt`, a redirection to a forbidden address (which must not be requested), and the `User-Agent` of every request.

## Seen while coding

- What SingleFile reads outside of the page did not carry the identity set on the page: it is now also set when Chromium is launched.
- On a real site, from the development session: an address of `fr.wikipedia.org` forbidden by its `robots.txt` was not requested (exit code 3).
