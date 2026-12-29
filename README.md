<!--
SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
SPDX-License-Identifier: GPL-3.0-or-later
-->

# owark (Open Web Archive)

![owark](logos/owark.png)

**Tired of broken links? Archive yours with the Open Web Archive!**

Keep copies of the web pages a site links to, so that a dead link still has something to show.

This is a rewrite. **The capture command and its service are coded**, with the respect of refusals (network not isolated yet); the WordPress plugin captures, stores and shows the copies, not yet tried on a site. The 2011-2020 WordPress plugin is in the history of this repository (last commit `160a4e7`); do not install it, it is not safe.

| Directory | Content |
|---|---|
| [`singlefile_container/`](singlefile_container/README.md) | The capture container: Chromium and SingleFile, from a URL to a self-contained copy. |
| [`wordpress/`](wordpress/README.md) | The WordPress side: links, queue, storage, display. |
| [`docs/`](docs/IA.md) | Architecture, design decisions and slices of work. |
| `logos/` | The logo. |

## Licence

GPL-3.0-or-later (`LICENSES/`), checked with `reuse lint`.
