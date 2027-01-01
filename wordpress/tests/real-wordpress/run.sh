#!/bin/sh
# SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
# SPDX-License-Identifier: GPL-3.0-or-later
#
# Tries the plugin on a throwaway WordPress, removed at the end.
set -eu
cd "$(dirname "$0")"
trap 'docker compose down -v >/dev/null 2>&1' EXIT
docker build -q -t owark-capture ../../../singlefile_container >/dev/null 2>&1 || docker image inspect owark-capture >/dev/null
docker compose up -d wordpress capture web >/dev/null 2>&1
wp() { docker compose run --rm -T cli wp "$@"; }
i=0
until wp core version >/dev/null 2>&1 && docker compose run --rm -T cli test -f wp-config.php >/dev/null 2>&1; do
	i=$((i + 1)); [ "$i" -lt 60 ] || exit 1; sleep 2
done
wp core install --url=http://site.test --title=Test --admin_user=admin --admin_password=throwaway --admin_email=admin@example.org --skip-email
wp plugin activate owark
wp eval-file /tests/test.php
wp eval-file /tests/capture.php
wp eval-file /tests/checks.php
wp eval-file /tests/certificates.php
# The scheduled task, run by Apache as on a site.
wp eval-file /tests/schedule.php
# Each command leaves the lock of WP-Cron behind: removed without loading WordPress.
wp db query "DELETE FROM wp_options WHERE option_name LIKE '%doing_cron'" >/dev/null
docker compose exec -T wordpress php -r '$s=fsockopen("127.0.0.1",80); fwrite($s,"GET /wp-cron.php HTTP/1.1\r\nHost: site.test\r\nConnection: close\r\n\r\n"); stream_get_contents($s);'
wp eval 'global $wpdb; $r = $wpdb->get_row("SELECT c.* FROM {$wpdb->prefix}owark_captures c JOIN {$wpdb->prefix}owark_links l ON l.id=c.link_id WHERE l.url=\"http://web/big\""); echo $r && "ok" === $r->outcome && $r->uncompressed_size > 8000000 ? "ok   " : "FAIL ", "the scheduled task copies a heavy page from Apache: ", $r ? "$r->outcome $r->size $r->uncompressed_size" : "nothing", "\n";'
# The command, twice.
wp db query 'DELETE FROM wp_owark_citations; DELETE FROM wp_owark_targets; DELETE FROM wp_owark_links;'
wp owark links collect --dry-run
wp owark links collect
wp owark links collect
wp plugin deactivate owark
wp plugin uninstall owark --skip-delete
wp eval 'global $wpdb; echo "tables left: ", implode( " ", $wpdb->get_col( "SHOW TABLES LIKE \"%owark%\"" ) ), "\n"; echo "options left: ", (int) $wpdb->get_var( "SELECT COUNT(*) FROM $wpdb->options WHERE option_name LIKE \"owark%\"" ), "\n";'
