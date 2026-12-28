<!--
SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
SPDX-License-Identifier: GPL-3.0-or-later
-->

# Capture

- **Decided:** many pages need their JavaScript to be run, so `wget` or HTTP requests from PHP are not enough.
- *Proposed:* Chromium in a separate container, driven by [SingleFile CLI](https://github.com/gildas-lormeau/single-file-cli), which writes the rendered page with its resources into one HTML file. SingleFile is AGPL: it stays in its own container; a modified version offered as a service must publish its source.
- *Proposed:* for each capture `page.html` (the copy), `page.png` (**optional, decided** 2026-12-28: full-page screenshot, the visual witness, made in the same visit) and `meta.json` (requested and final URL, HTTP status, title, date, file hashes, error).
- *Proposed:* one `capture` command in the image, run by hand to test and called by the service, so that what is tested is what runs. The service listens on a Unix socket ([`isolation.md`](isolation.md)).

Gotenberg was looked at (source read, not run): it makes full-page screenshots but has no HTML export.

## Trials

2026-12-28, published image `capsulecode/singlefile`, four pages: results found remarkably good. Opened with no network and JavaScript off, nothing was loaded from outside and no image was missing.

| Page | Size | Seen |
|---|---|---|
| `www.wikipedia.org` | 160 KB | faithful |
| OpenStreetMap, a map with a marker | 1 MB | grey band at the bottom, welcome panel over the map |
| home of a blog | 9 MB | complete |
| an article with video, map, track and gallery | 8 MB | complete but the video |

Trying it, on trusted URLs only (whether this image keeps the sandbox of Chromium was not checked):

```bash
docker run --rm capsulecode/singlefile "https://www.wikipedia.org" > wikipedia.html
```

## Known limits

Anti-bot protections, paywalls, pages behind a login, cookie banners, images loaded on scroll, endless scroll, inner scrolling areas, videos, interactive applications. Maps are frozen as captured. A capture can succeed and be useless: check a sample by eye.

*Proposed:* normalise URLs (session and tracking parameters) before deciding what to capture.

Existing alternative without own copies: the Internet Archive's Wayback Machine Link Fixer (not tried). owark is worth rewriting to keep our own copies.
