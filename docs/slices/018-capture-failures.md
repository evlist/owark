<!--
SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
SPDX-License-Identifier: GPL-3.0-or-later
-->

# Slice 018: pages which failed to be captured

State: coded, tests pass; tried on a server on 2026-12-31.

Depends on: 001, 003.

What the first run on a real set of links showed, apart from the dead ones.

| What happened | What the service does now |
|---|---|
| A resource never answers, and the capture passes its time | SingleFile leaves it out after 10 seconds |
| The `load` event never comes | waited for 10 seconds, then the page is taken as it is |
| Trusted Types stop SingleFile | the content security policy of the page is not applied |
| The page moves or reloads while it is read | read again, three times; the last without scrolling |
| Chromium puts a reloaded page back where it was, which reloads it | the position is not restored |

A resource which takes more than 10 seconds is therefore missing from the copy.

## Left

- **Open:** very large images (photographs of 10 to 18 MB shown small) make
  copies over the size limit, or too long to make: reduce them, leave them out,
  or raise the limits.
- One page repeats the same image in dozens of CSS variables, which SingleFile
  does not group: it stays over the limit.

## Tried

On 2026-12-30: a test of the service for each case, failing without the fix; and
the public pages concerned, from a development machine. Not tried on a server.

Later the same day, a page sending hundreds of megabytes of data still took the
service down: what comes is now counted on the way, and the capture fails with
"the page is larger than … bytes".
