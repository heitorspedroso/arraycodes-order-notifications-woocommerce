/**
 * External dependencies
 */
import { SelectControl, TextControl } from '@wordpress/components';
import { SectionHeader } from '@woocommerce/components';
import { __ } from '@wordpress/i18n';

/**
 * Internal dependencies
 */
import PremiumLink from './premium-link';

const PageFormContacts = () => {
	const allLabel = __( 'All', 'arraycodes-order-notifications-woocommerce' );

	return (
		<div className="my-gutenberg-form">
			<SectionHeader
				title={ __(
					'Contacts',
					'arraycodes-order-notifications-woocommerce'
				) }
			/>
			<div className="premium-function">
				<PremiumLink />
				<TextControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					label={ __(
						'Search',
						'arraycodes-order-notifications-woocommerce'
					) }
					placeholder={ __(
						'Search by name or phone',
						'arraycodes-order-notifications-woocommerce'
					) }
					value=""
					onChange={ () => {} }
					disabled
				/>
				<SelectControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					label={ __(
						'Source',
						'arraycodes-order-notifications-woocommerce'
					) }
					options={ [ { label: allLabel, value: '' } ] }
					disabled
				/>
				<SelectControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					label={ __(
						'Opt-in',
						'arraycodes-order-notifications-woocommerce'
					) }
					options={ [ { label: allLabel, value: '' } ] }
					disabled
				/>
				<table className="wp-list-table widefat fixed striped table-view-list">
					<thead>
						<tr>
							<td>
								{ __(
									'Name',
									'arraycodes-order-notifications-woocommerce'
								) }
							</td>
							<td>
								{ __(
									'Phone',
									'arraycodes-order-notifications-woocommerce'
								) }
							</td>
							<td>
								{ __(
									'Sources',
									'arraycodes-order-notifications-woocommerce'
								) }
							</td>
							<td>
								{ __(
									'Opt-in',
									'arraycodes-order-notifications-woocommerce'
								) }
							</td>
							<td>
								{ __(
									'Opt-in date',
									'arraycodes-order-notifications-woocommerce'
								) }
							</td>
							<td>
								{ __(
									'Actions',
									'arraycodes-order-notifications-woocommerce'
								) }
							</td>
						</tr>
					</thead>
				</table>
			</div>
		</div>
	);
};
export default PageFormContacts;
