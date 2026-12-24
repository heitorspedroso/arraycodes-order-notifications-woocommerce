<?php
/**
 * BaseOrderFacebookCommunicator
 *
 * @version 1.0.1
 * @package 'arraycodes-order-notifications-woocommerce'
 */

namespace ArraycodesOrderNotifications\FacebookCommunicator;

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'ArraycodesOrderNotifications\BaseOrderFacebookCommunicator' ) ) :
	/**
	 * Class BaseOrderFacebookCommunicator
	 */
	abstract class BaseOrderFacebookCommunicator implements FacebookCommunicatorInterface {

		/**
		 * Prepare_fields.
		 *
		 * @param string $body    Body text.
		 * @param string $language Language.
		 * @param string $name    Name.
		 * @param string $header  Header text.
		 * @param string $footer  Footer text.
		 * @param array $buttons  Buttons.
		 * @return array Prepared fields.
		 */
		protected function prepare_fields( string $body, string $language, string $name, string $header, string $footer, array $buttons = []): array {

			$return = array();

			$placeholders = [
				'transactionID' => '283',
				'dateCreated' => '2023-05-16T02:01:51+00:00',
				'firstName' => 'John',
				'userName' => 'John Smith',
				'userPhone' => '555-1212',
				'userAddress' => 'Street address: My Street - Apartment, suite, unit, etc.: 132 - Town / City: Kingston - State / County: New York - Postcode: 12401',
				'products' => '1x Beanie - value: 18 - cód: 18',
				'transactionTax' => '0',
				'transactionShipping' => '0',
				'transactionTotal' => '18.00',
				'couponCode' => 'DESC10',
				'customField' => '123',
				'productName' => 'Beanie',
				'shippingName' => 'Fedex',
				'paymentName' => 'Direct transfer',
				'reviewFormParams' => '?order_id=1&token=wc_order_example',
			];

			$counter         = 1;
			$fields_modified = preg_replace_callback('/{{(.*?)}}/', function ( $matches) use ( &$counter) {
				return '{{' . ( $counter++ ) . '}}';
			}, $body);

			$body_text = array();
			$pattern   = '/{{(.*?)}}/';
			preg_match_all($pattern, $body, $matches);
			foreach ($matches[1] as $placeholder) {
				$body_text[] = $placeholders[$placeholder];
			}

			$fields_modified = preg_replace("/(\n{3,})/", "\n\n", $fields_modified);

			$components = array_values( array_filter( array(
				$this->getHeaderComponent( $header ),
				[
					'type' => 'FOOTER',
					'text' => $footer,
				],
				[
					'type' => 'BODY',
					'text' => $fields_modified,
					'example' => [
						'body_text' => [
							$body_text,
						],
					],
				],
			) ) );

			if ( 'Order Details Customer' === $this->get_class_type() ) {
				$components[]             = array(
					'type'    => 'BUTTONS',
					'buttons' => array( array( 'type' => 'ORDER_DETAILS', 'text' => 'Copy Pix code' ) ),
				);
				$return['display_format'] = 'ORDER_DETAILS';
			}

			$marketingButtons = $this->buildMarketingButtonsComponent();
			if ( $marketingButtons ) {
				$components[] = $marketingButtons;
			}

			$buttonsComponent = $this->prepareButtonsComponent(
				$buttons,
				$placeholders
			);

			if ($buttonsComponent) {
				$components[] = $buttonsComponent;
			}

			$return['category']   = $this->getCategory();
			$return['language']   = $language;
			$return['name']       = $name;
			$return['components'] = $components;

			return $return;
		}

		/**
		 * Builds a snapshot (JSON string) of the fields that matter for Meta sync detection.
		 * The frontend rebuilds the same snapshot from the current field values and compares
		 * strings directly — no hashing involved, kept as plain JSON for easy debugging.
		 *
		 * Two wp_json_encode() flags are required here because PHP's JSON encoding escapes
		 * things JS's JSON.stringify() never does — without them, any template text with
		 * accents/special characters or a "/" (ex: a button URL) would always compare as
		 * "unsynced" even when nothing changed:
		 * - JSON_UNESCAPED_UNICODE: non-ASCII characters (ex: "º" becomes º escaped).
		 * - JSON_UNESCAPED_SLASHES: forward slashes (ex: "/" becomes \/ escaped).
		 *
		 * @param array $fields Fields to consider, keyed by option name.
		 * @param array $relevant_keys Which keys from $fields are part of the snapshot.
		 */
		protected function compute_synced_snapshot( array $fields, array $relevant_keys ): string {
			$canonical = array();
			foreach ( $relevant_keys as $key ) {
				$canonical[ $key ] = $fields[ $key ] ?? '';
			}
			return wp_json_encode( $canonical, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		}

		/**
		 * Persists the synced snapshot for a template option key.
		 *
		 * @param string $option_key Option key that stores the synced snapshot (ex: whatsapp_template_new_order_customer_synced_hash).
		 * @param string $snapshot Snapshot computed with compute_synced_snapshot().
		 */
		protected function save_synced_hash( string $option_key, string $snapshot ): void {
			$options                = get_option( 'arraycodes_on_fields_free' );
			$options[ $option_key ] = $snapshot;
			update_option( 'arraycodes_on_fields_free', $options );
		}

		/**
		 * Returns the current synced snapshot, bootstrapping it from the currently saved
		 * fields if it has never been recorded yet (ex: template created/updated before this
		 * sync-detection feature existed). Without this, a template with no recorded baseline
		 * would always be reported as "unsynced" — or, if the frontend treats a missing
		 * baseline as trusted (current design), local edits made after that point would never
		 * be detected because no baseline ever gets created to compare against.
		 *
		 * @param array $fields Currently saved fields for this template, keyed by option name.
		 * @param array $relevant_keys Which keys from $fields are part of the snapshot.
		 * @param string $option_key Option key that stores the synced snapshot.
		 */
		protected function bootstrap_synced_hash_if_missing( array $fields, array $relevant_keys, string $option_key ): string {
			$existing = $fields[ $option_key ] ?? '';
			if ( $existing ) {
				return $existing;
			}

			$snapshot = $this->compute_synced_snapshot( $fields, $relevant_keys );
			$this->save_synced_hash( $option_key, $snapshot );
			return $snapshot;
		}

		/**
		 * Get_coupon_exist.
		 *
		 */
		protected function get_coupon_exist(): bool {
			return false;
		}

		/**
		 * Get_button_exist.
		 *
		 */
		protected function get_button_exist(): bool {
			return false;
		}

		/**
		 * BuildMarketingButtonsComponent.
		 *
		 */
		protected function buildMarketingButtonsComponent(): ?array {
			if ( 'MARKETING' !== $this->getCategory() ) {
				return null;
			}

			$urlText    = '';
			$urlUrl     = '';
			$urlExample = array();

			if ( 'Abandoned Cart Customer' === $this->get_class_type() ) {
				$urlText    = __( 'Recover Cart', 'arraycodes-order-notifications-woocommerce' );
				$urlUrl     = get_bloginfo( 'url' ) . '?recover_cart={{1}}';
				$urlExample = array( '4fb60dacc2538b28c414d1f7b1577b99' );
			} elseif ( 'Unpaid Order Customer' === $this->get_class_type() && $this->get_button_exist() ) {
				$urlText    = __( 'Pay Order', 'arraycodes-order-notifications-woocommerce' );
				$urlUrl     = get_bloginfo( 'url' ) . '/{{1}}';
				$urlExample = array( '4fb60dacc2538b28c414d1f7b1577b99' );
			} elseif ( 'Back In Stock Customer' === $this->get_class_type() ) {
				$urlText    = __( 'View product', 'arraycodes-order-notifications-woocommerce' );
				$urlUrl     = get_bloginfo( 'url' ) . '/{{1}}';
				$urlExample = array( 'slug-beanie' );
			}

			if ( $urlText && $urlUrl ) {
				$buttons = array(
					array( 'type' => 'URL', 'text' => $urlText, 'url' => $urlUrl, 'example' => $urlExample ),
				);
				if ( $this->get_coupon_exist() ) {
					$buttons[] = array( 'type' => 'COPY_CODE', 'example' => '250FF' );
				}
				return array( 'type' => 'BUTTONS', 'buttons' => $buttons );
			}

			if ( $this->get_coupon_exist() ) {
				return array( 'type' => 'BUTTONS', 'buttons' => array( array( 'type' => 'COPY_CODE', 'example' => '250FF' ) ) );
			}

			return null;
		}

		/**
		 * GetCategory.
		 *
		 */
		protected function getCategory(): string {
			return 'UTILITY';
		}

		/**
		 * GetHeaderComponent.
		 *
		 * @param string $header Header.
		 *
		 */
		protected function getHeaderComponent( string $header ): ?array {
			return [
				'type'   => 'HEADER',
				'format' => 'TEXT',
				'text'   => $header,
			];
		}

		/**
		 * Prepares a buttons component by processing and formatting button configurations.
		 *
		 * @param array $buttons The array of button configurations, each containing details such as type and text.
		 * @param array $placeholders The associative array of placeholder keys and their corresponding replacement values.
		 *
		 * @return array|null Returns an associative array with the prepared buttons data if valid buttons exist.
		 *                    Returns null if no valid buttons are provided.
		 */
		protected function prepareButtonsComponent( array $buttons, array $placeholders): ?array {
			if (empty($buttons)) {
				return null;
			}

			$preparedButtons = [];

			foreach ($buttons as $button) {
				if (empty($button['type']) || empty($button['text'])) {
					continue;
				}

				if ('visit_website' !== $button['type']) {
					continue;
				}

				$rawUrl = $button['url'] ?? '';
				if (!$rawUrl) {
					continue;
				}

				/*
				 * 1. Resolve {{site_url}} primeiro (não entra como variável)
				 */
				$baseUrl = rtrim(get_bloginfo('url'), '/');
				$url     = str_replace('{{site_url}}', $baseUrl, $rawUrl);

				/*
				 * 2. Agora processa SOMENTE placeholders dinâmicos
				 */
				$example = [];
				$counter = 1;

				$url = preg_replace_callback(
					'/{{(.*?)}}/',
					function ( $matches) use ( &$counter, &$example, $placeholders) {
						$key = $matches[1];

						if (!isset($placeholders[$key])) {
							return '';
						}

						$example[] = $placeholders[$key];
						return '{{' . ( $counter++ ) . '}}';
					},
					$url
				);

				$preparedButton = [
					'type' => 'URL',
					'text' => $button['text'],
					'url'  => $url,
				];

				/*
				 * 3. Só adiciona example se for dynamic
				 */
				if (!empty($example)) {
					$preparedButton['example'] = $example;
				}

				$preparedButtons[] = $preparedButton;
			}

			if (empty($preparedButtons)) {
				return null;
			}

			return [
				'type'    => 'BUTTONS',
				'buttons' => $preparedButtons,
			];
		}

		abstract public function get_class_type(): string;
		abstract public function create_new_order( $fields ): array;
		abstract public function update_new_order( $fields ): array;
		abstract public function delete_new_order( $fields ): array;
		abstract public function get_order(): array;

	}
endif;
