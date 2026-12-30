#!/bin/bash
# wp-cli wrapper against the stand. Usage: ./wp.sh <args...>
# Examples:
#   ./wp.sh plugin list
#   ./wp.sh option get mudrava_coming_soon_options --format=json
#   ./wp.sh eval 'echo "hi";'
#
# Args are passed through as discrete argv (no bash -c string), so multi-line
# eval code with parentheses/quotes works. --allow-root and --path are appended.
set -euo pipefail
cd "$(dirname "$0")"

docker compose run --rm --no-deps --entrypoint wp cli "$@" --allow-root --path=/var/www/html 2>&1 | grep -vE '^(Container|Volume) mudrava-coming-soon-stand' || true