<?php
/**
 * Tests for Logger::save_log_api().
 *
 * Regression it guards: a failed request (timeout, DNS) returns WP_Error, and the logger only accepted
 * arrays, so every sender (orders, campaigns, chat replies, opt-out confirmation) died with a TypeError.
 *
 * @package 'arraycodes-order-notifications-woocommerce'
 */

namespace ArraycodesOrderNotifications\Tests\Logger;

use ArraycodesOrderNotifications\Logger\Logger;
use ArraycodesOrderNotifications\Options\OptionsCredentialsManager;
use ArraycodesOrderNotifications\Tests\TestCase;

/**
 * Class LoggerTest
 */
class LoggerTest extends TestCase {

	/**
	 * @dataProvider provide_log_enabled
	 *
	 * @param bool $enabled Log setting.
	 */
	public function test_failed_request_does_not_break_the_caller( bool $enabled ) {
		$this->set_credentials( array( 'whatsapp_api_log' => $enabled ) );
		$logger = new Logger( new OptionsCredentialsManager() );

		$logger->save_log_api( 'Send test', new \WP_Error( 'http_request_failed', 'cURL error 28: Operation timed out' ) );
		$logger->save_log_api( 'Send test', array( 'response' => array( 'code' => 200 ) ) );

		$this->assertTrue( true );
	}

	/**
	 * @return array[]
	 */
	public function provide_log_enabled(): array {
		return array(
			'log off' => array( false ),
			'log on'  => array( true ),
		);
	}
}
