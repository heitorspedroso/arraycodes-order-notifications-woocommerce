import { test, expect } from '@playwright/test';
import { openPluginAdminPage, goToNavItem } from './helpers.js';

/**
 * Screens that exist only in the Premium plugin: they must show the upsell and be inert (nothing to
 * edit, nothing sent to Meta).
 */
const premiumScreens = [
	{ navLabel: 'Update Order Status Customer' },
	{ navLabel: 'Abandoned Cart Customer' },
	{ navLabel: 'Unpaid Order Customer' },
	{ navLabel: 'Auto-reply Message' },
	{ navLabel: 'View Requests' },
	{ navLabel: 'Out of stock Message' },
	{ navLabel: 'Back in Stock Message' },
	{ navLabel: 'Review Message' },
	{ navLabel: 'Contacts', heading: 'Contacts' },
	{ navLabel: 'Campaigns', heading: 'Campaigns', index: 1 },
	{ navLabel: 'Settings', heading: 'Campaign settings', index: 1 },
];

for ( const { navLabel, heading, index } of premiumScreens ) {
	test( `"${ navLabel }"${ heading ? ` (${ heading })` : '' } shows the Premium upsell`, async ( { page } ) => {
		const mutations = [];
		page.on( 'request', ( req ) => {
			if ( req.method() !== 'GET' && req.url().includes( 'arraycodes-order-notifications-woocommerce/v1' ) ) {
				mutations.push( req.url() );
			}
		} );

		await openPluginAdminPage( page );
		await page
			.getByRole( 'button', { name: navLabel, exact: true } )
			.nth( index || 0 )
			.click();

		if ( heading ) {
			await expect(
				page.locator( '.woocommerce-section-header__title', { hasText: heading } )
			).toBeVisible();
		}
		const upsell = page.getByRole( 'link', { name: /Unlock with Premium/ } ).first();
		await expect( upsell ).toBeVisible();
		await expect( upsell ).toHaveAttribute( 'href', /woocommerce\.com\/products\/notifications-with-whatsapp/ );
		expect( mutations ).toEqual( [] );
	} );
}
