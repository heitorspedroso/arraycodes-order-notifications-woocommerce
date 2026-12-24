<?php
/**
 * per_page of the Received Messages and View Requests lists.
 *
 * Regression it guards: per_page had no upper limit, so one request could load the whole table.
 *
 * @package 'arraycodes-order-notifications-woocommerce'
 */

namespace ArraycodesOrderNotifications\Tests\InternalEndpoints;

use ArraycodesOrderNotifications\Tests\TestCase;

/**
 * Class PerPageLimitTest
 */
class PerPageLimitTest extends TestCase {

	/**
	 * LIMIT clauses of the plugin queries run during the request.
	 *
	 * @var string[]
	 */
	private $limits = array();

	/**
	 * Query filter: records the LIMIT of the queries on the plugin tables.
	 *
	 * @param string $query Query.
	 * @return string
	 */
	public function record_limit( $query ) {
		if ( false !== strpos( $query, 'notifications_with_whatsapp_' ) && preg_match( '/LIMIT (-?\d+), (-?\d+)/', $query, $match ) ) {
			$this->limits[] = "$match[1], $match[2]";
		}
		return $query;
	}

	/**
	 * @dataProvider cases
	 * @param string $route    Route.
	 * @param array  $params   Query params.
	 * @param string $expected "offset, limit" sent to the database.
	 */
	public function test_per_page_is_kept_between_1_and_100( string $route, array $params, string $expected ): void {
		$this->login();
		$this->ensure_plugin_routes();
		$request = new \WP_REST_Request( 'GET', '/arraycodes-order-notifications-woocommerce/v1' . $route );
		$request->set_query_params( $params );

		add_filter( 'query', array( $this, 'record_limit' ) );
		$response = rest_do_request( $request );
		remove_filter( 'query', array( $this, 'record_limit' ) );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( array( $expected ), $this->limits );
	}

	public function cases(): array {
		$values = array(
			'above the cap'         => array( array( 'per_page' => 99999 ), '0, 100' ),
			'above the cap, page 2' => array( array( 'per_page' => 99999, 'page' => 2 ), '100, 100' ),
			'zero'                  => array( array( 'per_page' => 0 ), '0, 1' ),
			'negative'              => array( array( 'per_page' => -5 ), '0, 1' ),
			'allowed value'         => array( array( 'per_page' => 25, 'page' => 3 ), '50, 25' ),
		);

		$cases = array();
		foreach ( array( '/get-messages' ) as $route ) {
			foreach ( $values as $name => $value ) {
				$cases[ "$route $name" ] = array( $route, $value[0], $value[1] );
			}
		}
		return $cases;
	}
}
