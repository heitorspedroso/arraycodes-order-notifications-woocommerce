/**
 * External dependencies
 */
import { SectionHeader } from '@woocommerce/components';
import { __ } from '@wordpress/i18n';

const About = () => {
	return (
		<div className="my-gutenberg-form">
			<SectionHeader
				title={__('About', 'arraycodes-order-notifications-woocommerce')}
			/>
			<p>
				1.1.1 - 2026-12-23
				<br />
				* Fix: The block checkout no longer loads a workaround script meant only for WooCommerce 9.1.4 and older
				<br />
				* Fix: Security improvements: the plugin screens and routes now require the Manage WooCommerce permission, and received media is downloaded more safely
				<br />
				* Fix: Opening a conversation in Received Messages no longer reloads the list and loses the scroll position, and the unread badge clears right away
				<br />
				* Fix: Received Messages lists now have a 100-item cap per page to prevent overloaded queries
				<br />
				* Fix: Saving settings no longer stores a copy of the Received Messages lists in the plugin settings, and existing copies are removed
				<br />
				* Fix: Database tables are only created when missing, so updates no longer log database errors for existing tables
				<br />
				* Support: Support -&gt; WP 7.2 WC 11.4.1
				<br />
				<br />
				<br />
				1.1.0 - 2026-10-26
				<br />
				* New: Live WhatsApp-style preview while editing the New Order messages
				<br />
				* New: Sync status badge on the New Order messages, showing when local changes haven't been sent to Meta yet
				<br />
				* New: Search by name or phone in Received Messages
				<br />
				* New: Two-column WhatsApp-style layout for Received Messages, with the customer's orders shown inside the conversation
				<br />
				* New: Quick reply button messages are now received and shown in Received Messages
				<br />
				* Fix: Customer phone number now gets the country code from the billing country
				<br />
				* Fix: Fatal error when a request to Meta failed with a network error
				<br />
				* Fix: Phone number ID is validated against every number of the WhatsApp Business Account
				<br />
				* Fix: Received messages are now saved with the time reported by WhatsApp
				<br />
				* Fix: Deleting a message template from the API always failed with a security error
				<br />
				* Fix: Critical error instead of a security error when a request had an invalid nonce
				<br />
				* Support: Support -&gt; WP 7.1.3 WC 11.2.1
				<br />
				<br />
				1.0.0 - 2026-04-10
				<br />
				* First release
				<br />
				* Support: Support -&gt; WP 6.9.4 WC 10.6.2
				<br />
				<br />
			</p>
		</div>
	);
};
export default About;
