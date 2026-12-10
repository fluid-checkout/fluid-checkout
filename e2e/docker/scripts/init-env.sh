#!/usr/bin/env bash
# Create .env from .env.example with random passwords. Does not overwrite an existing .env.
set -euo pipefail
cd "$(dirname "$0")/.."
if [ -f .env ]; then
	echo ".env exists"
	exit 0
fi
gen() { python3 -c 'import secrets; print(secrets.token_urlsafe(18))'; }
sed \
	-e "s/^DB_PASSWORD=.*/DB_PASSWORD=$(gen)/" \
	-e "s/^DB_ROOT_PASSWORD=.*/DB_ROOT_PASSWORD=$(gen)/" \
	-e "s/^WP_ADMIN_PASSWORD=.*/WP_ADMIN_PASSWORD=$(gen)/" \
	-e "s/^CUSTOMER_PASSWORD=.*/CUSTOMER_PASSWORD=$(gen)/" \
	.env.example > .env
chmod 600 .env
echo "wrote .env"
