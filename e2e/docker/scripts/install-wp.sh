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

C="$(dc ps -q wordpress)"
docker exec "$C" mkdir -p /var/www/html/wp-content/mu-plugins
tar -C mu-plugins -cf - . | docker exec -i "$C" tar -C /var/www/html/wp-content/mu-plugins -xf -
docker exec "$C" chown -R www-data:www-data /var/www/html/wp-content/mu-plugins

for theme in "$THEME_ALT" "$THEME_DEFAULT"; do
	wp theme is-installed "$theme" 2>/dev/null || theme_install "$theme"
done
wp theme activate "$THEME_DEFAULT"
wp option update woocommerce_coming_soon no || true
wp core version --extra
