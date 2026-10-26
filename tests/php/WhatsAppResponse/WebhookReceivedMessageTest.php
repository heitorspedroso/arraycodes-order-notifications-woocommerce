<?php
/**
 * Tests for the messages received by webhook.
 *
 * Regressions it guards: quick reply buttons ("button" type) were ignored and the message time was the
 * time the webhook was processed instead of the time Meta reports.
 *
 * @package 'arraycodes-order-notifications-woocommerce'
 */

namespace ArraycodesOrderNotifications\Tests\WhatsAppResponse;

use ArraycodesOrderNotifications\Database\TableMessage;
use ArraycodesOrderNotifications\Tests\TestCase;

/**
 * Class WebhookReceivedMessageTest
 */
class WebhookReceivedMessageTest extends TestCase {

	const WA_ID = '5511994974948';

	public function setUp(): void {
		parent::setUp();
		$this->set_credentials();
	}

	/**
	 * @return object[] Messages of the conversation.
	 */
	private function stored_messages(): array {
		return ( new TableMessage() )->read_by_id_with_user_info( (int) self::WA_ID );
	}

	public function test_text_message_is_stored() {
		$response = $this->send_webhook(
			$this->received_message(
				self::WA_ID,
				array(
					'type' => 'text',
					'text' => array( 'body' => 'Hello' ),
				)
			)
		);

		$this->assertSame( 200, $response->get_status() );
		$messages = $this->stored_messages();
		$this->assertCount( 1, $messages );
		$this->assertSame( 'Hello', $messages[0]->message );
		$this->assertSame( 'user', $messages[0]->sender_type );
	}

	public function test_quick_reply_button_is_stored_with_its_text() {
		$this->send_webhook(
			$this->received_message(
				self::WA_ID,
				array(
					'type'   => 'button',
					'button' => array(
						'payload' => 'any_payload',
						'text'    => 'Yes, I want it',
					),
				)
			)
		);

		$messages = $this->stored_messages();
		$this->assertCount( 1, $messages );
		$this->assertSame( 'Yes, I want it', $messages[0]->message );
		$this->assertSame( 'button', $messages[0]->message_type );
	}

	public function test_message_time_is_the_one_reported_by_meta() {
		$sent_at = time() - 5 * HOUR_IN_SECONDS;

		$this->send_webhook(
			$this->received_message(
				self::WA_ID,
				array(
					'type'      => 'text',
					'timestamp' => (string) $sent_at,
					'text'      => array( 'body' => 'Sent hours ago' ),
				)
			)
		);

		$messages = $this->stored_messages();
		$this->assertCount( 1, $messages );
		$this->assertSame( gmdate( 'Y-m-d H:i:s', $sent_at ), $messages[0]->date_time );
	}

	public function test_invalid_signature_is_rejected_and_nothing_is_stored() {
		$response = $this->send_webhook(
			$this->received_message(
				self::WA_ID,
				array(
					'type' => 'text',
					'text' => array( 'body' => 'Forged' ),
				)
			),
			'sha256=invalid'
		);

		$this->assertSame( 403, $response->get_status() );
		$this->assertCount( 0, $this->stored_messages() );
	}

	public function test_webhook_is_rejected_when_the_app_secret_is_not_configured() {
		$this->set_credentials( array( 'whatsapp_api_app_secret' => '' ) );

		$response = $this->send_webhook(
			$this->received_message(
				self::WA_ID,
				array(
					'type' => 'text',
					'text' => array( 'body' => 'No secret' ),
				)
			)
		);

		$this->assertSame( 403, $response->get_status() );
		$this->assertCount( 0, $this->stored_messages() );
	}
}
