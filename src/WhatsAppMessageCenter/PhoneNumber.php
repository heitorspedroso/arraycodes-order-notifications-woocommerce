<?php
/**
 * PhoneNumber
 *
 * @version 1.0.1
 * @package 'arraycodes-order-notifications-woocommerce'
 */

namespace ArraycodesOrderNotifications\WhatsAppMessageCenter;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class PhoneNumber
 *
 * Normalizes the phone typed by the customer to the international format used by the
 * WhatsApp Cloud API (country code + number, digits only).
 */
class PhoneNumber {

	/**
	 * Normalizes the billing phone of an order (billing country, falling back to shipping).
	 *
	 * @param \WC_Order $order The order.
	 * @return string Digits with country code, or '' when it can't be determined.
	 */
	public static function from_order( \WC_Order $order ): string {
		$country = $order->get_billing_country();
		if ( empty( $country ) ) {
			$country = $order->get_shipping_country();
		}

		return self::normalize( $order->get_billing_phone(), $country );
	}

	/**
	 * Normalizes a phone number.
	 *
	 * - "+" or "00" prefix: the number already carries its own country code.
	 * - Otherwise the country calling code is added only when the number doesn't start with it,
	 *   and the trunk zero is removed (except Italy).
	 *
	 * @param string $phone_number Raw phone as typed by the customer.
	 * @param string $country      ISO country of the phone. Falls back to the session customer (billing, then shipping).
	 * @return string Digits with country code, or '' when it can't be determined.
	 */
	public static function normalize( string $phone_number, string $country = '' ): string {
		$phone_number = trim( preg_replace( '/\(0\)/', '', $phone_number ) );
		$digits       = preg_replace( '/\D/', '', $phone_number );

		if ( '' === $digits ) {
			return '';
		}

		if ( 0 === strpos( $phone_number, '+' ) ) {
			$phone_number = $digits;
		} elseif ( 0 === strpos( $phone_number, '00' ) ) {
			$phone_number = substr( $digits, 2 );
		} else {
			if ( '' === $country && WC()->customer ) {
				$country = WC()->customer->get_billing_country();
				if ( empty( $country ) ) {
					$country = WC()->customer->get_shipping_country();
				}
			}

			$country_code = '' === $country ? '' : str_replace( '+', '', WC()->countries->get_country_calling_code( $country ) );

			if ( '' === $country_code ) {
				return '';
			}

			$digits = preg_replace( '/^' . preg_quote( $country_code, '/' ) . '/', '', $digits );

			if ( 'IT' !== $country ) {
				$digits = preg_replace( '/^0/', '', $digits );
			}

			$phone_number = $country_code . $digits;
		}

		return preg_replace( '/^(972)0/', '$1', $phone_number );
	}
}
