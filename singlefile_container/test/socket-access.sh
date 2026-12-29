#!/bin/sh
# SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
# SPDX-License-Identifier: GPL-3.0-or-later
#
# Run from singlefile_container/ on the host: who can call the service through
# the volume, mounted read-only as a caller would.
set -eu
project=owark-access-check
# Without the files of a server, whose volume would be removed at the end.
compose="docker compose -f compose.yaml -p $project"
trap '$compose down -v >/dev/null 2>&1' EXIT
$compose up -d --wait service >/dev/null 2>&1 || { $compose logs service; exit 1; }

health() {
	docker run --rm --network none --user "$1" -v "${project}_socket:/run/owark:ro" \
		--entrypoint node owark-capture /app/src/cli.mjs health
}

echo "www-data (33:33), must answer:"
health 33:33
echo "nobody (65534:65534), must be denied:"
if health 65534:65534; then
	echo "FAILED: nobody could call the service"
	exit 1
fi
echo "OK"
