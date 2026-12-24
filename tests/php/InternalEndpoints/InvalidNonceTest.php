<?php
/**
 * Template and auto-reply routes called with an invalid nonce.
 *
 * Regression it guards: the callbacks declare WP_REST_Response but returned a WP_Error, so an expired
 * nonce ended in a TypeError (500) instead of a 403.
 *
 * @package 'arraycodes-order-notifications-woocommerce'
 */

namespace ArraycodesOrderNotifications\Tests\InternalEndpoints;

use ArraycodesOrderNotifications\Tests\TestCase;

/**
 * Class InvalidNonceTest
 */
class InvalidNonceTest extends TestCase {

	const TEMPLATES = array(
		'order-customer',
		'order-seller',
	);

	/**
	 * Every route that checks the nonce in OrderInternalEndpoints and ResponseMessageInit.
	 */
	public function routes(): array {
		$routes = array( 'new-response-message' => array( '/new-response-message' ) );
		foreach ( self::TEMPLATES as $template ) {
			foreach ( array( 'new', 'update', 'delete' ) as $action ) {
				$routes[ "$action-$template" ] = array( "/$action-$template" );
			}
		}
		return $routes;
	}

	/**
	 * The exact body tells this 403 from the one of the permission check, and from a WP_Error (which
	 * the REST server turns into code + message + data).
	 *
	 * @param \WP_REST_Response $response Response.
	 */
	private function assert_nonce_refused( \WP_REST_Response $response ): void {
		$this->assertSame( 403, $response->get_status() );
		$this->assertSame( array( 'message' => 'Nonce verification failed.' ), $response->get_data() );
		$this->assertSame( array(), $this->http_requests, 'Nothing is sent to Meta.' );
	}

	/**
	 * @dataProvider routes
	 * @param string $route Route.
	 */
	public function test_wrong_nonce_returns_403( string $route ): void {
		$this->login();
		$this->set_credentials();

		$this->assert_nonce_refused(
			$this->admin_post(
				$route,
				array(
					'security' => 'wrong',
					'fields'   => array(),
				)
			)
		);
	}

	/**
	 * @dataProvider routes
	 * @param string $route Route.
	 */
	public function test_missing_nonce_returns_403( string $route ): void {
		$this->login();
		$this->set_credentials();
		$this->ensure_plugin_routes();

		$request = new \WP_REST_Request( 'POST', '/arraycodes-order-notifications-woocommerce/v1' . $route );
		$request->set_header( 'content-type', 'application/json' );
		$request->set_body( wp_json_encode( array( 'fields' => array() ) ) );

		// The callbacks read $data['security'] without checking it: PHP warning, silenced here.
		$this->assert_nonce_refused( @rest_do_request( $request ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
	}
}
