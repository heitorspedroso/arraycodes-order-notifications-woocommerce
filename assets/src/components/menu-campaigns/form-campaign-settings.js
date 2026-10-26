/**
 * External dependencies
 */
import { Button, TextareaControl, TextControl } from '@wordpress/components';
import { SectionHeader } from '@woocommerce/components';
import { __ } from '@wordpress/i18n';

/**
 * Internal dependencies
 */
import PremiumLink from './premium-link';

const PageFormCampaignSettings = () => (
	<div className="my-gutenberg-form">
		<SectionHeader
			title={ __(
				'Campaign settings',
				'arraycodes-order-notifications-woocommerce'
			) }
		/>
		<div className="premium-function">
			<PremiumLink />
			<TextControl
				__next40pxDefaultSize
				__nextHasNoMarginBottom
				label={ __(
					'Extra opt-out keywords',
					'arraycodes-order-notifications-woocommerce'
				) }
				help={ __(
					'When a customer sends a message with only one of these words, they stop receiving campaigns.',
					'arraycodes-order-notifications-woocommerce'
				) }
				value=""
				onChange={ () => {} }
				disabled
			/>
			<TextareaControl
				__nextHasNoMarginBottom
				label={ __(
					'Opt-out confirmation message',
					'arraycodes-order-notifications-woocommerce'
				) }
				help={ __(
					'Sent to the customer after they opt out by button or keyword.',
					'arraycodes-order-notifications-woocommerce'
				) }
				rows={ 3 }
				value=""
				onChange={ () => {} }
				disabled
			/>
			<div className="form-fields-button">
				<Button variant="primary" disabled>
					{ __(
						'Save',
						'arraycodes-order-notifications-woocommerce'
					) }
				</Button>
			</div>
		</div>
	</div>
);
export default PageFormCampaignSettings;
