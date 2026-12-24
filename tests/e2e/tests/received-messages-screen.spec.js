import { test, expect } from '@playwright/test';
import {
	OPTION,
	openPluginAdminPage,
	goToNavItem,
	openMessageForm,
	fillTemplateFields,
	saveAndExpectSnackbar,
	receiveWhatsAppMessage,
} from './helpers.js';

/**
 * Received Messages screen: scroll preservation, local unread-badge clearing and loading only when needed.
 *
 * Bugs fixed in 1.1.1 (same as the paid plugin 4.4.0):
 * - openViewMessage() changed a key that reloads the list, so the Spinner replaced the list in the DOM and
 *   the scroll position was lost.
 * - The search debounce also ran when the screen opened, reloading the list and the open conversation 400 ms
 *   later.
 * - Saving any setting sent the lists loaded on screen (contact data) with the settings.
 *
 * Tests 1, 2, 4 and 5 use real webhook messages (unique waIds). Test 3 mocks the list endpoint to return 25
 * items without touching the database.
 */

const stamp = Date.now();
const waIdFor = ( n ) => `5511${ String( stamp ).slice( -6 ) }${ n }0`;

async function openReceivedMessages( page ) {
	await openPluginAdminPage( page );
	await goToNavItem( page, 'View Messages' );
	await expect( page.locator( '.whatsapp-sidebar' ) ).toBeVisible();
}

/** Counts how many times GET /get-messages (the list endpoint) is called. */
async function trackListRefetches( page ) {
	let count = 0;
	await page.route(
		( url ) =>
			url.toString().includes( '/v1/get-messages?' ) &&
			! url.toString().includes( 'by-id' ),
		( route ) => {
			count++;
			route.continue();
		}
	);
	return { getCount: () => count };
}

test( 'opening a conversation does not trigger a list reload', async ( { page, request } ) => {
	const name = `E2E RM No Reload ${ stamp }`;
	await receiveWhatsAppMessage( request, { waId: waIdFor( 1 ), name, text: 'hello' } );
	await openReceivedMessages( page );

	const item = page.locator( '.whatsapp-conversation-item' ).filter( { hasText: name } );
	await expect( item ).toBeVisible();

	// Start counting after the initial load is already on screen (and past the search debounce).
	await page.waitForTimeout( 1000 );
	const tracker = await trackListRefetches( page );

	await item.click();
	await expect( page.locator( '.whatsapp-conversation-header' ) ).toBeVisible();

	expect( tracker.getCount() ).toBe( 0 );
} );

test( 'unread dot is cleared immediately on click without reloading the list', async ( { page, request } ) => {
	const name = `E2E RM Unread ${ stamp }`;
	await receiveWhatsAppMessage( request, { waId: waIdFor( 2 ), name, text: 'you have a new message' } );
	await openReceivedMessages( page );

	const item = page.locator( '.whatsapp-conversation-item' ).filter( { hasText: name } );
	await expect( item ).toBeVisible();
	await expect( item.locator( '.whatsapp-unread-dot' ) ).toBeVisible();

	await page.waitForTimeout( 1000 );
	const tracker = await trackListRefetches( page );

	await item.click();
	await expect( page.locator( '.whatsapp-conversation-header' ) ).toBeVisible();

	// Badge cleared locally: no reload needed.
	await expect( item.locator( '.whatsapp-unread-dot' ) ).not.toBeVisible();
	expect( tracker.getCount() ).toBe( 0 );
} );

test( 'sidebar scrollTop is unchanged after clicking a conversation', async ( { page } ) => {
	let listFetchCount = 0;
	await page.route(
		( url ) => url.toString().includes( '/v1/get-messages?' ) && ! url.toString().includes( 'by-id' ),
		async ( route ) => {
			listFetchCount++;
			const items = Array.from( { length: 25 }, ( _, i ) => ( {
				wa_id: `990000${ String( i ).padStart( 6, '0' ) }`,
				user_name: `Scroll Test ${ i + 1 }`,
				date_time: '2026-12-21 10:00:00',
				message: 'hello',
				has_unread_user_message: '0',
			} ) );
			await route.fulfill( {
				status: 200,
				contentType: 'application/json',
				body: JSON.stringify( { result: { messages: items, total_messages: 25 } } ),
			} );
		}
	);
	await page.route(
		( url ) => url.toString().includes( '/v1/get-messages-by-id' ),
		async ( route ) => {
			await route.fulfill( {
				status: 200,
				contentType: 'application/json',
				body: JSON.stringify( { result: [] } ),
			} );
		}
	);

	await openReceivedMessages( page );

	const sidebar = page.locator( '.whatsapp-conversation-list' );
	await expect( sidebar.locator( '.whatsapp-conversation-item' ).first() ).toBeVisible();

	await sidebar.evaluate( ( el ) => {
		el.scrollTop = el.scrollHeight;
	} );
	const scrollBefore = await sidebar.evaluate( ( el ) => el.scrollTop );
	expect( scrollBefore ).toBeGreaterThan( 0 );

	await sidebar.locator( '.whatsapp-conversation-item' ).last().click();
	await expect( sidebar.locator( '.whatsapp-conversation-item' ).last() ).toHaveClass( /is-active/ );

	// No DOM destroy/recreate happened: the scroll position is the same.
	const scrollAfter = await sidebar.evaluate( ( el ) => el.scrollTop );
	expect( scrollAfter ).toBe( scrollBefore );

	// The list was fetched exactly once (the initial load), not again on click.
	expect( listFetchCount ).toBe( 1 );
} );

test( 'saving a setting does not send the loaded lists', async ( { page, request } ) => {
	const waId = waIdFor( 4 );
	const name = `E2E RM Private ${ stamp }`;
	await receiveWhatsAppMessage( request, { waId, name, text: 'private message' } );

	// Loads every list of the screen: conversations, thread and contact orders.
	await openReceivedMessages( page );
	await page.locator( '.whatsapp-conversation-item' ).filter( { hasText: name } ).click();
	await expect( page.locator( '.div-message' ) ).toContainText( 'private message' );
	await page.getByRole( 'button', { name: 'Orders', exact: true } ).click();
	await expect( page.locator( '.whatsapp-orders-empty' ) ).toBeVisible();

	const settingsSaved = page.waitForRequest(
		( req ) => req.method() !== 'GET' && decodeURIComponent( req.url() ).includes( '/wp/v2/settings' )
	);
	await goToNavItem( page, 'New Order Seller' );
	await openMessageForm( page );
	await fillTemplateFields( page, { body: `E2E lists - ${ Date.now() }` } );
	await saveAndExpectSnackbar( page );

	const payload = ( await settingsSaved ).postData();
	const saved = JSON.parse( payload )[ OPTION ];
	expect( saved ).toHaveProperty( 'whatsapp_template_new_order_body' );
	expect(
		Object.keys( saved ).filter( ( key ) => /^whatsapp_(total_)?(received_|contact_orders)/.test( key ) )
	).toEqual( [] );
	expect( payload ).not.toContain( waId );
	expect( payload ).not.toContain( name );
} );

test( 'the list loads once on open and once per search', async ( { page, request } ) => {
	const waId = waIdFor( 5 );
	const name = `E2E RM Load Once ${ stamp }`;
	await receiveWhatsAppMessage( request, { waId, name, text: 'hello' } );
	const tracker = await trackListRefetches( page );
	let threadLoads = 0;
	page.on( 'request', ( req ) => {
		if ( req.url().includes( '/v1/get-messages-by-id' ) ) {
			threadLoads++;
		}
	} );

	await openReceivedMessages( page );
	const item = page.locator( '.whatsapp-conversation-item' ).filter( { hasText: name } );
	await item.click();
	await expect( page.locator( '.div-message' ) ).toContainText( 'hello' );
	// Past the 400 ms search debounce.
	await page.waitForTimeout( 1000 );
	expect( tracker.getCount() ).toBe( 1 );
	expect( threadLoads ).toBe( 1 );

	const searched = page.waitForResponse( ( res ) => res.url().includes( `search=${ waId }` ) );
	await page.locator( '.whatsapp-sidebar input' ).first().fill( waId );
	await searched;
	await expect( item ).toBeVisible();
	await page.waitForTimeout( 1000 );
	expect( tracker.getCount() ).toBe( 2 );
	expect( threadLoads ).toBe( 1 );
} );
