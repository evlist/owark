<!--
SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
SPDX-License-Identifier: GPL-3.0-or-later
-->

# Slice 019: PDF documents

State: proposed.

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

## Open

- **Show or download.** A PDF may hold scripts. The viewers of the browsers
  restrain them, so the risk of showing it from the address of the site is low,
  not nil; sent as an attachment there is none, but it downloads.
- **Thumbnail** of the first page: it needs a PDF renderer in the image, so it
  is left out.
- Other documents than PDF (images, office files).
