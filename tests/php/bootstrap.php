<?php
/**
 * PHPUnit bootstrap: WP + WooCommerce integration tests (same setup as datalayer-for-woocommerce).
 *
 * Runs via `npm run test:php` (`wp-env run tests-cli ... vendor/bin/phpunit`): wp-env sets WP_TESTS_DIR
 * to its own WP core + WP test library and an isolated test database, recreated on every run.
 * The dev site and its database are never touched. Falls back to the composer wp-phpunit package.
 *
 * @package 'arraycodes-order-notifications-woocommerce'
 */

define( 'WP_TESTS_PHPUNIT_POLYFILLS_PATH', dirname( __DIR__, 2 ) . '/vendor/yoast/phpunit-polyfills' );

$_tests_dir = getenv( 'WP_TESTS_DIR' );
if ( ! $_tests_dir ) {
	$_tests_dir = dirname( __DIR__, 2 ) . '/vendor/wp-phpunit/wp-phpunit';
}

require_once $_tests_dir . '/includes/functions.php';

/**
 * Force-activate WooCommerce and this plugin before WordPress finishes loading (the test database
 * has no `active_plugins`). The plugin's own tables are created by TableManager on plugins_loaded.
 */
function _aon_manually_load_plugins() {
	require WP_PLUGIN_DIR . '/woocommerce/woocommerce.php';
	require WP_PLUGIN_DIR . '/arraycodes-order-notifications-woocommerce/arraycodes-order-notifications-woocommerce.php';
}
tests_add_filter( 'muplugins_loaded', '_aon_manually_load_plugins' );

/**
 * Declares both plugins as active: Init only registers the plugin hooks (REST routes, webhook, crons)
 * when WooCommerce is in active_plugins. WordPress then skips them in its own loading (include_once).
 */
function _aon_active_plugins() {
	return array( 'woocommerce/woocommerce.php', 'arraycodes-order-notifications-woocommerce/arraycodes-order-notifications-woocommerce.php' );
}
tests_add_filter( 'pre_option_active_plugins', '_aon_active_plugins' );

/**
 * Installs the WooCommerce tables once, before the tests (orders, coupons, HPOS).
 */
function _aon_install_woocommerce() {
	WC_Install::install();
}
tests_add_filter( 'setup_theme', '_aon_install_woocommerce' );

/**
 * Creates the plugin tables like the activation hook does. TableManager has no migration to run on
 * plugins_loaded: it only records the schema version, and the tables come from install_table().
 */
function _aon_install_plugin_tables() {
	global $wpdb;
	// Tables of a previous run: start from scratch (dbDelta would try to alter them).
	$wpdb->query( 'SET FOREIGN_KEY_CHECKS = 0' );
	foreach ( array( 'messages', 'conversations', 'users' ) as $table ) {
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}notifications_with_whatsapp_{$table}" ); // phpcs:ignore WordPress.DB.PreparedSQL
	}
	$wpdb->query( 'SET FOREIGN_KEY_CHECKS = 1' );
	delete_option( 'notifications_with_whatsapp_table_message_installed_version' );
	\ArraycodesOrderNotifications\Database\TableManager::install_table();
}
tests_add_filter( 'setup_theme', '_aon_install_plugin_tables', 20 );

require $_tests_dir . '/includes/bootstrap.php';

require_once __DIR__ . '/TestCase.php';
