#!/usr/bin/env bash
# Resolve plugin/theme version for e2e (prints version to stdout).
#   resolve-component-version.sh plugin woocommerce stable
#   resolve-component-version.sh theme storefront 4.6.0
#
# Uses fluid-checkout-standards/scripts/e2e-resolve-component-version.js when present.
# Without standards (e.g. GitHub Actions), stable resolves via the WordPress.org API.
set -euo pipefail
. "$(dirname "$0")/lib.sh"

type="${1:?type (plugin|theme)}"
slug="${2:?slug}"
version="${3:-stable}"

if [ "$version" != "stable" ]; then
	printf '%s' "$version"
	exit 0
fi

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

if [ -f "$CLI" ]; then
	node "$CLI" "$type" "$slug" "$version"
	exit 0
fi

wporg_resolve_stable() {
	python3 - "$type" "$slug" <<'PY'
import json
import sys
import urllib.parse
import urllib.request

kind, slug = sys.argv[1], sys.argv[2]
if kind == "plugin":
    base = "https://api.wordpress.org/plugins/info/1.2/"
    request = {"slug": slug}
elif kind == "theme":
    base = "https://api.wordpress.org/themes/info/1.2/"
    request = {"slug": slug}
else:
    print(f"Unknown type {kind}", file=sys.stderr)
    sys.exit(1)

query = urllib.parse.urlencode({"action": f"{kind}_information", "request": json.dumps(request)})
url = f"{base}?{query}"
req = urllib.request.Request(url, headers={"User-Agent": "fluid-checkout-e2e"})
with urllib.request.urlopen(req, timeout=60) as resp:
    data = json.load(resp)
version = data.get("version")
if not version:
    print(f"Could not resolve latest stable {kind} version for {slug}", file=sys.stderr)
    sys.exit(1)
print(version, end="")
PY
}

wporg_resolve_stable