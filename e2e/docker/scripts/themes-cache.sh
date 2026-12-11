#!/usr/bin/env bash
# Theme cache + symlink under the e2e wp-root (delegates to standards themes-cache.js).
#
#   scripts/themes-cache.sh switch storefront 4.6.0
set -euo pipefail
. "$(dirname "$0")/lib.sh"

mkdir -p "$ROOT/wp-root/wp-content"
THEMES_SRC="${THEMES_SRC:-$(dirname "$PLUGINS_SRC")/themes-src}"
THEMES_CACHE_DIR="${THEMES_CACHE_DIR:-$(dirname "$PLUGINS_CACHE_DIR")/themes-cache}"
mkdir -p "$THEMES_SRC" "$THEMES_CACHE_DIR"
ln -sfn "$THEMES_SRC" "$ROOT/wp-root/wp-content/themes"
ln -sfn "$THEMES_CACHE_DIR" "$ROOT/wp-root/wp-content/themes-cache"

lite_real="$(readlink -f "$PLUGINS_SRC/fluid-checkout" 2>/dev/null || true)"
pro_real="$(readlink -f "$PLUGINS_SRC/fluid-checkout-pro" 2>/dev/null || true)"
if [ -n "$lite_real" ]; then
	standards_default="$(cd "$(dirname "$lite_real")" && pwd)/fluid-checkout-standards"
elif [ -n "$pro_real" ]; then
	standards_default="$(cd "$(dirname "$pro_real")" && pwd)/fluid-checkout-standards"
else
	standards_default="$(cd "$ROOT/../.." && pwd)/fluid-checkout-standards"
fi
STANDARDS_DIR="${STANDARDS_DIR:-$standards_default}"
CLI="$STANDARDS_DIR/scripts/themes-cache.js"

if [ ! -f "$CLI" ]; then
	echo "ERROR: themes-cache CLI not found ($CLI)" >&2
	exit 1
fi

TMPDIR="$ROOT/.tmp" node "$CLI" "$@" --wp-root="$ROOT/wp-root" --no-prompt

case "${1:-}" in
	switch|restore|update|update-all|migrate)
		if [ "${E2E_BIND_MOUNTS:-}" = "1" ]; then
			:
		elif dc ps -q wordpress 2>/dev/null | grep -q .; then
			"$ROOT/scripts/sync-theme-to-container.sh" "${2:-}" 2>/dev/null || true
		fi
		;;
esac