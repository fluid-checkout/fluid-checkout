#!/usr/bin/env bash
# Remove containers and volumes, then start again from scratch.
set -euo pipefail
. "$(dirname "$0")/lib.sh"
dc down -v
./scripts/up.sh
