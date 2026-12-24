<?php
/**
 * TableManager
 *
 * @version 1.0.1
 * @package 'arraycodes-order-notifications-woocommerce'
 */

namespace ArraycodesOrderNotifications\Database;

use ArraycodesOrderNotifications\Database\Migrations\Migration_2_0;
use ArraycodesOrderNotifications\Database\Migrations\Migration_2_1;
use ArraycodesOrderNotifications\Database\Migrations\Migration_2_2;
use ArraycodesOrderNotifications\Database\Migrations\Migration_2_3;
use ArraycodesOrderNotifications\Database\Migrations\Migration_2_4;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class TableManager
 */
final class TableManager {

	/**
	 * Instance of this class.
	 *
	 * @var self|null Instance of the class.
	 */
	protected static $instance = null;

	/**
	 * Table Name return.
	 *
	 * @var string
	 */
	protected static $current_version = '2.4';

	/**
	 * Set after a failed migration, to wait before the next attempt.
	 */
	const RETRY_TRANSIENT = 'notifications_with_whatsapp_migration_retry';

	/**
	 * Init constructor.
	 */
	private function __construct() {
		add_action( 'plugins_loaded', array( $this, 'update_database_check') );
	}

	/**
	 * Return an instance of this class.
	 *
	 * @return self
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 *  Table Install
	 */
	public static function install_table() {
		global $wpdb;
		$current_version = self::$current_version;

		$table_notifications_with_whatsapp_users         = $wpdb->prefix . 'notifications_with_whatsapp_users';
		$table_notifications_with_whatsapp_messages      = $wpdb->prefix . 'notifications_with_whatsapp_messages';
		$table_notifications_with_whatsapp_conversations = $wpdb->prefix . 'notifications_with_whatsapp_conversations';
		$charset_collate                                 = $wpdb->get_charset_collate();

		if ( ! get_option( 'notifications_with_whatsapp_table_message_installed_version' ) ) {
			$is_new_install = ! self::table_exists( $table_notifications_with_whatsapp_users );
			$success        = true;

			/**
			 * TABLE USERS
			 */
			$sql = "CREATE TABLE $table_notifications_with_whatsapp_users (
						id bigint PRIMARY KEY AUTO_INCREMENT,
						user_id BIGINT NOT NULL UNIQUE,
						wa_id BIGINT NOT NULL UNIQUE,
						name varchar(100) NULL,
						INDEX (wa_id)
					) $charset_collate;";
			$success = self::create_table( $table_notifications_with_whatsapp_users, $sql ) && $success;

			/**
			 * TABLE CONVERSATIONS
			 */
			$sql = "CREATE TABLE $table_notifications_with_whatsapp_conversations (
						conversation_id bigint PRIMARY KEY AUTO_INCREMENT,
						user_wa_id BIGINT NOT NULL,
						started_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
						FOREIGN KEY (user_wa_id) REFERENCES $table_notifications_with_whatsapp_users(wa_id)
					) $charset_collate;";
			$success = self::create_table( $table_notifications_with_whatsapp_conversations, $sql ) && $success;

			/**
			 * TABLE MESSAGES
			 */
			$sql = "CREATE TABLE $table_notifications_with_whatsapp_messages (
						id bigint PRIMARY KEY AUTO_INCREMENT,
						message_id varchar(255) NULL,
						conversation_id bigint NOT NULL,
						wa_id BIGINT NOT NULL,
						message longtext NOT NULL,
						message_type VARCHAR(50) NULL DEFAULT 'text',
						reaction VARCHAR(10) NULL DEFAULT NULL,
						sender_type ENUM('user', 'system') NOT NULL,
						status INT DEFAULT '0',
						date_time DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
						related_message_id bigint DEFAULT NULL,
						FOREIGN KEY (conversation_id) REFERENCES $table_notifications_with_whatsapp_conversations(conversation_id),
						FOREIGN KEY (wa_id) REFERENCES $table_notifications_with_whatsapp_users(wa_id),
						FOREIGN KEY (related_message_id) REFERENCES $table_notifications_with_whatsapp_messages(id),
						INDEX (conversation_id),
						INDEX (date_time)
					) $charset_collate;";
			$success = self::create_table( $table_notifications_with_whatsapp_messages, $sql ) && $success;

			// Tables from an older version keep the version unset, so the migrations bring them up to date.
			if ( $is_new_install && $success ) {
				add_option( 'notifications_with_whatsapp_table_message_installed_version', $current_version );
			}
		}

	}

	/**
	 * Creates a table when it does not exist yet.
	 *
	 * Existing tables are never sent to dbDelta: it cannot compare unnamed indexes or foreign keys and
	 * would run invalid ALTER TABLE queries. Changes to an existing table need their own migration.
	 *
	 * @param string $table Table name.
	 * @param string $sql   CREATE TABLE query.
	 * @return bool Whether the table exists afterwards.
	 */
	public static function create_table( string $table, string $sql ): bool {
		if ( self::table_exists( $table ) ) {
			return true;
		}
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql );

		return self::table_exists( $table );
	}

	/**
	 * Checks if a table exists.
	 *
	 * @param string $table Table name.
	 */
	private static function table_exists( string $table ): bool {
		global $wpdb;

		return null !== $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
	}

	/**
	 *  Table Update Check
	 */
	public function update_database_check() {
		$installed_version = get_option('notifications_with_whatsapp_table_message_installed_version', '0.0');
		if ( ! version_compare( $installed_version, self::$current_version, '<' ) || get_transient( self::RETRY_TRANSIENT ) ) {
			return;
		}
		if ( ! $this->run_migrations( $installed_version ) ) {
			// A failing migration is retried later, not on every page load.
			set_transient( self::RETRY_TRANSIENT, 1, 10 * MINUTE_IN_SECONDS );
		}
	}

	/**
	 * Runs the pending migrations, saving the version after each one: when one fails, only it and the
	 * next ones run again.
	 */
	private function run_migrations( $installed_version): bool {
		global $wpdb;

		foreach ( $this->get_migrations( $installed_version ) as $version => $migration ) {
			$wpdb->query( 'START TRANSACTION' );
			if ( ! $migration->apply() ) {
				$wpdb->query( 'ROLLBACK' );
				return false;
			}
			$wpdb->query( 'COMMIT' );
			update_option( 'notifications_with_whatsapp_table_message_installed_version', $version );
		}

		return true;
	}

	/**
	 *  Get migrations
	 */
	private function get_migrations( $installed_version): array {
		$migrations = [];

		$pending_migrations = [];
		foreach ($migrations as $version => $migration_class) {
			if (version_compare($installed_version, $version, '<')) {
				$pending_migrations[ $version ] = new $migration_class();
			}
		}

		return $pending_migrations;
	}

	/**
	 *  Clear Tables
	 */
	public static function clear_tables() {
		global $wpdb;

		$wpdb->query( "TRUNCATE TABLE {$wpdb->prefix}notifications_with_whatsapp_users" );
		$wpdb->query( "TRUNCATE TABLE {$wpdb->prefix}notifications_with_whatsapp_messages" );
		$wpdb->query( "TRUNCATE TABLE {$wpdb->prefix}notifications_with_whatsapp_conversations" );
	}

}
