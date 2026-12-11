#!/usr/bin/env bash
# Switch the active theme, and back to Purple when called with no argument.
#   scripts/switch-theme.sh storefront
#   scripts/switch-theme.sh storefront 4.6.0
#   scripts/switch-theme.sh shoptimizer@3.9.0
#   scripts/switch-theme.sh --list
set -euo pipefail
. "$(dirname "$0")/lib.sh"

if [ "${1:-}" = "--list" ]; then
	wp theme list --fields=name,status,version
	exit 0
fi

slug_arg="${1:-$THEME_DEFAULT}"
version=""

if [[ "$slug_arg" == *@* ]]; then
	slug="${slug_arg%%@*}"
	version="${slug_arg#*@}"
else
	slug="$slug_arg"
	version="${2:-}"
fi

if [ -n "$version" ] && [ "$version" = "stable" ]; then
	version="$(./scripts/resolve-component-version.sh theme "$slug" stable)"
fi

if [ -n "$version" ]; then
	if src="$(resolve_theme_source "$slug" 2>/dev/null)"; then
		theme_copy_into_container "$src" "$slug"
	elif ./scripts/themes-cache.sh switch "$slug" "$version" 2>/dev/null; then
		./scripts/sync-theme-to-container.sh "$slug" || true
	else
		theme_install_version "$slug" "$version"
	fi
elif ! wp theme is-installed "$slug" 2>/dev/null; then
	echo "installing theme $slug from wordpress.org (latest stable)"
	theme_install "$slug"
fi

wp theme activate "$slug"
wp cache flush >/dev/null 2>&1 || true
echo "active theme: $(wp theme list --status=active --field=name) ($(wp theme list --status=active --field=version))"