<!--
SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
SPDX-License-Identifier: GPL-3.0-or-later
-->

# The robots of owark

owark (the Open Web Archive) helps a website keep its links alive. A site which
runs it sends two robots to the pages **its own content links to**, and nowhere
else: it does not crawl.

| | `owark-archiver` | `owark-link-checker` |
|---|---|---|
| Purpose | keeps a private copy of a page a site links to, for the day it disappears | finds the links which no longer answer |
| Reads | the page as a browser shows it, with its images and styles | the headers, else the beginning of the page; nothing is kept |
| Run by | a Chromium, in a container | the WordPress plugin, in PHP |
| How often | once for each article which links to the page, again when asked | by default once a month, once a week while it fails |
| User agent | `owark-archiver/<version> (+…/USER_AGENTS.md)` | that of a Chromium, followed by `owark-link-checker/<version> (+…/USER_AGENTS.md)` |

## Keeping them away

Both respect `robots.txt`. Each obeys the rules written for its own name, else
those for `owark`, else those for `*`:

```
User-agent: owark-archiver
Disallow: /

User-agent: owark
Disallow: /private/
```

The archiver also keeps no copy of a page marked `noarchive` (in the
`X-Robots-Tag` header or a `robots` meta, for all robots, `owark-archiver` or
`owark`), nor of one answering 401, 403 or 429. It never works around the
protections against robots.

## About the copies

The copies are made for the site which links to the page. Unless that site
chooses to show them to its readers, only its administrators see them. A copy
shown says where it comes from and when it was made, is kept out of the search
engines and runs no script. To have one withdrawn, ask the site which shows it.

## Contact

Open an issue on <https://github.com/evlist/owark/issues>. The sites running
owark are not run by its authors: the site which links to you is the one which
sends the requests.
