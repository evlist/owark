<!--
SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
SPDX-License-Identifier: GPL-3.0-or-later
-->

# WordPress side

The plugin is in [`owark/`](owark/): the directory to put in `wp-content/plugins/`. It collects the links to archive ([slice 008](../docs/slices/008-wordpress-links.md)), has them captured by the service, stores and shows the copies ([slice 009](../docs/slices/009-wordpress-copies.md)). Refusals are recorded; their page of administration is to come.

- Settings: Settings, owark.
- Existing contents: `wp owark links collect --dry-run`, then without `--dry-run`. It can be run again: nothing should change.
- Capturing is off until checked in the settings. It needs the socket of the service mounted in the container of WordPress (read-only is enough), and the cURL extension of PHP.
- By hand: `wp owark capture run --limit=3`, then `wp owark capture list`, which gives the address of each copy.
- The copies are in `uploads/owark/`. Uninstalling removes the tables and settings, **not the files**, and never the table of the old plugin.

## Development

```bash
composer install && vendor/bin/phpcs      # WordPress coding standards
sh tests/real-wordpress/run.sh            # on a throwaway WordPress, with Docker
```

`composer` run as root needs `COMPOSER_ALLOW_SUPERUSER=1` to install the standards.
