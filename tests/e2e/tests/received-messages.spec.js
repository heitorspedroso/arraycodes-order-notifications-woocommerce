import { test, expect } from '@playwright/test';
import { openPluginAdminPage, goToNavItem, receiveWhatsAppMessage } from './helpers.js';

const stamp = Date.now();
const MARIA = { waId: `5511${ String( stamp ).slice( -8 ) }`, name: `E2E Maria ${ stamp }`, text: 'Hello from Maria' };
const JOAO = { waId: `5521${ String( stamp ).slice( -8 ) }`, name: `E2E Joao ${ stamp }`, text: 'Hello from Joao' };

test.beforeAll( async ( { playwright, baseURL } ) => {
	const request = await playwright.request.newContext( { baseURL } );
	await receiveWhatsAppMessage( request, MARIA );
	await receiveWhatsAppMessage( request, JOAO );
	await request.dispose();
} );

async function openReceivedMessages( page ) {
	await openPluginAdminPage( page );
	await goToNavItem( page, 'View Messages' );
	await expect( page.getByPlaceholder( 'Search by name or phone' ) ).toBeVisible();
}

test( 'lists the received conversations', async ( { page } ) => {
	await openReceivedMessages( page );

	await expect( page.locator( '.whatsapp-conversation-item', { hasText: MARIA.name } ) ).toBeVisible();
	await expect( page.locator( '.whatsapp-conversation-item', { hasText: JOAO.name } ) ).toBeVisible();
} );

test( 'searches conversations by name and by phone', async ( { page } ) => {
	await openReceivedMessages( page );
	const search = page.getByPlaceholder( 'Search by name or phone' );
	const maria = page.locator( '.whatsapp-conversation-item', { hasText: MARIA.name } );
	const joao = page.locator( '.whatsapp-conversation-item', { hasText: JOAO.name } );

	await search.fill( `E2E Maria ${ stamp }` );
	await expect( maria ).toBeVisible();
	await expect( joao ).toHaveCount( 0 );

	await search.fill( JOAO.waId );
	await expect( joao ).toBeVisible();
	await expect( maria ).toHaveCount( 0 );

	await search.fill( 'no-such-contact-xyz' );
	await expect( page.locator( '.whatsapp-conversation-item' ) ).toHaveCount( 0 );
} );

test( 'opens a conversation, shows its orders tab and keeps replying locked', async ( { page } ) => {
	await openReceivedMessages( page );
	await page.getByPlaceholder( 'Search by name or phone' ).fill( MARIA.waId );
	await page.locator( '.whatsapp-conversation-item', { hasText: MARIA.name } ).click();

	const panel = page.locator( '.whatsapp-conversation-panel' );
	await expect( panel.locator( '.div-message' ) ).toContainText( MARIA.text );

	// Replying is a Premium feature: the upsell is shown and the controls are disabled.
	await expect( panel.getByRole( 'link', { name: /Unlock with Premium/ } ) ).toBeVisible();
	await expect( panel.getByRole( 'textbox', { name: 'Enter your message' } ) ).toBeDisabled();

	await panel.getByRole( 'button', { name: 'Orders' } ).click();
	await expect( panel.locator( '.whatsapp-orders-view' ) ).toContainText( 'No orders linked to this contact yet.' );
} );
