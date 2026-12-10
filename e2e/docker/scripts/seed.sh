#!/usr/bin/env bash
# Seed the Northveld catalog. Idempotent.
set -euo pipefail
. "$(dirname "$0")/lib.sh"

C="$(dc ps -q wordpress)"
docker exec "$C" mkdir -p /var/www/html/fc-e2e-seed
tar --exclude='._*' -C seed -cf - seed.php | docker exec -i "$C" tar -C /var/www/html/fc-e2e-seed -xf -
dc run --rm -T -e CUSTOMER_PASSWORD="$CUSTOMER_PASSWORD" cli wp --url="$WP_URL" eval-file /var/www/html/fc-e2e-seed/seed.php
docker exec "$C" rm -rf /var/www/html/fc-e2e-seed
wp rewrite flush --hard
