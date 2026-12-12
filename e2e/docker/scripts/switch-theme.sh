#!/usr/bin/env bash
# Switch the active theme, and back to Purple when called with no argument.
#   scripts/switch-theme.sh storefront
#   scripts/switch-theme.sh
#   scripts/switch-theme.sh --list
set -euo pipefail
. "$(dirname "$0")/lib.sh"

if [ "${1:-}" = "--list" ]; then
	wp theme list --fields=name,status,version
	exit 0
fi
slug="${1:-$THEME_DEFAULT}"
if ! wp theme is-installed "$slug" 2>/dev/null; then
	echo "installing theme $slug from wordpress.org"
	theme_install "$slug"
fi
wp theme activate "$slug"
wp cache flush >/dev/null 2>&1 || true
echo "active theme: $(wp theme list --status=active --field=name)"
