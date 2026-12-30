<!--
SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
SPDX-License-Identifier: GPL-3.0-or-later
-->

# WordPress side

The plugin is in [`owark/`](owark/): the directory to put in `wp-content/plugins/`. It collects the links to archive ([slice 008](../docs/slices/008-wordpress-links.md)), has them captured by the service, stores and shows the copies ([slice 009](../docs/slices/009-wordpress-copies.md)). **Tools > owark** shows the links collected and what came of each capture ([slice 010](../docs/slices/010-wordpress-administration.md)). **Tools > owark queue** shows what is being captured, what comes next and what is to be tried again, and lets a line go first or leave the queue ([slice 016](../docs/slices/016-the-queue.md)). The table shows a thumbnail of each page captured since [slice 017](../docs/slices/017-thumbnails.md). Readers do not see the copies yet. A line already tried can be captured again, and shows where the capture arrived after a redirection. Its red button erases all the copies, which are then captured again.

- Settings: Settings, owark.
- Existing contents: `wp owark links collect --dry-run`, then without `--dry-run`. It can be run again: nothing should change.
- Capturing is off until checked in the settings. It needs the socket of the service mounted in the container of WordPress (read-only is enough), and the cURL extension of PHP.
- With a system cron every minute, captures follow each other: each run goes on for five minutes, and only one runs at a time.
- A link is copied once for each article citing it, when the article is published or changed. For the contents which existed before, use the button of the Tools page (or `wp owark links collect`): one copy then serves all the articles.
- By hand: `wp owark capture run --limit=3`, then `wp owark capture list`, which gives the address of each copy.
- The copies are in `uploads/owark/`. Uninstalling removes the tables and settings, **not the files**, and never the table of the old plugin.

## Development

```bash
composer install && vendor/bin/phpcs      # WordPress coding standards
sh tests/real-wordpress/run.sh            # on a throwaway WordPress, with Docker
```

`composer` run as root needs `COMPOSER_ALLOW_SUPERUSER=1` to install the standards.
