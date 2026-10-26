/**
 * External dependencies
 */
import { Button } from '@wordpress/components';
import { SectionHeader } from '@woocommerce/components';
import { __ } from '@wordpress/i18n';

/**
 * Internal dependencies
 */
import PremiumLink from './premium-link';

const PageFormCampaigns = () => (
	<div className="my-gutenberg-form">
		<SectionHeader
			title={ __(
				'Campaigns',
				'arraycodes-order-notifications-woocommerce'
			) }
		/>
		<div className="premium-function">
			<PremiumLink />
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
								'Status',
								'arraycodes-order-notifications-woocommerce'
							) }
						</td>
						<td>
							{ __(
								'Template',
								'arraycodes-order-notifications-woocommerce'
							) }
						</td>
						<td>
							{ __(
								'Created',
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
			<div className="form-fields-button">
				<Button variant="primary" disabled>
					{ __(
						'New campaign',
						'arraycodes-order-notifications-woocommerce'
					) }
				</Button>
			</div>
		</div>
	</div>
);
export default PageFormCampaigns;
