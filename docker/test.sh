#!/bin/bash
# Runs the PHPUnit integration suite inside the Docker test runner.
# Usage:
#   ./test.sh              # run all tests
#   ./test.sh --filter SettingsTest   # run a subset
set -euo pipefail
cd "$(dirname "$0")"

echo "[test] ensuring db + test library are ready ..."
docker compose up -d db
until [ "$(docker inspect --format '{{.State.Health.Status}}' "$(docker compose ps -q db)")" = "healthy" ]; do
  sleep 1
done

echo "[test] building/using test runner image ..."
docker compose --profile test build tests

echo "[test] running phpunit ..."
docker compose --profile test run --rm tests vendor/bin/phpunit "$@"