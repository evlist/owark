<!--
SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
SPDX-License-Identifier: GPL-3.0-or-later
-->

# Slice 017: thumbnails

State: coded on 2026-12-30.

Depends on: 003, 014.

A small image of each captured page, to check the copies at a glance: an error
page, a banner left, a redirection to the home page.

## Service

- `thumbnail: true` in a request (`--thumbnail` for the commands) adds
  `thumb.jpg` to the archive: the top of the page, after the cookie banner was
  refused, 320 pixels wide, JPEG. It is taken once back from going down the page,
  and after a second: taken on arriving, the veil of a banner still fading
  darkened or emptied it. Chromium scales it: no
  library is added.
- A thumbnail which cannot be made does not fail the capture.

## Plugin

- The thumbnail is a plain file, `uploads/owark-thumbs/<name of the copy>.jpg`,
  erased with the copies. **Decided** (2026-12-30): it is not protected; the
  pages are public and it is not worth code. Who knows or guesses the address
  of the file sees it.
- A column "Preview" in the table, which the screen options can hide.
- A service which does not know the field yet is asked again without it, so
  that the plugin and the container can be updated in any order.

## Not in this slice

The copies made before have no thumbnail. "Capture again" gives them one, with
the page as it is now. Making it from the stored copy would be another process.

## Tried

On 2026-12-30: the tests of the service and of the plugin; on a throwaway
WordPress, the column in a browser; one
thumbnail of a public page (10 KB). Not tried on a server or a real site.
