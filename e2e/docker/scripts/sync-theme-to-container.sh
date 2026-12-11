#!/usr/bin/env bash
# Copy one themes-src tree into the WordPress container (non-bind-mount stacks).
set -euo pipefail
. "$(dirname "$0")/lib.sh"

slug="${1:-}"
if [ -z "$slug" ]; then
	exit 0
fi

if [ "${E2E_BIND_MOUNTS:-}" = "1" ]; then
	exit 0
fi

THEMES_SRC="${THEMES_SRC:-$(dirname "$PLUGINS_SRC")/themes-src}"
src="$THEMES_SRC/$slug"
if [ ! -d "$src" ]; then
	exit 0
fi

C="$(dc ps -q wordpress)"
if [ -z "$C" ]; then
	exit 0
fi

dest="/var/www/html/wp-content/themes/$slug"
docker exec "$C" rm -rf "$dest"
docker exec "$C" mkdir -p "$dest"
tar -C "$src" --exclude=node_modules --exclude=.git --exclude='._*' -cf - . | docker exec -i "$C" tar -C "$dest" -xf -
docker exec "$C" chown -R www-data:www-data "$dest"
echo "synced theme $slug into container"