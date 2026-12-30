#!/bin/bash
# Brings up the Coming Soon test stand: db -> installer (cli) -> wordpress.
set -euo pipefail
cd "$(dirname "$0")"

echo "[up] starting db ..."
docker compose up -d db

echo "[up] waiting for db healthy ..."
until [ "$(docker inspect --format '{{.State.Health.Status}}' "$(docker compose ps -q db)")" = "healthy" ]; do
  sleep 1
done
echo "[up] db healthy."

echo "[up] running installer (cli) ..."
docker compose run --rm cli

echo "[up] starting wordpress ..."
docker compose up -d wordpress

echo "[up] waiting for site ..."
for i in $(seq 1 30); do
  code=$(curl -s -o /dev/null -w '%{http_code}' http://localhost:8080/ 2>/dev/null || echo 000)
  if [ "$code" = "200" ] || [ "$code" = "503" ]; then
    echo "[up] site responding (HTTP $code)."
    break
  fi
  sleep 1
done

echo "[up] DONE."
echo "[up] Site:  http://localhost:8080"
echo "[up] Admin: http://localhost:8080/wp-admin  (admin / password)"