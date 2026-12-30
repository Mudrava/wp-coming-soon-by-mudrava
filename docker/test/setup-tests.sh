#!/bin/bash
# Downloads WordPress core + the matching WordPress test library into /test/wp
# so the PHPUnit bootstrap can load the real WP test framework.
set -euo pipefail

WP_VERSION="${WP_VERSION:-6.7.2}"
WP_DIR="/test/wp"

mkdir -p "${WP_DIR}"

# --- WordPress core -------------------------------------------------------
if [ ! -f "${WP_DIR}/wordpress/wp-includes/version.php" ]; then
  echo "[setup-tests] downloading WordPress core ${WP_VERSION} ..."
  curl -fsSL "https://wordpress.org/wordpress-${WP_VERSION}.zip" -o /tmp/wp.zip
  # The zip contains a top-level wordpress/ folder; extract inside WP_DIR.
  ( cd "${WP_DIR}" && unzip -q -o /tmp/wp.zip )
  rm -f /tmp/wp.zip
else
  echo "[setup-tests] WordPress core already present."
fi

# --- WordPress test library (tests/phpunit) --------------------------------
# Ships with wordpress-develop, not the core zip. Clone the branch matching the
# minor version so the test framework matches the core.
TESTS_DIR="${WP_DIR}/wordpress-tests-lib"
if [ ! -f "${TESTS_DIR}/includes/bootstrap.php" ]; then
  echo "[setup-tests] downloading WordPress test library for ${WP_VERSION} ..."
  DEV_TAG="$(echo "${WP_VERSION}" | cut -d. -f1,2)"   # e.g. 6.7
  rm -rf /tmp/wp-dev
  if ! git clone --depth 1 --branch "${DEV_TAG}" https://github.com/WordPress/wordpress-develop.git /tmp/wp-dev 2>/dev/null; then
    echo "[setup-tests] branch ${DEV_TAG} not found; falling back to default branch."
    git clone --depth 1 https://github.com/WordPress/wordpress-develop.git /tmp/wp-dev
  fi
  mkdir -p "${TESTS_DIR}"
  cp -r /tmp/wp-dev/tests/phpunit/includes "${TESTS_DIR}/includes"
  cp -r /tmp/wp-dev/tests/phpunit/data "${TESTS_DIR}/data"
  rm -rf /tmp/wp-dev
else
  echo "[setup-tests] test library already present."
fi

echo "[setup-tests] DONE. core=${WP_DIR}/wordpress tests=${TESTS_DIR}"