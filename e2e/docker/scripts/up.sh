#!/usr/bin/env bash
# Bring the stack up: .env, containers, WordPress, Purple, plugins-cache, Lite, seed.
# Activates WooCommerce and Fluid Checkout Lite. Does not install or activate PRO.
set -euo pipefail
cd "$(dirname "$0")/.."
./scripts/init-env.sh
. scripts/lib.sh
./scripts/link-sources.sh

WC_TARGET="${WC_VERSION:-stable}"
WC_RESOLVED="$(./scripts/resolve-component-version.sh plugin woocommerce "$WC_TARGET")"
echo "WooCommerce e2e version: ${WC_RESOLVED} (requested: ${WC_TARGET})"

if [ ! -L "$PLUGINS_SRC/woocommerce" ] && [ ! -d "$PLUGINS_SRC/woocommerce" ]; then
	./scripts/plugins-cache.sh switch woocommerce "$WC_RESOLVED"
fi

dc up -d
ready=0
for _ in $(seq 1 60); do
	if curl -sf -o /dev/null "http://localhost:${WP_PORT}/wp-login.php"; then
		ready=1
		break
	fi
	sleep 2
done
if [ "$ready" != 1 ]; then
	echo "WordPress did not answer on port ${WP_PORT}" >&2
	dc logs --tail=80 wordpress >&2 || true
	exit 1
fi

./scripts/install-wp.sh
if [ "${E2E_BIND_MOUNTS:-}" != "1" ]; then
	./scripts/sync-plugins.sh
fi

wp plugin activate woocommerce
wp option update woocommerce_coming_soon no || true
wp option update woocommerce_store_pages_only no || true
wp plugin deactivate fluid-checkout-pro 2>/dev/null || true
# The first activation right after a fresh WooCommerce activation can silently do nothing.
wp plugin activate fluid-checkout || true
wp plugin is-active fluid-checkout || {
	echo "Lite not active after the first activation, retrying"
	wp plugin activate fluid-checkout
}
wp plugin is-active fluid-checkout || {
	echo "ERROR: fluid-checkout is not active" >&2
	exit 1
}

./scripts/seed.sh
echo "Active plugins:"
wp plugin list --status=active --fields=name,status,version
echo "Themes:"
wp theme list --fields=name,status,version
