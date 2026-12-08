#!/bin/sh
set -e
export MSYS_NO_PATHCONV=1
cd "$(dirname "$0")/.."
set -a; . ./.env; set +a
docker compose up -d --build
docker compose run --rm -T -e WP_URL -e WP_ADMIN_USER -e WP_ADMIN_PASSWORD -e WP_ADMIN_EMAIL wpcli sh /scripts/install.sh
