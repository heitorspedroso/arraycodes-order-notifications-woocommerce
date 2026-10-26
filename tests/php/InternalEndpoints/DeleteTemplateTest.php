<?php
/**
 * Tests for deleting a template from Meta: the admin screens send the plugin nonce in `security`.
 *
 * Regression it guards: delete_order() checked the nonce of the paid plugin, so "Delete from API"
 * always failed with 403 in this plugin.
 *
 * @package 'arraycodes-order-notifications-woocommerce'
 */

namespace ArraycodesOrderNotifications\Tests\InternalEndpoints;

use ArraycodesOrderNotifications\Tests\TestCase;

/**
 * Class DeleteTemplateTest
 */
class DeleteTemplateTest extends TestCase {

	public function setUp(): void {
		parent::setUp();
		$this->set_credentials();
		$this->login();
	}

	/**
	 * @return array[] [ route ]
	 */
	public function provide_routes(): array {
		return array(
			'new order customer' => array( '/delete-order-customer' ),
			'new order seller'   => array( '/delete-order-seller' ),
		);
	}

	/**
	 * @dataProvider provide_routes
	 *
	 * @param string $route Delete route.
	 */
	public function test_delete_with_the_plugin_nonce_reaches_meta( string $route ) {
		$this->mock_http_response( array( 'success' => true ) );

		$response = $this->admin_post( $route, array( 'fields' => array( 'id' => '123' ) ) );

		$this->assertNotSame( 403, $response->get_status(), wp_json_encode( $response->get_data() ) );
		$urls = wp_list_pluck( $this->http_requests, 'url' );
		$this->assertNotEmpty( preg_grep( '#graph\.facebook\.com/.+/message_templates#', $urls ) );
	}

	/**
	 * Every admin POST endpoint that changes data on Meta checks the plugin nonce.
	 *
	 * @return array[] [ route ]
	 */
	public function provide_nonce_protected_routes(): array {
		return array(
			'create customer template' => array( '/new-order-customer' ),
			'update customer template' => array( '/update-order-customer' ),
			'delete customer template' => array( '/delete-order-customer' ),
			'create seller template'   => array( '/new-order-seller' ),
			'update seller template'   => array( '/update-order-seller' ),
			'delete seller template'   => array( '/delete-order-seller' ),
			'reply to a conversation'  => array( '/new-response-message' ),
		);
	}

	/**
	 * @dataProvider provide_nonce_protected_routes
	 *
	 * @param string $route Route.
	 */
	public function test_a_wrong_nonce_is_rejected_without_calling_meta( string $route ) {
		$this->ensure_plugin_routes();
		$request = new \WP_REST_Request( 'POST', '/arraycodes-order-notifications-woocommerce/v1' . $route );
		$request->set_header( 'content-type', 'application/json' );
		$request->set_body( wp_json_encode( array( 'fields' => array( 'id' => '123' ), 'security' => 'wrong' ) ) );

		$response = rest_do_request( $request );

		$this->assertSame( 403, $response->get_status() );
		$this->assertCount( 0, $this->http_requests );
	}
}
