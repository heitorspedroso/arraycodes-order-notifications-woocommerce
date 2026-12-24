<?php
/**
 * Tests for TableManager: table creation and what happens when one table fails.
 *
 * Regressions they guard: running on existing tables sent invalid ALTER TABLE queries (dbDelta), and a
 * table that could not be created was still recorded as installed, so it was never tried again.
 *
 * Uses real tables under its own prefix: the test library turns CREATE TABLE into temporary tables,
 * which support neither foreign keys nor SHOW TABLES.
 *
 * @package 'arraycodes-order-notifications-woocommerce'
 */

namespace ArraycodesOrderNotifications\Tests\Database;

use ArraycodesOrderNotifications\Database\TableManager;
use ArraycodesOrderNotifications\Tests\TestCase;

/**
 * Class TableManagerMigrationsTest
 */
class TableManagerMigrationsTest extends TestCase {

	const VERSION_OPTION = 'notifications_with_whatsapp_table_message_installed_version';
	const PREFIX         = 'aonmig_';
	const TABLES         = self::PREFIX . 'notifications_with_whatsapp_';

	/**
	 * @var string
	 */
	private $original_prefix;

	/**
	 * @var mixed
	 */
	private $original_version;

	public function setUp(): void {
		global $wpdb;
		parent::setUp();
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );

		$this->original_version = get_option( self::VERSION_OPTION );
		$this->original_prefix  = $wpdb->prefix;
		$wpdb->prefix           = self::PREFIX;
		$this->drop_tables();
		delete_option( self::VERSION_OPTION );
		delete_transient( TableManager::RETRY_TRANSIENT );
	}

	public function tearDown(): void {
		global $wpdb;
		remove_filter( 'query', array( $this, 'block_messages_table' ) );
		delete_transient( TableManager::RETRY_TRANSIENT );
		update_option( self::VERSION_OPTION, $this->original_version );
		// DDL commits implicitly, so the restored option above must be committed too.
		$wpdb->query( 'COMMIT' );
		$this->drop_tables();
		$wpdb->prefix = $this->original_prefix;
		parent::tearDown();
	}

	/**
	 * Drops the tables of this test whose name matches.
	 *
	 * @param string $pattern Regex.
	 */
	private function drop_tables( string $pattern = '/./' ): void {
		global $wpdb;
		$wpdb->query( 'SET FOREIGN_KEY_CHECKS=0' );
		foreach ( array_keys( $this->schema() ) as $table ) {
			if ( preg_match( $pattern, $table ) ) {
				$wpdb->query( "DROP TABLE $table" );
			}
		}
		$wpdb->query( 'SET FOREIGN_KEY_CHECKS=1' );
	}

	/**
	 * CREATE TABLE of every table of this test.
	 *
	 * @return array<string,string>
	 */
	private function schema(): array {
		global $wpdb;
		$schema = array();
		foreach ( $wpdb->get_col( "SHOW TABLES LIKE '" . self::PREFIX . "%'" ) as $table ) {
			$schema[ $table ] = $wpdb->get_row( "SHOW CREATE TABLE $table", ARRAY_N )[1];
		}
		return $schema;
	}

	/**
	 * Runs the callback and returns the queries the database refused (dbDelta's own DESCRIBE of a
	 * missing table is expected).
	 *
	 * @param callable $callback Callback.
	 * @return string[]
	 */
	private function failed_queries( callable $callback ): array {
		global $wpdb, $EZSQL_ERROR;
		$EZSQL_ERROR = array();
		$suppress    = $wpdb->suppress_errors( true );
		$callback();
		$wpdb->suppress_errors( $suppress );

		return array_values(
			array_filter(
				array_column( $EZSQL_ERROR, 'query' ),
				function ( $query ) {
					return 0 !== strpos( $query, 'DESCRIBE ' );
				}
			)
		);
	}

	/**
	 * Query filter: makes the creation of the messages table fail.
	 *
	 * @param string $query Query.
	 * @return string
	 */
	public function block_messages_table( $query ) {
		return preg_match( '/^\s*CREATE TABLE \S+notifications_with_whatsapp_messages/', $query ) ? '' : $query;
	}

	public function test_fresh_install_creates_every_table_and_saves_the_version(): void {
		$this->assertSame( array(), $this->failed_queries( array( TableManager::class, 'install_table' ) ) );

		$this->assertCount( 3, $this->schema() );
		$this->assertSame( '2.4', get_option( self::VERSION_OPTION ) );
		$this->assertStringContainsString( 'FOREIGN KEY (`wa_id`)', $this->schema()[ self::TABLES . 'messages' ] );
	}

	public function test_install_on_existing_tables_runs_no_invalid_query(): void {
		TableManager::install_table();
		$before = $this->schema();
		delete_option( self::VERSION_OPTION );

		$failed = $this->failed_queries( array( TableManager::class, 'install_table' ) );

		$this->assertSame( array(), $failed );
		$this->assertSame( $before, $this->schema() );
		// Tables of an older version keep the version unset: nothing says they are up to date.
		$this->assertFalse( get_option( self::VERSION_OPTION ) );
	}

	public function test_install_does_not_save_the_version_when_a_table_fails(): void {
		add_filter( 'query', array( $this, 'block_messages_table' ) );

		TableManager::install_table();

		$this->assertFalse( get_option( self::VERSION_OPTION ) );
		$this->assertArrayNotHasKey( self::TABLES . 'messages', $this->schema() );
	}

	public function test_a_table_that_failed_is_created_on_the_next_install(): void {
		add_filter( 'query', array( $this, 'block_messages_table' ) );
		TableManager::install_table();
		remove_filter( 'query', array( $this, 'block_messages_table' ) );

		TableManager::install_table();

		$this->assertCount( 3, $this->schema() );
		// The other tables were already there, so this is not a new install: the version stays unset (in the
		// paid plugin the migrations finish the job; here there are none, and the unset version is harmless).
		$this->assertFalse( get_option( self::VERSION_OPTION ) );
	}

	public function test_update_check_without_migrations_runs_no_query_and_no_retry_wait(): void {
		TableManager::install_table();

		TableManager::instance()->update_database_check();

		$this->assertFalse( get_transient( TableManager::RETRY_TRANSIENT ) );
		$this->assertSame( '2.4', get_option( self::VERSION_OPTION ) );
	}
}
