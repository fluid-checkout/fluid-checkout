# shellcheck shell=bash
# Shared helpers. Source from scripts/* ; this file cd's to the docker directory and loads .env.
cd "$(dirname "${BASH_SOURCE[0]}")/.."
set -a
# shellcheck disable=SC1091
. ./.env
set +a

# A normal socket needs no DOCKER_HOST. Some agents only have the daemon on tcp://127.0.0.1:2375.
if [ -z "${DOCKER_HOST:-}" ]; then
	if ! docker info >/dev/null 2>&1; then
		if DOCKER_HOST=tcp://127.0.0.1:2375 docker info >/dev/null 2>&1; then
			DOCKER_HOST=tcp://127.0.0.1:2375
		fi
	fi
fi
export DOCKER_HOST

# macOS tar writes AppleDouble ._* files unless this is set. GNU tar ignores the variable.
export COPYFILE_DISABLE=1

ROOT="$(pwd)"
repo_root="$(cd "$ROOT/../.." && pwd)"
# Shared layout under wp-content/e2e-fc/ (outside this plugin repo). GitHub Actions overrides PLUGINS_SRC.
wp_content_dir="$(cd "$repo_root/../.." && pwd)"
E2E_WORKSPACE="${E2E_WORKSPACE:-$wp_content_dir/e2e-fc}"
PLUGINS_SRC="${PLUGINS_SRC:-$E2E_WORKSPACE/plugins-src}"
PLUGINS_CACHE_DIR="${PLUGINS_CACHE_DIR:-$E2E_WORKSPACE/plugins-cache}"
export E2E_WORKSPACE PLUGINS_SRC PLUGINS_CACHE_DIR

dc() {
	local files=(-f compose.yaml)
	if [ "${E2E_BIND_MOUNTS:-}" = "1" ]; then
		files+=(-f compose.bind.yaml)
	fi
	docker compose --env-file .env "${files[@]}" "$@"
}

wp() { dc run --rm -T cli wp --url="$WP_URL" "$@"; }

# Install a wordpress.org theme zip by slug. wp_http_validate_url rejects some downloads, so wget first.
theme_install() {
	dc run --rm -T --entrypoint sh cli -c "wget -q -O /tmp/t.zip https://downloads.wordpress.org/theme/$1.latest-stable.zip && wp --url=$WP_URL theme install /tmp/t.zip --force"
}

# Install a specific wordpress.org theme version (e.g. storefront 4.6.0).
theme_install_version() {
	local slug="$1" ver="$2"
	dc run --rm -T --entrypoint sh cli -c "wget -q -O /tmp/t.zip https://downloads.wordpress.org/theme/${slug}.${ver}.zip && wp --url=$WP_URL theme install /tmp/t.zip --force"
}
