#!/bin/bash
# One-shot stand installer. Runs in the `cli` service. Downloads WP core into
# the shared volume, writes wp-config.php, installs the site, activates the
# plugin, and exits 0 so the `wordpress` service can start.
set -euo pipefail

DOCROOT="/var/www/html"
cd "$DOCROOT"

WP_URL="http://localhost:8080"
WP_TITLE="Coming Soon Test Stand"
ADMIN_USER="admin"
ADMIN_PASS="password"
ADMIN_EMAIL="admin@example.test"
PLUGIN_SLUG="wp-coming-soon-by-mudrava"

echo "[setup] waiting for database ..."
for i in $(seq 1 60); do
  if mysqladmin ping --host="${WORDPRESS_DB_HOST}" --user="${WORDPRESS_DB_USER}" --password="${WORDPRESS_DB_PASSWORD}" --silent >/dev/null 2>&1; then
    echo "[setup] database reachable."
    break
  fi
  sleep 1
done

if [ ! -f "${DOCROOT}/wp-includes/version.php" ]; then
  echo "[setup] downloading WordPress core (${WP_VERSION:-latest}) ..."
  wp core download --allow-root --version="${WP_VERSION:-latest}" --locale=en_US
else
  echo "[setup] WordPress core already present."
fi

if [ ! -f "${DOCROOT}/wp-config.php" ]; then
  echo "[setup] creating wp-config.php ..."
  wp core config --allow-root \
    --dbhost="${WORDPRESS_DB_HOST}" \
    --dbname="${WORDPRESS_DB_NAME}" \
    --dbuser="${WORDPRESS_DB_USER}" \
    --dbpass="${WORDPRESS_DB_PASSWORD}" \
    --dbprefix="wp_" \
    --extra-php='define("WP_DEBUG", true); define("WP_DEBUG_LOG", true); define("WP_DEBUG_DISPLAY", false); define("FS_METHOD", "direct"); define("WP_ENVIRONMENT_TYPE", "development");'
else
  echo "[setup] wp-config.php already present."
fi

if wp core is-installed --allow-root >/dev/null 2>&1; then
  echo "[setup] WordPress already installed."
else
  echo "[setup] installing WordPress ..."
  wp core install --allow-root \
    --url="${WP_URL}" \
    --title="${WP_TITLE}" \
    --admin_user="${ADMIN_USER}" \
    --admin_password="${ADMIN_PASS}" \
    --admin_email="${ADMIN_EMAIL}" \
    --skip-email
fi

echo "[setup] activating plugin ${PLUGIN_SLUG} ..."
wp plugin activate "${PLUGIN_SLUG}" --allow-root

echo "[setup] setting pretty permalinks ..."
wp rewrite structure '/%postname%/' --allow-root >/dev/null 2>&1 || true

# Ensure .htaccess exists so pretty permalinks AND the REST API (/wp-json/)
# resolve. `wp rewrite flush --hard` fails on some filesystems, so write it
# directly when missing.
if [ ! -f "${DOCROOT}/.htaccess" ]; then
  echo "[setup] writing .htaccess ..."
  cat > "${DOCROOT}/.htaccess" <<'HTACCESS'
# BEGIN WordPress
<IfModule mod_rewrite.c>
RewriteEngine On
RewriteRule .* - [E=HTTP_AUTHORIZATION:%{HTTP:Authorization}]
RewriteBase /
RewriteRule ^index\.php$ - [L]
RewriteCond %{REQUEST_FILENAME} !-f
RewriteCond %{REQUEST_FILENAME} !-d
RewriteRule . /index.php [L]
</IfModule>
# END WordPress
HTACCESS
  chown www-data:www-data "${DOCROOT}/.htaccess" 2>/dev/null || true
fi

mkdir -p "${DOCROOT}/wp-content/uploads"
chown -R www-data:www-data "${DOCROOT}/wp-content/uploads" 2>/dev/null || true

# Flush rewrite rules so the CPT/page routing is current.
wp eval 'flush_rewrite_rules();' --allow-root >/dev/null 2>&1 || true

echo "[setup] DONE."
echo "[setup] Site:  ${WP_URL}"
echo "[setup] Admin: ${WP_URL}/wp-admin  (user: ${ADMIN_USER} / pass: ${ADMIN_PASS})"