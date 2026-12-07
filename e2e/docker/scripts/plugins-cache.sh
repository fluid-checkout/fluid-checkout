#!/usr/bin/env bash
# Put a third-party plugin in plugins-cache and point plugins/<slug> at that version.
#
#   scripts/plugins-cache.sh switch woocommerce 11.4.0-beta.1
#
# When fluid-checkout-standards is a sibling of Lite, this delegates to
# scripts/plugins-cache.js (download, symlink, registry). Otherwise it downloads
# the wordpress.org zip, or a public WooCommerce GitHub release for a beta/RC,
# into the same layout:
#   plugins-cache/<slug>/<version>/
#   plugins/<slug> -> ../plugins-cache/<slug>/<version>
#
# Only `switch` is implemented in the fallback. Other commands need the standards CLI.
# Premium plugins are not downloaded.
set -euo pipefail
. "$(dirname "$0")/lib.sh"

mkdir -p "$PLUGINS_SRC" "$PLUGINS_CACHE_DIR" "$ROOT/wp-root/wp-content" "$ROOT/.tmp"
ln -sfn "$PLUGINS_SRC" "$ROOT/wp-root/wp-content/plugins"
ln -sfn "$PLUGINS_CACHE_DIR" "$ROOT/wp-root/wp-content/plugins-cache"

lite_real="$(readlink -f "$PLUGINS_SRC/fluid-checkout" 2>/dev/null || true)"
if [ -z "$lite_real" ]; then
	lite_real="$(cd "$ROOT/../.." && pwd)"
fi
standards_default="$(cd "$(dirname "$lite_real")" && pwd)/fluid-checkout-standards"
STANDARDS_DIR="${STANDARDS_DIR:-$standards_default}"
CLI="$STANDARDS_DIR/scripts/plugins-cache.js"

download_woocommerce_github() {
	local version="$1"
	local zip="$2"
	local url
	url="$(python3 - "$version" <<'PY'
import json, sys, urllib.request
version = sys.argv[1]
api = "https://api.github.com/repos/woocommerce/woocommerce/releases/tags/" + version
req = urllib.request.Request(api, headers={"User-Agent": "fluid-checkout-e2e", "Accept": "application/vnd.github+json"})
with urllib.request.urlopen(req) as response:
    data = json.load(response)
for asset in data.get("assets") or []:
    name = str(asset.get("name") or "").lower()
    if name.endswith(".zip") and "woocommerce" in name:
        print(asset["browser_download_url"])
        raise SystemExit(0)
print("", end="")
PY
)"
	if [ -z "$url" ]; then
		echo "ERROR: no WooCommerce zip asset on GitHub release ${version}" >&2
		return 1
	fi
	echo "Downloading WooCommerce ${version} from GitHub"
	curl -fL --retry 3 --max-time 180 -o "$zip" "$url"
}

fallback_switch() {
	local slug="$1"
	local version="$2"
	local dest="$PLUGINS_CACHE_DIR/$slug/$version"
	local tmp zip

	if ! find "$dest" -maxdepth 1 -name '*.php' -print -quit 2>/dev/null | grep -q .; then
		tmp="$(mktemp -d)"
		zip="$tmp/plugin.zip"
		if [[ "$slug" == "woocommerce" && "$version" =~ -(beta|rc)\.[0-9]+$ ]]; then
			download_woocommerce_github "$version" "$zip"
		elif ! curl -fL --retry 2 --max-time 60 -o "$zip" "https://downloads.wordpress.org/plugin/${slug}.${version}.zip"; then
			rm -f "$zip"
			if [ "$slug" != "woocommerce" ] || ! download_woocommerce_github "$version" "$zip"; then
				echo "ERROR: could not download ${slug}@${version}" >&2
				rm -rf "$tmp"
				exit 1
			fi
		fi
		unzip -q "$zip" -d "$tmp"
		rm -rf "$dest"
		mkdir -p "$(dirname "$dest")"
		if [ ! -d "$tmp/$slug" ]; then
			echo "ERROR: zip for $slug did not contain a $slug/ directory" >&2
			rm -rf "$tmp"
			exit 1
		fi
		mv "$tmp/$slug" "$dest"
		rm -rf "$tmp"
		echo "Installed cache: $dest"
	else
		echo "Cached: ${slug}@${version}"
	fi

	ln -sfn "../plugins-cache/$slug/$version" "$PLUGINS_SRC/$slug"
	echo "linked plugins/$slug -> ../plugins-cache/$slug/$version"
}

if [ -f "$CLI" ]; then
	# TMPDIR on the same filesystem as plugins-cache: the CLI renames from its temp dir.
	TMPDIR="$ROOT/.tmp" node "$CLI" "$@" --wp-root="$ROOT/wp-root" --no-prompt
else
	echo "standards CLI not found ($CLI). Using the zip fallback."
	if [ "${1:-}" != "switch" ] || [ -z "${2:-}" ] || [ -z "${3:-}" ]; then
		echo "ERROR: without the standards CLI only 'switch <slug> <version>' is supported" >&2
		exit 1
	fi
	fallback_switch "$2" "$3"
fi

case "${1:-}" in
	switch|restore|update|update-all|update-prerelease|migrate)
		if [ "${E2E_BIND_MOUNTS:-}" != "1" ] && dc ps -q wordpress 2>/dev/null | grep -q .; then
			"$ROOT/scripts/sync-plugins.sh" --no-fc
		fi
		;;
esac
