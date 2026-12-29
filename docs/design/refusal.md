<!--
SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
SPDX-License-Identifier: GPL-3.0-or-later
-->

# Respecting a refusal

**Decided** (2026-12-26): anti-robot protections are not got around. When a site forbids archiving, the prohibition is respected. A refusal is a normal result, recorded as such, with everything known about its reason (**decided** 2026-12-29).

*Proposed,* coded in [slice 002](../slices/002-refusals.md): what counts as a refusal.

| Signal | What the tool does |
|---|---|
| `robots.txt` disallows the page | does not request it |
| `noarchive`, in the page or in the `X-Robots-Tag` header | keeps no copy |
| 401, 403 or 429, a recognised verification page | gives up; after a 429 it may retry later, after the delay asked for |

Also: an honest `User-Agent` of its own, with an address that explains it; no disguise as an ordinary browser and no stealth module; requests to one site spaced out.

Limits: no single standard says "do not archive"; a prohibition written only in terms of use is not detected; a CAPTCHA is not always recognised, so a copy may show the verification page.
