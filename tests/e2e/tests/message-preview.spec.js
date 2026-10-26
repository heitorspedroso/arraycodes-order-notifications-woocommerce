import { test, expect } from '@playwright/test';
import { openPluginAdminPage, goToNavItem, openMessageForm, fillTemplateFields } from './helpers.js';

const templates = [ 'New Order Seller', 'New Order Customer' ];

for ( const navLabel of templates ) {
	test( `shows a live preview while editing "${ navLabel }"`, async ( { page } ) => {
		const body = `Preview text ${ Date.now() }`;

		await openPluginAdminPage( page );
		await goToNavItem( page, navLabel );
		await openMessageForm( page );

		const preview = page.locator( '.form-fields-preview' );
		await expect( preview ).toBeVisible();

		await fillTemplateFields( page, { body, footer: 'Footer preview' } );
		await expect( preview ).toContainText( body );
		await expect( preview ).toContainText( 'Footer preview' );
	} );
}
