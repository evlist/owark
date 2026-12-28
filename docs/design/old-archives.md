<!--
SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
SPDX-License-Identifier: GPL-3.0-or-later
-->

# The copies of the 2011 plugin

They are directories of files saved by `wget`, one per link and per date. They hold third-party scripts and possibly executable files: never serve them from a PHP-enabled server or from the origin of a site.

## Converting them

**Decided** (2026-12-28): the conversion turns each one into a safe self-contained copy, **in the secured environment**, after the isolated deployment of the service. It is an **external script** that uses the same mechanisms as the WordPress plugin will (the calls to the service), so that the container is not made more complicated. The originals are kept.

*Proposed:*

- The script lists the archives, asks a capture of each as a `file:` URL, stores the results and completes `meta.json` with the original address and the date of the archive. It has `--dry-run`, can be run twice and writes a report.
- It calls a **second instance of the same image**, with **no network** and the archives mounted read-only, the only instance allowed to read `file:` URLs. The instance that captures the web never reads files.

Findings:

- `file:` URLs work, also with `?` or `%` in file names (the URL must encode them).
- Stylesheets are kept only with the Chromium argument `--allow-file-access-from-files`.
- **Inline scripts of the page run during the capture**, although they are removed from the result. With the argument above they could read other files: only the archives may be readable in the container.
- What `wget` did not save is lost.
- A converted copy names the `file:` path and the date of the conversion. A `meta.json` must keep the original address and the date of the archive, from the `wp_owark` table of the plugin or else from the path of the directory.

Tried 2026-12-28 on two real archives (a page of 2013, an article of 2011) with the published image: both good, accents correct, only advertisement images missing. Not tried: pages without a declared encoding (the table holds it), the conversion of a whole set.

```bash
docker run --rm --network none -v /path/to/archives:/archives:ro capsulecode/singlefile \
  --browser-args='["--no-sandbox","--allow-file-access-from-files"]' \
  "file:///archives/<site>/<path>/<date>/index.html" > copy.html
```

`--no-sandbox` is for this trial only, not for the service.
