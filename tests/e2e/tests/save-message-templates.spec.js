import { test } from '@playwright/test';
import {
	openPluginAdminPage,
	goToNavItem,
	openMessageForm,
	fillTemplateFields,
	saveAndExpectSnackbar,
	expectFieldPersisted,
} from './helpers.js';

/**
 * Both templates share the same save mechanic: openMessageForm -> fill -> "Save" -> saveSettings()
 * -> PUT /wp/v2/settings -> "Message saved!" snackbar. That path broke for every template at once
 * when a JS-only key (`whatsapp_contact_orders`) was added to the Redux store without being
 * registered in the PHP settings schema (`additionalProperties: false`).
 */
const templates = [
	{
		navLabel: 'New Order Seller',
		bodyField: 'whatsapp_template_new_order_body',
	},
	{
		navLabel: 'New Order Customer',
		bodyField: 'whatsapp_template_new_order_customer_body',
	},
];

for ( const { navLabel, bodyField } of templates ) {
	test( `saves the "${ navLabel }" template`, async ( { page } ) => {
		const body = `E2E test body - ${ navLabel } - ${ Date.now() }`;

		await openPluginAdminPage( page );
		await goToNavItem( page, navLabel );
		await openMessageForm( page );
		await fillTemplateFields( page, { body } );
		await saveAndExpectSnackbar( page );

		await expectFieldPersisted( page, bodyField, body );
	} );
}
