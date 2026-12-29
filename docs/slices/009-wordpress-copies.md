<!--
SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
SPDX-License-Identifier: GPL-3.0-or-later
-->

# Slice 009: the plugin captures, stores and shows the copies

State: **written, to be validated; nothing coded.** Depends on: 008, 004.

## Content

- A scheduled task asks the service for one capture at a time, **compressed**; a frozen or busy service is tried again later.
- **Decided** (2026-12-29): the copies are in `uploads`, so that they follow the site; direct access is refused (`.htaccess`); the plugin serves them with `Content-Security-Policy: sandbox`; they are **stored compressed**, so that a missing `.htaccess` does not show them as HTML.
- *Proposed:* the file is stored under a random name **without a known extension**: a server that knows `.html.gz` could send it as HTML with `Content-Encoding`, which would undo the protection.
- *Proposed:* the plugin asks for the direct address of a test file and warns, and stops capturing, if it is not refused.
- The served copy says where it comes from and its date.
