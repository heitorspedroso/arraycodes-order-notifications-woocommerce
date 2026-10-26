<?php
/**
 * Tests for the Received Messages endpoints: search by name or phone and the orders shown inside a conversation.
 *
 * @package 'arraycodes-order-notifications-woocommerce'
 */

namespace ArraycodesOrderNotifications\Tests\InternalEndpoints;

use ArraycodesOrderNotifications\Tests\TestCase;

/**
 * Class MessagesEndpointsTest
 */
class MessagesEndpointsTest extends TestCase {

	const MARIA = '5511911110000';
	const JOAO  = '5521922220000';

	public function setUp(): void {
		parent::setUp();
		$this->set_credentials();
		$this->receive( self::MARIA, 'Maria Silva' );
		$this->receive( self::JOAO, 'Joao Souza' );
		$this->login();
	}

	private function receive( string $wa_id, string $name ): void {
		$this->send_webhook(
			$this->received_message(
				$wa_id,
				array(
					'type' => 'text',
					'text' => array( 'body' => 'Hi from ' . $name ),
				),
				$name
			)
		);
	}

	private function get( string $route, array $params = array() ): \WP_REST_Response {
		$this->ensure_plugin_routes();
		$request = new \WP_REST_Request( 'GET', '/arraycodes-order-notifications-woocommerce/v1' . $route );
		$request->set_query_params( $params );
		return rest_do_request( $request );
	}

	private function conversation_names( \WP_REST_Response $response ): array {
		$names = wp_list_pluck( $response->get_data()['result']['messages'], 'user_name' );
		sort( $names );
		return $names;
	}

	public function test_lists_every_conversation_without_search() {
		$response = $this->get( '/get-messages' );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( array( 'Joao Souza', 'Maria Silva' ), $this->conversation_names( $response ) );
		$this->assertSame( 2, $response->get_data()['result']['total_messages'] );
	}

	public function test_search_by_name() {
		$response = $this->get( '/get-messages', array( 'search' => 'Mar' ) );

		$this->assertSame( array( 'Maria Silva' ), $this->conversation_names( $response ) );
		$this->assertSame( 1, $response->get_data()['result']['total_messages'] );
	}

	public function test_search_by_phone() {
		$response = $this->get( '/get-messages', array( 'search' => '5521' ) );

		$this->assertSame( array( 'Joao Souza' ), $this->conversation_names( $response ) );
	}

	public function test_search_without_match_returns_nothing() {
		$response = $this->get( '/get-messages', array( 'search' => 'nobody' ) );

		$this->assertSame( array(), $this->conversation_names( $response ) );
		$this->assertSame( 0, $response->get_data()['result']['total_messages'] );
	}

	public function test_search_is_not_vulnerable_to_sql_injection() {
		$response = $this->get( '/get-messages', array( 'search' => "x' OR '1'='1" ) );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( array(), $this->conversation_names( $response ) );
	}

	public function test_contact_orders_lists_only_the_orders_of_that_contact() {
		$mine = $this->create_order( array( 'billing_phone' => '11911110000' ) );
		$mine->update_meta_data( 'whatsapp_notification_wa_id', self::MARIA );
		$mine->save();
		$other = $this->create_order();
		$other->update_meta_data( 'whatsapp_notification_wa_id', self::JOAO );
		$other->save();

		$response = $this->get( '/get-contact-orders', array( 'wa_id' => self::MARIA ) );

		$this->assertSame( 200, $response->get_status() );
		$orders = $response->get_data()['result'];
		$this->assertCount( 1, $orders );
		$this->assertSame( $mine->get_id(), $orders[0]['id'] );
		$this->assertNotEmpty( $orders[0]['edit_url'] );
	}

	public function test_contact_orders_without_wa_id_returns_empty() {
		$response = $this->get( '/get-contact-orders' );

		$this->assertSame( array(), $response->get_data()['result'] );
	}

	public function test_contact_orders_requires_permission() {
		$this->login( 'subscriber' );

		$response = $this->get( '/get-contact-orders', array( 'wa_id' => self::MARIA ) );

		$this->assertSame( 403, $response->get_status() );
	}
}
