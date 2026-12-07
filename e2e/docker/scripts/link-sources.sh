#!/usr/bin/env bash
# Point plugins-src/fluid-checkout at this Lite checkout.
# A real directory is left as it is (GitHub Actions checks Lite out under that name).
# A symlink is used for the local volume sync, which copies the tree.
# This script does not link Fluid Checkout PRO.
set -euo pipefail
. "$(dirname "$0")/lib.sh"

mkdir -p "$PLUGINS_SRC" "$PLUGINS_CACHE_DIR"

docker_root="$(cd "$(dirname "$0")/.." && pwd)"
lite_default="$(cd "$docker_root/../.." && pwd)"
LITE_DIR="${LITE_DIR:-$lite_default}"

dest="$PLUGINS_SRC/fluid-checkout"
if [ -d "$dest" ] && [ ! -L "$dest" ]; then
	echo "fluid-checkout is a real directory at $dest"
else
	if [ ! -f "$LITE_DIR/fluid-checkout.php" ]; then
		echo "ERROR: Lite checkout not found at $LITE_DIR" >&2
		exit 1
	fi
	ln -sfn "$LITE_DIR" "$dest"
	echo "linked $dest -> $LITE_DIR"
fi

if [ ! -f "$PLUGINS_SRC/fluid-checkout/fluid-checkout.php" ]; then
	echo "ERROR: fluid-checkout.php is missing from $PLUGINS_SRC/fluid-checkout" >&2
	exit 1
fi
echo "Lite layout OK"
