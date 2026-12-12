#!/usr/bin/env bash
# Copy Lite and plugins-cache into the named Docker volumes.
# Used when the daemon cannot see this filesystem (bind mounts would be empty).
# On a normal host set E2E_BIND_MOUNTS=1 and skip this script.
#
# Flags: --no-fc (skip Lite)  --no-cache (skip cached plugins)  --force (re-copy cached versions)
set -euo pipefail
. "$(dirname "$0")/lib.sh"

if [ "${E2E_BIND_MOUNTS:-}" = "1" ]; then
	echo "bind mounts are on; nothing to sync"
	exit 0
fi

C="$(dc ps -q wordpress)"
if [ -z "$C" ]; then
	echo "wordpress is not running" >&2
	exit 1
fi

FC=1
CACHE=1
FORCE=0
for arg in "$@"; do
	case "$arg" in
		--no-fc) FC=0 ;;
		--no-cache|--no-wc) CACHE=0 ;;
		--force) FORCE=1 ;;
	esac
done

P=/var/www/html/wp-content/plugins
PC=/var/www/html/wp-content/plugins-cache
EXC=(--exclude=.git --exclude=node_modules --exclude=vendor-dev --exclude=.cursor --exclude=.claude --exclude=e2e/docker/plugins-src --exclude=e2e/docker/plugins-cache --exclude=e2e/docker/wp-root --exclude=e2e/test-results --exclude=e2e/playwright-report --exclude='._*')

if [ "$FC" = 1 ]; then
	real="$(readlink -f "$PLUGINS_SRC/fluid-checkout")"
	docker exec "$C" rm -rf "$P/fluid-checkout"
	docker exec "$C" mkdir -p "$P/fluid-checkout"
	tar -C "$real" "${EXC[@]}" -cf - . | docker exec -i "$C" tar -C "$P/fluid-checkout" -xf -
	echo "synced fluid-checkout"
fi

if [ "$CACHE" = 1 ]; then
	shopt -s nullglob
	for link in "$PLUGINS_SRC"/*; do
		[ -L "$link" ] || continue
		slug="$(basename "$link")"
		target="$(readlink "$link")"
		case "$target" in
			../plugins-cache/*/*) ;;
			*) echo "skip $slug (not a plugins-cache link: $target)"; continue ;;
		esac
		rel="${target#../plugins-cache/}"
		if [ "$FORCE" = 1 ] || ! docker exec "$C" test -d "$PC/$rel"; then
			docker exec "$C" rm -rf "$PC/$rel"
			docker exec "$C" mkdir -p "$PC/$(dirname "$rel")"
			tar --exclude='._*' -C "$PLUGINS_CACHE_DIR" -cf - "$rel" | docker exec -i "$C" tar -C "$PC" -xf -
			echo "cached $rel"
		fi
		docker exec "$C" rm -rf "$P/$slug"
		tar --exclude='._*' -C "$PLUGINS_SRC" -cf - "$slug" | docker exec -i "$C" tar -C "$P" -xf -
		echo "linked plugins/$slug -> $target"
	done
fi

docker exec "$C" chown -R www-data:www-data "$P" "$PC"
docker exec "$C" test -f "$P/fluid-checkout/fluid-checkout.php"
echo "fluid-checkout.php is in the plugins volume"
docker exec "$C" sh -c "[ -L $P/woocommerce ] && echo \"woocommerce: \$(readlink $P/woocommerce)\" || true"
