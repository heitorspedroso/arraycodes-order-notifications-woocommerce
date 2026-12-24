<?php
/**
 * MessagesEndpoints
 *
 * @version 1.0.1
 * @package 'arraycodes-order-notifications-woocommerce'
 */

namespace ArraycodesOrderNotifications\InternalEndpoints;

defined( 'ABSPATH' ) || exit;

use ArraycodesOrderNotifications\Database\TableMessage;
use ArraycodesOrderNotifications\FacebookCommunicator\WebhookFacebookCommunicator;
use ArraycodesOrderNotifications\Logger\Logger;
use ArraycodesOrderNotifications\Options\OptionsCredentialsManager;

if ( ! class_exists( 'MessagesEndpoints' ) ) :
	/**
	 * Class MessagesEndpoints
	 */
	class MessagesEndpoints {

		/**
		 * Constructor.
		 *
		 */
		public function __construct() {
		}

		/**
		 *  Get messages
		 *
		 */
		public function get_messages( $request): \WP_REST_Response {
			$params   = $request->get_params();
			$page     = isset( $params['page'] ) ? max( 1, (int) $params['page'] ) : 1;
			$per_page = isset( $params['per_page'] ) ? min( 100, max( 1, (int) $params['per_page'] ) ) : 10;
			$search   = isset( $params['search'] ) ? sanitize_text_field( $params['search'] ) : '';
			$offset   = ( $page - 1 ) * $per_page;

			$tableMessage = new TableMessage();
			$messages     = $tableMessage->read_with_user_info( $offset, $per_page, $search );

			return new \WP_REST_Response(array('result' => $messages), 200);
		}

		/**
		 *  Get contact orders
		 *
		 */
		public function get_contact_orders( $request): \WP_REST_Response {
			$params = $request->get_params();
			$wa_id  = isset( $params['wa_id'] ) ? sanitize_text_field( $params['wa_id'] ) : '';

			if ('' === $wa_id) {
				return new \WP_REST_Response(array('result' => array()), 200);
			}

			$orders = wc_get_orders( array(
				'limit'        => -1,
				'return'       => 'objects',
				'orderby'      => 'date',
				'order'        => 'DESC',
				'meta_key'     => 'whatsapp_notification_wa_id',
				'meta_value'   => $wa_id,
				'meta_compare' => '=',
			) );

			$formatted_orders = array();

			foreach ($orders as $order) {
				$edit_url = method_exists($order, 'get_edit_order_url')
					? $order->get_edit_order_url()
					: admin_url('post.php?post=' . $order->get_id() . '&action=edit');

				$formatted_orders[] = array(
					'id' => $order->get_id(),
					'order_number' => $order->get_order_number(),
					'date' => $order->get_date_created() ? $order->get_date_created()->date('Y-m-d H:i:s') : '',
					'status' => $order->get_status(),
					'status_label' => wc_get_order_status_name($order->get_status()),
					'total' => html_entity_decode(wp_strip_all_tags(wc_price($order->get_total(), array('currency' => $order->get_currency()))), ENT_QUOTES, 'UTF-8'),
					'edit_url' => $edit_url,
				);
			}

			return new \WP_REST_Response(array('result' => $formatted_orders), 200);
		}

		/**
		 *  Get messages
		 *
		 */
		public function get_messages_by_id( $request): \WP_REST_Response {
			$params       = $request->get_params();
			$wa_id        = isset( $params['wa_id'] ) ? (int) $params['wa_id'] : 0;
			$tableMessage = new TableMessage();
			$messages     = $tableMessage->read_by_id_with_user_info( $wa_id );
			if ($messages) {
				$tableMessage->mark_as_read_database( $wa_id );

				$lastUserMessage = null;
				for ($i = count($messages) - 1; $i >= 0; $i--) {
					if ('user' === $messages[$i]->sender_type) {
						$lastUserMessage = $messages[$i];
						break;
					}
				}

				if ($lastUserMessage->message_id) {
					$optionsCredentialsManager             = new OptionsCredentialsManager();
					$options_whatsapp_settings_credentials = $optionsCredentialsManager->get_options_whatsapp_settings_credentials();
					$business_phone_number_id              = $options_whatsapp_settings_credentials['whatsapp_api_phone_number'];
					$logger                                = new Logger($optionsCredentialsManager);
					$webhookFacebookCommunicator           = new WebhookFacebookCommunicator($optionsCredentialsManager);
					$markAsRead                            = $webhookFacebookCommunicator->mark_as_read($business_phone_number_id, $lastUserMessage->message_id);
					$logger->save_log_api('Message Response Mark as Read - Return API Facebook', $markAsRead);
				}

			}

			return new \WP_REST_Response(array('result' => $messages), 200);
		}

		/**
		 *  Get messages
		 *
		 */
		public function get_new_messages(): \WP_REST_Response {
			$tableMessage = new TableMessage();
			$messages     = $tableMessage->count_new_messages();

			return new \WP_REST_Response(array('result' => $messages), 200);
		}

		/**
		 *  Get Status Order
		 *
		 */
		public function get_status_order(): \WP_REST_Response {
			$statuses = wc_get_order_statuses();

			$cleaned_statuses = array_filter($statuses, function( $status_slug) {
				return strpos($status_slug, 'checkout-draft') === false;
			}, ARRAY_FILTER_USE_KEY);

			$cleaned_statuses = array_combine(
				array_map(function( $status_slug) {
					return str_replace('wc-', '', $status_slug);
				}, array_keys($cleaned_statuses)),
				$cleaned_statuses
			);

			$formatted_statuses   = array();
			$formatted_statuses[] = array(
				'disabled' => true,
				'label'=>'Select an Option',
				'value'=>'',
			);
			$key                  = 0;
			foreach ($cleaned_statuses as $status_slug => $status_name) {
				$formatted_statuses[] = array(
					'label' => esc_html($status_name),
					'value' => esc_html($status_slug)
				);
				$key++;
			}

			return new \WP_REST_Response(array('result' => $formatted_statuses), 200);
		}

	}
endif;
