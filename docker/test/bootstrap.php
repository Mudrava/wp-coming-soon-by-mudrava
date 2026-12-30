<?php
/**
 * PHPUnit bootstrap for the Coming Soon plugin test suite.
 *
 * Loads the real WordPress test framework (wordpress-tests-lib) against the
 * wordpress_test database, then loads the plugin's classes from the mounted
 * repository so tests exercise the real code under audit.
 *
 * @package Mudrava\ComingSoon
 */

declare(strict_types=1);

$tests_dir = getenv('WP_TESTS_DIR') ?: '/test/wp/wordpress-tests-lib';
$core_dir  = getenv('WP_CORE_DIR') ?: '/test/wp/wordpress';

if (!is_dir($tests_dir) || !file_exists($tests_dir . '/includes/bootstrap.php')) {
    fwrite(STDERR, "WordPress test library not found at {$tests_dir}\n");
    exit(1);
}
if (!file_exists($core_dir . '/wp-settings.php')) {
    fwrite(STDERR, "WordPress core not found at {$core_dir}\n");
    exit(1);
}

/*
 * Generate wp-tests-config.php (the WP test bootstrap requires it). Always
 * (re)written so template fixes propagate even if a stale config exists in the
 * volume. WP_TESTS_CONFIG_FILE_PATH makes the bootstrap find it unambiguously.
 */
$config_file = $tests_dir . '/wp-tests-config.php';
{
    $db_host     = getenv('DB_HOST') ?: 'db';
    $db_user     = getenv('DB_USER') ?: 'wp';
    $db_password = getenv('DB_PASSWORD') ?: 'wp';
    $db_name     = getenv('DB_NAME') ?: 'wordpress_test';

    $core_abs = rtrim($core_dir, '/') . '/';

    $contents = <<<PHP
<?php
define( 'ABSPATH', '{$core_abs}' );
define( 'WP_TESTS_DOMAIN', 'localhost' );
define( 'WP_TESTS_EMAIL', 'admin@example.org' );
define( 'WP_TESTS_TITLE', 'Coming Soon Tests' );
define( 'WP_PHP_BINARY', 'php' );
define( 'WPLANG', '' );
define( 'DB_NAME', '{$db_name}' );
define( 'DB_USER', '{$db_user}' );
define( 'DB_PASSWORD', '{$db_password}' );
define( 'DB_HOST', '{$db_host}' );
define( 'DB_CHARSET', 'utf8mb4' );
define( 'DB_COLLATE', '' );
\$table_prefix = 'wptests_';
define( 'WP_DEBUG', false );
PHP;

    file_put_contents($config_file, $contents);
}

define('WP_TESTS_CONFIG_FILE_PATH', $config_file);

/* Load the WordPress test framework (defines ABSPATH, WP_UnitTestCase, etc.). */
require_once $tests_dir . '/includes/bootstrap.php';

/*
 * Load the plugin classes from the mounted repository. The main plugin file is
 * not loaded (it registers hooks/side effects); we load only the class files so
 * tests can instantiate them directly. Constants the classes expect are defined
 * first.
 */
$plugin_dir = getenv('PLUGIN_DIR') ?: '/test/plugin';

if (is_dir($plugin_dir . '/includes')) {
    if (!defined('MUDRAVA_COMING_SOON_PATH')) {
        define('MUDRAVA_COMING_SOON_PATH', rtrim($plugin_dir, '/') . '/');
    }
    if (!defined('MUDRAVA_COMING_SOON_URL')) {
        define('MUDRAVA_COMING_SOON_URL', 'http://localhost:8080/wp-content/plugins/' . basename($plugin_dir) . '/');
    }
    if (!defined('MUDRAVA_COMING_SOON_VERSION')) {
        define('MUDRAVA_COMING_SOON_VERSION', '1.1.0');
    }
    if (!defined('MUDRAVA_COMING_SOON_FILE')) {
        define('MUDRAVA_COMING_SOON_FILE', $plugin_dir . '/' . basename($plugin_dir) . '.php');
    }

    foreach (glob($plugin_dir . '/includes/class-*.php') as $class_file) {
        require_once $class_file;
    }
}