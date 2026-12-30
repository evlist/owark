<!--
SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
SPDX-License-Identifier: GPL-3.0-or-later
-->

# Slice 019: PDF documents

State: coded on 2026-12-30, tests pass; not tried on a server.

Depends on: 002, 003, 009.

A link to a PDF fails today: the service only captures pages. The document
itself is the copy to keep.

## Service

- When the answer to the address is a PDF, the archive holds `document.pdf` as
  received (after checking its `%PDF-` signature), in place of `page.html`.
- The same refusals apply: `robots.txt`, the status, `X-Robots-Tag`.
- The same size limit.

## Plugin

- Stored beside the pages, compressed, under the same names.
- Shown by the viewer, to whom may see the copy, as `application/pdf` with
  `X-Content-Type-Options: nosniff`.

## Decided

- (2026-12-30) The document is shown in the browser, not downloaded: a PDF may
  hold scripts, which the viewers of the browsers restrain; the risk is low.
- The document goes through the service, though the plugin could download it:
  the service is isolated from the internal network, and holds the refusals.

## Left

- A thumbnail of the first page needs a PDF renderer in the image.
- Other documents than PDF (images, office files).
