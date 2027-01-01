#!/bin/sh
# SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
# SPDX-License-Identifier: GPL-3.0-or-later
#
# convert.sh <manifest.jsonl> <directory of the old archives> <output directory> [--dry-run]
#
# Needs the image of the service (docker compose build, in singlefile_container).
# The container has no network, and sees the old files read-only.
set -eu
[ $# -ge 3 ] || { sed -n '5s/^# //p' "$0"; exit 1; }
here=$(cd "$(dirname "$0")" && pwd)
manifest=$(realpath "$1")
archives=$(realpath "$2")
mkdir -p "$3"
out=$(realpath "$3")
shift 3
user="$(id -u):$(id -g)"
# Chromium keeps no sandbox for root: the user of the image then.
if [ "$(id -u)" = 0 ]; then
	user=1000:1000
	chown -R "$user" "$out"
fi
exec docker run --rm --network none --read-only --tmpfs /tmp --shm-size 512m --memory 2g \
	--cap-drop ALL --security-opt no-new-privileges \
	--security-opt seccomp="$here/../../singlefile_container/seccomp.json" \
	--user "$user" --env HOME=/tmp --init \
	-v "$manifest:/manifest.jsonl:ro" -v "$archives:/archives:ro" -v "$out:/out" -v "$here:/tool:ro" \
	--entrypoint node "${OWARK_IMAGE:-owark-capture}" /tool/convert.mjs "$@"
