#!/bin/bash
# Stops the stand. Use `-v` to also remove volumes (full reset).
set -euo pipefail
cd "$(dirname "$0")"

if [ "${1:-}" = "-v" ]; then
  echo "[down] removing containers AND volumes (full reset) ..."
  docker compose down --volumes --remove-orphans
else
  echo "[down] stopping containers ..."
  docker compose down --remove-orphans
fi
echo "[down] DONE."