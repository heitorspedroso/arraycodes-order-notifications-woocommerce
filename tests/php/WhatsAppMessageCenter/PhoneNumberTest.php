<?php
/**
 * Tests for PhoneNumber: the customer phone sent to the Cloud API (digits with country code, the wa_id format).
 *
 * Regressions it guards (2026-10-15): orders without a shipping address had no country code, and a number
 * containing "55" in the middle (11943478557) did not get the 55, so Meta refused the message.
 *
 * @package 'arraycodes-order-notifications-woocommerce'
 */

namespace ArraycodesOrderNotifications\Tests\WhatsAppMessageCenter;

use ArraycodesOrderNotifications\Tests\TestCase;
use ArraycodesOrderNotifications\WhatsAppMessageCenter\PhoneNumber;

/**
 * Class PhoneNumberTest
 */
class PhoneNumberTest extends TestCase {

	/**
	 * @var \WC_Customer|null
	 */
	private $original_customer;

	public function setUp(): void {
		parent::setUp();
		$this->original_customer = WC()->customer;
	}

	public function tearDown(): void {
		WC()->customer = $this->original_customer;
		parent::tearDown();
	}

	/**
	 * Same cases as datalayer-for-woocommerce PhoneNumberE164Test, without the "+" in the output.
	 *
	 * @return array[] [ raw phone, country, expected ]
	 */
	public function provide_phones(): array {
		return array(
			'empty'                                 => array( '', 'BR', '' ),
			'no digits'                             => array( '() - ', 'BR', '' ),
			'local BR number gets the billing code' => array( '11994974948', 'BR', '5511994974948' ),
			'local number with formatting'          => array( '(11) 99497-4948', 'BR', '5511994974948' ),
			'country code typed without +'          => array( '5511994974948', 'BR', '5511994974948' ),
			'trunk zero removed'                    => array( '011 99497 4948', 'BR', '5511994974948' ),
			'(0) removed'                           => array( '+44 (0)20 7946 0958', 'GB', '442079460958' ),
			'+ keeps its own country code'          => array( '+55 11 99497-4948', 'US', '5511994974948' ),
			'no 1+55 for a foreign number'          => array( '+5511111111111', 'US', '5511111111111' ),
			'00 prefix keeps its own country code'  => array( '0055 11 99497 4948', 'US', '5511994974948' ),
			'Italy keeps the leading zero'          => array( '06 1234 5678', 'IT', '390612345678' ),
			'Israel local number'                   => array( '052-123-4567', 'IL', '972521234567' ),
			'Israel +9720 fixed'                    => array( '+972 052 123 4567', 'IL', '972521234567' ),
			'country code in the middle (bug)'      => array( '11943478557', 'BR', '5511943478557' ),
		);
	}

	/**
	 * @dataProvider provide_phones
	 *
	 * @param string $raw      Phone as typed by the customer.
	 * @param string $country  Country of the phone.
	 * @param string $expected Digits with country code.
	 */
	public function test_normalizes_to_wa_id( string $raw, string $country, string $expected ) {
		$this->assertSame( $expected, PhoneNumber::normalize( $raw, $country ) );
	}

	public function test_falls_back_to_the_session_customer_shipping_country() {
		$customer = new \WC_Customer();
		$customer->set_shipping_country( 'US' );
		WC()->customer = $customer;

		$this->assertSame( '12025550123', PhoneNumber::normalize( '202-555-0123' ) );
	}

	public function test_returns_empty_when_no_country_is_known() {
		WC()->customer = null;

		$this->assertSame( '', PhoneNumber::normalize( '11994974948' ) );
	}

	public function test_from_order_uses_the_billing_country_without_shipping_address() {
		$order = $this->create_order(
			array(
				'billing_phone'    => '11943478557',
				'billing_country'  => 'BR',
				'shipping_country' => '',
			)
		);

		$this->assertSame( '5511943478557', PhoneNumber::from_order( $order ) );
	}

	public function test_from_order_falls_back_to_the_shipping_country() {
		$order = $this->create_order(
			array(
				'billing_phone'    => '202-555-0123',
				'billing_country'  => '',
				'shipping_country' => 'US',
			)
		);

		$this->assertSame( '12025550123', PhoneNumber::from_order( $order ) );
	}
}
