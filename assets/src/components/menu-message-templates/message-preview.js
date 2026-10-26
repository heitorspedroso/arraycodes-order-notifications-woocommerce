/**
 * External dependencies
 */
import { Icon } from '@wordpress/components';
import { image as imageIcon, link, copy } from '@wordpress/icons';
import { __ } from '@wordpress/i18n';

/**
 * Internal dependencies
 */
import '../../scss/message-preview-arraycodes-order-notifications-woocommerce.scss';

const BUTTON_ICONS = {
	link,
	copy,
};

const MessagePreview = ( {
	headerType = 'text',
	header = '',
	body = '',
	footer = '',
	buttons = [],
} ) => {
	const hasHeader = headerType !== 'none' && !! header;

	return (
		<div className="message-preview-arraycodes-order-notifications-woocommerce">
			<div className="message-preview-arraycodes-order-notifications-woocommerce__topbar">
				<span className="message-preview-arraycodes-order-notifications-woocommerce__topbar-avatar" />
				<span className="message-preview-arraycodes-order-notifications-woocommerce__topbar-name">
					{ __( 'Business Name', 'arraycodes-order-notifications-woocommerce' ) }
				</span>
			</div>
			<div className="message-preview-arraycodes-order-notifications-woocommerce__chat-bg">
				<div className="message-preview-arraycodes-order-notifications-woocommerce__bubble">
					{ hasHeader && headerType === 'image' && (
						<div className="message-preview-arraycodes-order-notifications-woocommerce__header-image">
							<Icon icon={ imageIcon } size={ 28 } />
						</div>
					) }
					{ hasHeader && headerType === 'text' && (
						<div className="message-preview-arraycodes-order-notifications-woocommerce__header-text">
							{ header }
						</div>
					) }
					<div className="message-preview-arraycodes-order-notifications-woocommerce__body">
						{ body ||
							__(
								'Your message text will appear here…',
								'arraycodes-order-notifications-woocommerce'
							) }
					</div>
					{ !! footer && (
						<div className="message-preview-arraycodes-order-notifications-woocommerce__footer">
							{ footer }
						</div>
					) }
					<div className="message-preview-arraycodes-order-notifications-woocommerce__meta">
						<span className="message-preview-arraycodes-order-notifications-woocommerce__time">
							12:00
						</span>
						<span className="message-preview-arraycodes-order-notifications-woocommerce__checks">
							✓✓
						</span>
					</div>
				</div>
				{ buttons.length > 0 && (
					<div className="message-preview-arraycodes-order-notifications-woocommerce__buttons">
						{ buttons.map( ( button, index ) => (
							<div
								className="message-preview-arraycodes-order-notifications-woocommerce__button"
								key={ index }
							>
								{ BUTTON_ICONS[ button.icon ] && (
									<Icon
										icon={ BUTTON_ICONS[ button.icon ] }
										size={ 16 }
									/>
								) }
								{ button.icon === 'phone' && (
									<span className="dashicons dashicons-phone" />
								) }
								<span>{ button.label }</span>
							</div>
						) ) }
					</div>
				) }
			</div>
		</div>
	);
};

export default MessagePreview;