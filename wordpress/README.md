<!--
SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
SPDX-License-Identifier: GPL-3.0-or-later
-->

# WordPress side

The plugin is in [`owark/`](owark/): the directory to put in `wp-content/plugins/`. **This version only collects the links to archive** ([slice 008](../docs/slices/008-wordpress-links.md)); it captures nothing yet.

- Settings: Settings, owark.
- Existing contents: `wp owark links collect --dry-run`, then without `--dry-run`. It can be run again: nothing should change.
- Uninstalling removes its tables and settings, never the table of the old plugin.

## Development

```bash
composer install && vendor/bin/phpcs      # WordPress coding standards
sh tests/real-wordpress/run.sh            # on a throwaway WordPress, with Docker
```

`composer` run as root needs `COMPOSER_ALLOW_SUPERUSER=1` to install the standards.
