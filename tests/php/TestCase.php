<?php
/**
 * Shared PHPUnit base class for this plugin's WP + WooCommerce integration tests.
 *
 * @package 'arraycodes-order-notifications-woocommerce'
 */

namespace ArraycodesOrderNotifications\Tests;

/**
 * Class TestCase
 *
 * Every PHP test of this plugin extends this class instead of \WP_UnitTestCase directly, and reuses
 * its helpers instead of duplicating setup. Each test runs inside a transaction that is rolled back
 * at the end, so data created in one test never leaks into the next.
 */
abstract class TestCase extends \WP_UnitTestCase {

	/**
	 * Outgoing HTTP requests made during the test (Meta API), captured instead of sent.
	 *
	 * @var array[]
	 */
	protected $http_requests = array();

	/**
	 * Blocks every outgoing HTTP request: no test ever calls the real Meta API.
	 * Tests that need a Meta answer use mock_http_response().
	 */
	public function setUp(): void {
		parent::setUp();
		// The roles in memory predate the WooCommerce install of the bootstrap: reloads them from the
		// database, so the administrator and the shop manager have manage_woocommerce (admin routes).
		wp_roles()->for_site();
		$this->http_requests = array();
		add_filter( 'pre_http_request', array( $this, 'capture_http_request' ), 10, 3 );
	}

	/**
	 * Records the request and answers with an error (or the mocked response).
	 *
	 * @param false|array $response Short-circuit response.
	 * @param array       $args     Request arguments.
	 * @param string      $url      Request URL.
	 * @return array|\WP_Error
	 */
	public function capture_http_request( $response, $args, $url ) {
		$this->http_requests[] = array(
			'url'  => $url,
			'args' => $args,
		);
		return $this->mocked_http_response ?? new \WP_Error( 'http_blocked', 'HTTP requests are blocked in tests.' );
	}

	/**
	 * Response returned to the next HTTP requests (null = blocked with WP_Error).
	 *
	 * @var array|null
	 */
	protected $mocked_http_response = null;

	/**
	 * Makes every outgoing request return this JSON body.
	 *
	 * @param array $body JSON body.
	 * @param int   $code HTTP status.
	 */
	protected function mock_http_response( array $body, int $code = 200 ): void {
		$this->mocked_http_response = array(
			'headers'  => array(),
			'body'     => wp_json_encode( $body ),
			'response' => array(
				'code'    => $code,
				'message' => 'OK',
			),
			'cookies'  => array(),
		);
	}

	/**
	 * Creates a real WC_Order with one line item.
	 *
	 * @param array $overrides Billing fields (billing_phone, billing_country, shipping_country...) and 'status'.
	 * @return \WC_Order
	 */
	protected function create_order( array $overrides = array() ): \WC_Order {
		$product = new \WC_Product_Simple();
		$product->set_name( $overrides['product_name'] ?? 'Test Product' );
		$product->set_regular_price( $overrides['product_price'] ?? '19.99' );
		$product->save();

		$order = wc_create_order();
		$order->add_product( $product, 1 );
		$order->set_billing_first_name( $overrides['billing_first_name'] ?? 'Test' );
		$order->set_billing_last_name( $overrides['billing_last_name'] ?? 'Buyer' );
		$order->set_billing_email( $overrides['billing_email'] ?? 'buyer@example.com' );
		$order->set_billing_phone( $overrides['billing_phone'] ?? '11999999999' );
		$order->set_billing_country( $overrides['billing_country'] ?? 'BR' );
		$order->set_shipping_country( $overrides['shipping_country'] ?? '' );
		$order->calculate_totals();
		$order->set_status( $overrides['status'] ?? 'processing' );
		$order->save();

		return $order;
	}

	/**
	 * App Secret used to sign the simulated webhooks.
	 */
	const APP_SECRET = 'test-app-secret';

	/**
	 * Saves WhatsApp credentials (with App Secret) in the plugin option.
	 *
	 * @param array $overrides Keys to change.
	 */
	protected function set_credentials( array $overrides = array() ): void {
		$current = get_option( 'arraycodes_on_fields_free', array() );
		update_option(
			'arraycodes_on_fields_free',
			array_merge(
				is_array( $current ) ? $current : array(),
				array(
					'whatsapp_api_account_id'   => '111',
					'whatsapp_api_token'        => 'token',
					'whatsapp_api_phone_number' => '222',
					'whatsapp_api_app_secret'   => self::APP_SECRET,
					'whatsapp_api_log'          => false,
				),
				$overrides
			)
		);
	}

	/**
	 * Sends a webhook to POST /webhook like Meta does (JSON body signed with the App Secret).
	 *
	 * @param array       $value     entry[0].changes[0].value of the payload.
	 * @param string|null $signature Signature header (null = valid signature).
	 * @return \WP_REST_Response
	 */
	protected function send_webhook( array $value, ?string $signature = null ): \WP_REST_Response {
		$body = wp_json_encode(
			array(
				'object' => 'whatsapp_business_account',
				'entry'  => array(
					array(
						'id'      => '111',
						'changes' => array(
							array(
								'field' => 'messages',
								'value' => array_merge(
									array(
										'messaging_product' => 'whatsapp',
										'metadata'          => array(
											'display_phone_number' => '5511900000000',
											'phone_number_id'      => '222',
										),
									),
									$value
								),
							),
						),
					),
				),
			)
		);

		$this->ensure_plugin_routes();

		$request = new \WP_REST_Request( 'POST', '/arraycodes-order-notifications-woocommerce/v1/webhook' );
		$request->set_header( 'content-type', 'application/json' );
		$request->set_header( 'x-hub-signature-256', $signature ?? 'sha256=' . hash_hmac( 'sha256', $body, self::APP_SECRET ) );
		$request->set_body( $body );

		return rest_do_request( $request );
	}

	/**
	 * Webhook "messages" value for a message received from a customer.
	 *
	 * @param string $wa_id   Sender.
	 * @param array  $message Message fields (type + its content), merged into the defaults.
	 * @param string $name    WhatsApp profile name.
	 * @return array
	 */
	protected function received_message( string $wa_id, array $message, string $name = 'Maria' ): array {
		return array(
			'contacts' => array(
				array(
					'profile' => array( 'name' => $name ),
					'wa_id'   => $wa_id,
				),
			),
			'messages' => array(
				array_merge(
					array(
						'from'      => $wa_id,
						'id'        => 'wamid.IN' . wp_rand(),
						'timestamp' => (string) time(),
					),
					$message
				),
			),
		);
	}

	/**
	 * Webhook "statuses" value for a message sent by the store.
	 *
	 * @param string $message_id Message ID (wamid).
	 * @param string $status     sent | delivered | read | failed.
	 * @param string $wa_id      Recipient.
	 * @param array  $error      For failed: code + message.
	 * @return array
	 */
	protected function status_update( string $message_id, string $status, string $wa_id, array $error = array() ): array {
		$item = array(
			'id'           => $message_id,
			'status'       => $status,
			'timestamp'    => (string) time(),
			'recipient_id' => $wa_id,
		);
		if ( $error ) {
			$item['errors'] = array( $error );
		}
		return array( 'statuses' => array( $item ) );
	}

	/**
	 * The REST server may have been created in the bootstrap (WooCommerce install) before the plugin
	 * hooked rest_api_init: recreates it so the plugin routes are registered.
	 */
	protected function ensure_plugin_routes(): void {
		if ( ! isset( rest_get_server()->get_routes()['/arraycodes-order-notifications-woocommerce/v1/webhook'] ) ) {
			$GLOBALS['wp_rest_server'] = null;
		}
	}

	/**
	 * Logs in an administrator (the admin endpoints require manage_woocommerce).
	 *
	 * @param string $role Role.
	 * @return int User ID.
	 */
	protected function login( string $role = 'administrator' ): int {
		$user_id = self::factory()->user->create( array( 'role' => $role ) );
		wp_set_current_user( $user_id );
		return $user_id;
	}

	/**
	 * POST to an admin endpoint of the plugin, with the nonce the admin page sends (security).
	 *
	 * @param string $route Route after /arraycodes-order-notifications-woocommerce/v1 (ex: /campaign/launch).
	 * @param array  $data  JSON body (security is added when missing).
	 * @return \WP_REST_Response
	 */
	protected function admin_post( string $route, array $data ): \WP_REST_Response {
		$this->ensure_plugin_routes();

		$request = new \WP_REST_Request( 'POST', '/arraycodes-order-notifications-woocommerce/v1' . $route );
		$request->set_header( 'content-type', 'application/json' );
		$request->set_body( wp_json_encode( $data + array( 'security' => wp_create_nonce( 'arraycodes-order-notifications-woocommerce-nonce' ) ) ) );

		return rest_do_request( $request );
	}
}
