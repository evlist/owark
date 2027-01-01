#!/bin/sh
# SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
# SPDX-License-Identifier: GPL-3.0-or-later
#
# The whole migration on made-up old archives and a throwaway WordPress.
set -eu
here=$(cd "$(dirname "$0")" && pwd)
tmp=$(mktemp -d)
chmod 755 "$tmp"
cd "$here/../../wordpress/tests/real-wordpress"
trap 'docker compose down -v >/dev/null 2>&1; rm -rf "$tmp"' EXIT
docker image inspect owark-capture >/dev/null 2>&1 || docker build -q -t owark-capture "$here/../../singlefile_container" >/dev/null

# What wget left, in its odd shapes.
a="$tmp/archives/example.org/wiki/Web_2.0/2011-01-19T20:55:01"
b="$tmp/archives/www.xml.test//2011-01-20T10:00:00"
c="$tmp/archives/example.org/doc.pdf/2012-01-01T00:00:00"
d="$tmp/archives/lists.test/archives/m/msg1.html/2012-02-01T00:00:00"
e="$tmp/archives/lists.test/Caf%25E9/2012-03-01T00:00:00"
f="$tmp/archives/example.org/wiki/Web_2.0/2013-06-01T00:00:00"
mkdir -p "$a" "$b" "$c" "$d" "$e" "$f" "$tmp/out"
printf '<html><head><title>Web 2.0, later</title></head><body>later</body></html>' >"$f/Web_2.0.html"
# Names in Latin-1, beside an index.html which is not the page.
name=$(printf 'Caf\351')
printf '<html><head><title>Caf\351</title><link rel="stylesheet" href="%s.css"></head><body><p class="x">accent</p></body></html>' "$name" >"$e/$name.html"
printf '.x{color:rgb(4,5,6)}' >"$e/$name.css"
printf '<html><body>not the page, and far longer than it: %0500d</body></html>' 0 >"$e/index.html"
printf '<html><head><title>Message</title></head><body>deeper</body></html>' >"$d/msg1.html"
printf '<html><head><title>Web 2.0</title><link rel="stylesheet" href="s.css%%3F1.css"></head><body><p class="x">caf\351</p><a href="other.html">o</a><script>document.body.id="ran"</script></body></html>' >"$a/Web_2.0.html"
cp "$a/Web_2.0.html" "$a/Web_2.0.orig"
touch -d '2009-07-18 04:12' "$a/Web_2.0.orig"
printf '.x{color:rgb(1,2,3)}' >"$a/s.css?1.css"
printf '<html><body>not the page</body></html>' >"$a/index.html"
printf '<html><head><title>XML</title></head><body>home</body></html>' >"$b/index.html"
printf '%%PDF-1.4 made up' >"$c/doc.pdf"

docker compose up -d wordpress web >/dev/null 2>&1
run() { docker compose run --rm -T -v "$here:/import:ro" -v "$tmp:/data:ro" cli "$@"; }
wp() { run wp "$@"; }
i=0
until wp core version >/dev/null 2>&1 && run test -f wp-config.php >/dev/null 2>&1; do
	i=$((i + 1)); [ "$i" -lt 60 ] || exit 1; sleep 2
done
wp core install --url=http://site.test --title=Test --admin_user=admin --admin_password=throwaway --admin_email=admin@example.org --skip-email >/dev/null
wp plugin activate owark >/dev/null
wp db query "CREATE TABLE wp_owark (id int unsigned AUTO_INCREMENT PRIMARY KEY, url text, status varchar(20), arc_date datetime, arc_location text, encoding varchar(10));
INSERT INTO wp_owark (url, status, arc_date, arc_location, encoding) VALUES
('http://example.org/wiki/Web_2.0', '0', '2011-01-19 20:55:01', 'example.org/wiki/Web_2.0/2011-01-19T20:55:01', 'ISO-8859-1'),
('http://www.xml.test/', '8', '2011-01-20 10:00:00', 'www.xml.test//2011-01-20T10:00:00', NULL),
('http://example.org/doc.pdf', '0', '2012-01-01 00:00:00', 'example.org/doc.pdf/2012-01-01T00:00:00', NULL),
('http://gone.test/x', '4', '2012-01-02 00:00:00', 'gone.test/x/2012-01-02T00:00:00', NULL),
('http://lists.test/archives/m/msg1.html', '0', '2012-02-01 00:00:00', 'm/msg1.html/2012-02-01T00:00:00', NULL),
('http://lists.test/Caf%E9', '0', '2012-03-01 00:00:00', 'lists.test/Caf%25E9/2012-03-01T00:00:00', 'ISO-8859-1'),
('http://example.org/wiki/Web_2.0', '0', '2013-06-01 00:00:00', 'example.org/wiki/Web_2.0/2013-06-01T00:00:00', NULL)"
wp post create --post_status=publish --post_title=Old --post_date='2004-01-18 22:00:00' --post_content='<a href="http://example.org/wiki/Web_2.0">a</a> <a href="http://www.xml.test/">b</a>' >/dev/null
wp post create --post_status=publish --post_title=Later --post_date='2013-05-20 10:00:00' --post_content='<a href="http://example.org/wiki/Web_2.0">a</a>' >/dev/null
wp owark import list >"$tmp/manifest.jsonl"
"$here/convert.sh" "$tmp/manifest.jsonl" "$tmp/archives" "$tmp/out" --dry-run
"$here/convert.sh" "$tmp/manifest.jsonl" "$tmp/archives" "$tmp/out"
"$here/convert.sh" "$tmp/manifest.jsonl" "$tmp/archives" "$tmp/out"
wp owark import run /data/out --dry-run
wp owark import run /data/out
wp owark import run /data/out
wp eval-file /import/test.php
