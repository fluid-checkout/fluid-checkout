#!/usr/bin/env bash
# Install WordPress (idempotent), pretty permalinks, Purple (active) and Storefront.
set -euo pipefail
. "$(dirname "$0")/lib.sh"

dc pull -q cli >/dev/null 2>&1 || true
if ! wp core is-installed 2>/dev/null; then
	wp core install \
		--title="Northveld" \
		--admin_user="$WP_ADMIN_USER" \
		--admin_password="$WP_ADMIN_PASSWORD" \
		--admin_email="$WP_ADMIN_EMAIL" \
		--skip-email
fi
wp rewrite structure '/%postname%/' --hard

for theme in "$THEME_ALT" "$THEME_DEFAULT"; do
	wp theme is-installed "$theme" 2>/dev/null || theme_install "$theme"
done
wp theme activate "$THEME_DEFAULT"
wp option update woocommerce_coming_soon no || true
wp core version --extra
