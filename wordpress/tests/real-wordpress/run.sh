#!/bin/sh
# SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
# SPDX-License-Identifier: GPL-3.0-or-later
#
# Tries the plugin on a throwaway WordPress, removed at the end.
set -eu
cd "$(dirname "$0")"
trap 'docker compose down -v >/dev/null 2>&1' EXIT
docker compose up -d wordpress >/dev/null 2>&1
wp() { docker compose run --rm -T cli wp "$@"; }
i=0
until wp core version >/dev/null 2>&1 && docker compose run --rm -T cli test -f wp-config.php >/dev/null 2>&1; do
	i=$((i + 1)); [ "$i" -lt 60 ] || exit 1; sleep 2
done
wp core install --url=http://site.test --title=Test --admin_user=admin --admin_password=throwaway --admin_email=admin@example.org --skip-email
wp plugin activate owark
wp eval-file /tests/test.php
# The command, twice.
wp db query 'DELETE FROM wp_owark_citations; DELETE FROM wp_owark_links;'
wp owark links collect --dry-run
wp owark links collect
wp owark links collect
wp plugin deactivate owark
wp plugin uninstall owark --skip-delete
wp eval 'global $wpdb; echo "tables left: ", implode( " ", $wpdb->get_col( "SHOW TABLES LIKE \"%owark%\"" ) ), "\n"; echo "options left: ", (int) $wpdb->get_var( "SELECT COUNT(*) FROM $wpdb->options WHERE option_name LIKE \"owark%\"" ), "\n";'
