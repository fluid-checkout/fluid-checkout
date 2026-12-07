#!/usr/bin/env bash
# Build Lite from the checkout in PLUGINS_SRC. There is no pre-made zip.
# This repo does not commit package-lock.json, so npm install is used when no lockfile is present.
set -euo pipefail
. "$(dirname "$0")/lib.sh"
mkdir -p logs

install_deps() {
	if [ -f package-lock.json ]; then
		npm ci --no-audit --no-fund
	else
		npm install --no-audit --no-fund
	fi
}

name=fluid-checkout
src="$PLUGINS_SRC/$name"
if [ ! -d "$src" ]; then
	"$ROOT/scripts/link-sources.sh"
fi
if [ ! -d "$src" ]; then
	echo "ERROR: missing $src" >&2
	exit 1
fi
real="$(readlink -f "$src")"
echo "building $name at $real"
if ! (
	cd "$real"
	install_deps
	npx gulp build-prod
) > "logs/build-$name.log" 2>&1; then
	echo "$name build FAILED (see logs/build-$name.log)" >&2
	tail -n 60 "logs/build-$name.log" >&2 || true
	exit 1
fi
echo "$name build OK"
