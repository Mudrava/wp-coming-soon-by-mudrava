#!/bin/bash
# Runs as root during first mariadb init. Creates the test database and grants
# the wp user access to it (the image only auto-grants on MARIADB_DATABASE).
set -euo pipefail

mysql_root_user="root"
mysql_root_pass="${MARIADB_ROOT_PASSWORD:-root}"

mysql --user="${mysql_root_user}" --password="${mysql_root_pass}" <<SQL
CREATE DATABASE IF NOT EXISTS wordpress_test;
GRANT ALL PRIVILEGES ON wordpress_test.* TO 'wp'@'%';
FLUSH PRIVILEGES;
SQL

echo "[db-init] wordpress_test database ready."