<!--
SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
SPDX-License-Identifier: GPL-3.0-or-later
-->

# Slice 013: cookie banners refused, captures erased

State: **coded on 2026-12-29.** Depends on: 003, 010.

A banner drawn when the page loads stays in the copy, where no script can close it.

## The service refuses the cookies

- [autoconsent](https://github.com/duckduckgo/autoconsent) (MPL-2.0) answers the banners it knows **with a refusal**, as a visitor would, before the page is collected. Never with an acceptance.
- This gets around no protection against robots: a challenge stays a refusal of the capture ([slice 002](002-refusals.md)).
- `meta.json` tells what was done: `consent`, with the banner tool recognised and whether the refusal succeeded.
- A banner no rule knows is recognised by what it says, and refused when it has a button which refuses (autoconsent's heuristic, at its most careful level). Without such a button it stays in the copy.

## One line captured again

Asked on 2026-12-29: a button on each line already tried. It goes before all the rest. The former files are kept; the articles which shared a copy share the new one. The line shows **where the capture arrived** when it differs from the link: a redirection may mean the page is gone.

## The plugin erases the captures

A red button on the page under Tools, confirmed, erases **all** the copies, their files and the history of the attempts. The links and the articles stay: they are captured again.

## Tried (development session, 2026-12-29)

The tests of the container (a banner like CookieScript's) and of the plugin (erasing). A real page with a CookieScript banner, `https://fr.eurovelo.com/ev5`: refused, and gone from the copy; a small button of the banner tool remains. A site with a banner of its own (`viefrancigene.org`): refused by its button. *Not tried:* other banner tools, the new image on a server.
