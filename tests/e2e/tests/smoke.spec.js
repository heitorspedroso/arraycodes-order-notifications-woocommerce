import { test, expect } from '@playwright/test';
import { openPluginAdminPage } from './helpers.js';

test( 'opens the admin page without failed requests', async ( { page } ) => {
	const failed = [];
	page.on( 'response', ( res ) => {
		if ( res.url().includes( 'arraycodes-order-notifications-woocommerce' ) && res.status() >= 400 ) {
			failed.push( `${ res.status() } ${ res.url() }` );
		}
	} );
	await openPluginAdminPage( page );
	await page.waitForLoadState( 'networkidle' );
	expect( failed ).toEqual( [] );
} );
