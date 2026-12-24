<?php
/**
 * Who can call the plugin's REST routes. The admin routes accepted an Editor (edit_others_posts),
 * who cannot open the plugin's panel (wc_admin_register_page asks for view_woocommerce_reports);
 * they now ask for manage_woocommerce, so the shop manager and the administrator keep using the
 * panel and the Editor is denied. Same change as datalayer-for-woocommerce 6.2.0.
 *
 * @package 'arraycodes-order-notifications-woocommerce'
 */

namespace ArraycodesOrderNotifications\Tests\InternalEndpoints;

use ArraycodesOrderNotifications\Tests\TestCase;

/**
 * Class RoutePermissionsTest
 */
class RoutePermissionsTest extends TestCase {

	const NAMESPACE_PATH = '/arraycodes-order-notifications-woocommerce/v1';

	/**
	 * Routes called without a WordPress login, on purpose: the Meta webhook (signature checked in the
	 * callback).
	 */
	const PUBLIC_ROUTES = array(
		'/webhook',
	);

	/**
	 * Plugin routes as registered: path => handlers.
	 *
	 * @var array
	 */
	private $routes = array();

	public function setUp(): void {
		parent::setUp();

		global $wp_rest_server;
		$wp_rest_server = new \WP_REST_Server();
		do_action( 'rest_api_init', $wp_rest_server );

		foreach ( $wp_rest_server->get_routes() as $path => $handlers ) {
			if ( 0 === strpos( $path, self::NAMESPACE_PATH . '/' ) ) {
				$this->routes[ substr( $path, strlen( self::NAMESPACE_PATH ) ) ] = $handlers;
			}
		}
	}

	/**
	 * Admin routes: every plugin route that is not public.
	 *
	 * @return string[]
	 */
	private function admin_routes(): array {
		return array_values( array_diff( array_keys( $this->routes ), self::PUBLIC_ROUTES ) );
	}

	/**
	 * Whether the current user passes every permission check of the route. Calls only the
	 * permission callbacks, so no route runs (most of them would call the Meta API).
	 *
	 * @param string $route Route path after the namespace.
	 */
	private function current_user_can_call( string $route ): bool {
		foreach ( $this->routes[ $route ] as $handler ) {
			if ( ! call_user_func( $handler['permission_callback'], new \WP_REST_Request() ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Whether a user with this role passes every permission check of the route.
	 *
	 * @param string $route Route path after the namespace.
	 * @param string $role  Role of the user.
	 */
	private function role_can_call( string $route, string $role ): bool {
		wp_set_current_user( self::factory()->user->create( array( 'role' => $role ) ) );
		return $this->current_user_can_call( $route );
	}

	public function test_the_plugin_has_the_expected_routes() {
		// 18 admin routes + 1 public path (the webhook path has GET and POST).
		$this->assertCount( 19, $this->routes );
		$this->assertCount( 18, $this->admin_routes() );
		foreach ( self::PUBLIC_ROUTES as $route ) {
			$this->assertArrayHasKey( $route, $this->routes, "Public route $route is not registered." );
		}
	}

	public function test_an_editor_cannot_call_any_admin_route() {
		foreach ( $this->admin_routes() as $route ) {
			$this->assertFalse( $this->role_can_call( $route, 'editor' ), "An Editor can call $route." );
		}
	}

	public function test_the_shop_manager_and_the_administrator_can_call_every_admin_route() {
		foreach ( $this->admin_routes() as $route ) {
			$this->assertTrue( $this->role_can_call( $route, 'shop_manager' ), "The shop manager cannot call $route." );
			$this->assertTrue( $this->role_can_call( $route, 'administrator' ), "The administrator cannot call $route." );
		}
	}

	public function test_only_the_public_routes_accept_a_visitor() {
		wp_set_current_user( 0 );

		$open = array();
		foreach ( array_keys( $this->routes ) as $route ) {
			if ( $this->current_user_can_call( $route ) ) {
				$open[] = $route;
			}
		}

		sort( $open );
		$expected = self::PUBLIC_ROUTES;
		sort( $expected );
		$this->assertSame( $expected, $open );
	}

	public function test_an_editor_gets_403_and_no_conversations_from_get_messages() {
		$this->set_credentials();
		$this->send_webhook(
			$this->received_message(
				'5511987654321',
				array(
					'type' => 'text',
					'text' => array( 'body' => 'private message' ),
				),
				'Maria Contact'
			)
		);

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$response = rest_do_request( new \WP_REST_Request( 'GET', self::NAMESPACE_PATH . '/get-messages' ) );
		$this->assertSame( 403, $response->get_status() );
		$this->assertStringNotContainsString( '5511987654321', wp_json_encode( $response->get_data() ) );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'shop_manager' ) ) );
		$response = rest_do_request( new \WP_REST_Request( 'GET', self::NAMESPACE_PATH . '/get-messages' ) );
		$this->assertSame( 200, $response->get_status() );
		$this->assertStringContainsString( '5511987654321', wp_json_encode( $response->get_data() ) );
	}
}
