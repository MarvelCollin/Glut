#!/bin/sh
export MSYS_NO_PATHCONV=1
cd "$(dirname "$0")/.."
docker compose run --rm -T wpcli wp "$@"
