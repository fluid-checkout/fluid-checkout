#!/usr/bin/env bash
# Run the Playwright suite against the stack in .env.
set -euo pipefail
. "$(dirname "$0")/lib.sh"

e2e_dir="$(cd "$ROOT/.." && pwd)"
cd "$e2e_dir"
if [ ! -d node_modules/@playwright/test ]; then
	npm install --no-audit --no-fund
fi
if [ "${PLAYWRIGHT_CHANNEL:-}" = "" ]; then
	npx playwright install chromium
fi
WP_URL="$WP_URL" npx playwright test "$@"
