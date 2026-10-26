<?php
/**
 * Regression test for saving the plugin settings.
 *
 * Every admin screen saves the WHOLE Redux store through PUT /wp/v2/settings, and the REST schema forbids
 * unknown properties. A key added to assets/src/store/index.js without being registered in
 * AdminPageReact made every template fail to save with a 400 (rest_additional_properties_forbidden).
 *
 * @package 'arraycodes-order-notifications-woocommerce'
 */

namespace ArraycodesOrderNotifications\Tests\InternalEndpoints;

use ArraycodesOrderNotifications\AdminPage\AdminPageReact;
use ArraycodesOrderNotifications\Tests\TestCase;

/**
 * Class SettingsSchemaTest
 */
class SettingsSchemaTest extends TestCase {

	const OPTION = 'arraycodes_on_fields_free';

	/**
	 * Default state of the Redux store (the keys the screens send when saving), read from the JS source.
	 *
	 * @return array
	 */
	private function store_default_state(): array {
		$source = file_get_contents( dirname( __DIR__, 3 ) . '/assets/src/store/index.js' );
		$this->assertNotFalse( $source );

		$start = strpos( $source, 'const DEFAULT_STATE = {' );
		$this->assertNotFalse( $start, 'DEFAULT_STATE not found in the store.' );
		$block = substr( $source, $start, strpos( $source, "\n};", $start ) - $start );

		preg_match_all( '/^\t(\w+):\s*(.+?),\s*$/m', $block, $matches, PREG_SET_ORDER );

		$state = array();
		foreach ( $matches as $match ) {
			$literal = $match[2];
			if ( "''" === $literal ) {
				$value = '';
			} elseif ( '[]' === $literal ) {
				$value = array();
			} elseif ( is_numeric( $literal ) ) {
				$value = (int) $literal;
			} elseif ( in_array( $literal, array( 'true', 'false' ), true ) ) {
				$value = 'true' === $literal;
			} else {
				continue;
			}
			$state[ $match[1] ] = $value;
		}

		return $state;
	}

	private function save( array $settings ): \WP_REST_Response {
		$request = new \WP_REST_Request( 'POST', '/wp/v2/settings' );
		$request->set_header( 'content-type', 'application/json' );
		$request->set_body( wp_json_encode( array( self::OPTION => $settings ) ) );
		return rest_do_request( $request );
	}

	public function setUp(): void {
		parent::setUp();
		$this->login();
		$this->ensure_plugin_routes();
		// WordPress restores the hooks after each test; the sanitize filter is added by register_setting().
		AdminPageReact::instance()->register_setting();
	}

	public function test_the_whole_store_state_can_be_saved() {
		$state = $this->store_default_state();
		$this->assertGreaterThan( 20, count( $state ), 'The store keys were not read.' );

		$response = $this->save( $state );

		$this->assertSame( 200, $response->get_status(), wp_json_encode( $response->get_data() ) );
	}

	public function test_contact_orders_shown_in_a_conversation_are_not_persisted() {
		$response = $this->save( array( 'whatsapp_contact_orders' => array( array( 'id' => 1 ) ) ) );

		$this->assertSame( 200, $response->get_status(), wp_json_encode( $response->get_data() ) );
		$this->assertSame( array(), get_option( self::OPTION )['whatsapp_contact_orders'] );
	}

	public function test_sync_hash_of_the_new_order_templates_is_persisted() {
		$hash = '{"whatsapp_template_new_order_customer_name":"order_customer","whatsapp_template_new_order_customer_body":"Hi {{1}}"}';

		$response = $this->save(
			array(
				'whatsapp_template_new_order_customer_synced_hash' => $hash,
				'whatsapp_template_new_order_synced_hash'          => $hash,
			)
		);

		$this->assertSame( 200, $response->get_status(), wp_json_encode( $response->get_data() ) );
		$saved = get_option( self::OPTION );
		$this->assertSame( $hash, $saved['whatsapp_template_new_order_customer_synced_hash'] );
		$this->assertSame( $hash, $saved['whatsapp_template_new_order_synced_hash'] );
	}

	public function test_unknown_keys_are_still_rejected() {
		$response = $this->save( array( 'not_a_plugin_setting' => 'x' ) );

		$this->assertSame( 400, $response->get_status() );
	}
}
