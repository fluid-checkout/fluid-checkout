#!/usr/bin/env bash
# Resolve plugin/theme version for e2e (prints version to stdout).
#   resolve-component-version.sh plugin woocommerce stable
#   resolve-component-version.sh theme storefront 4.6.0
set -euo pipefail
. "$(dirname "$0")/lib.sh"

type="${1:?type (plugin|theme)}"
slug="${2:?slug}"
version="${3:-stable}"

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
CLI="$STANDARDS_DIR/scripts/e2e-resolve-component-version.js"

if [ ! -f "$CLI" ]; then
	echo "ERROR: $CLI not found" >&2
	exit 1
fi

node "$CLI" "$type" "$slug" "$version"