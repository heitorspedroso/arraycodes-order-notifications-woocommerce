/**
 * Shared helpers for the specs. The plugin UI is a WooCommerce Admin React SPA
 * (wp-admin/admin.php?page=wc-admin&path=/arraycodes-order-notifications-woocommerce); the left
 * navigation changes React state only, so there is no URL change to wait for.
 */
import { expect } from '@playwright/test';
import crypto from 'node:crypto';

export const OPTION = 'arraycodes_on_fields_free';
export const APP_SECRET = 'e2e-app-secret';

export async function openPluginAdminPage( page ) {
	await page.goto(
		'/wp-admin/admin.php?page=wc-admin&path=/arraycodes-order-notifications-woocommerce'
	);
	await expect(
		page.getByRole( 'button', { name: 'Settings', exact: true } ).first()
	).toBeVisible();
}

/** Clicks a left-nav item by its exact label. */
export async function goToNavItem( page, navLabel ) {
	await page.getByRole( 'button', { name: navLabel, exact: true } ).click();
}

/** Opens the "Create Message" / "Edit Message" form of a template. */
export async function openMessageForm( page ) {
	await page
		.getByRole( 'button', { name: /Create Message|Edit Message/ } )
		.click();
}

export async function fillTemplateFields( page, { header, footer, body } ) {
	if ( header !== undefined ) {
		await page.getByLabel( 'Header (Optional)', { exact: true } ).fill( header );
	}
	if ( footer !== undefined ) {
		await page.getByLabel( 'Footer (Optional)', { exact: true } ).fill( footer );
	}
	if ( body !== undefined ) {
		await page.getByLabel( 'Body', { exact: true } ).fill( body );
	}
}

/**
 * Clicks "Save" and waits for the success snackbar. If PUT /wp/v2/settings fails (for example a
 * store key missing from the PHP schema, which rejects the save of every template at once), no
 * success snackbar renders and this assertion fails.
 */
export async function saveAndExpectSnackbar( page, successText = 'Message saved!' ) {
	await page.getByRole( 'button', { name: 'Save', exact: true } ).click();
	await expect(
		page.locator( '.components-snackbar__content' ).filter( { hasText: successText } )
	).toBeVisible();
}

async function restNonce( page ) {
	return page.evaluate( () => window.wpApiSettings?.nonce );
}

/** The plugin's whole settings object, read with the browser session (cookie + REST nonce). */
export async function getPluginFields( page ) {
	const nonce = await restNonce( page );
	const res = await page.request.get( '/wp-json/wp/v2/settings', {
		headers: nonce ? { 'X-WP-Nonce': nonce } : {},
	} );
	if ( ! res.ok() ) {
		throw new Error( `Failed to read plugin settings: ${ res.status() } ${ await res.text() }` );
	}
	return ( await res.json() )[ OPTION ] || {};
}

/** Confirms a save really persisted, reading the value back from the database. */
export async function expectFieldPersisted( page, fieldKey, expectedValue ) {
	const fields = await getPluginFields( page );
	expect( fields[ fieldKey ] ).toBe( expectedValue );
}

/**
 * Sends a received WhatsApp text message to the webhook, signed with the App Secret like Meta does.
 */
export async function receiveWhatsAppMessage( request, { waId, name, text } ) {
	const body = JSON.stringify( {
		object: 'whatsapp_business_account',
		entry: [
			{
				id: '111',
				changes: [
					{
						field: 'messages',
						value: {
							messaging_product: 'whatsapp',
							metadata: { display_phone_number: '5511900000000', phone_number_id: '222' },
							contacts: [ { profile: { name }, wa_id: waId } ],
							messages: [
								{
									from: waId,
									id: `wamid.E2E${ Date.now() }${ waId }`,
									timestamp: String( Math.floor( Date.now() / 1000 ) ),
									type: 'text',
									text: { body: text },
								},
							],
						},
					},
				],
			},
		],
	} );
	const signature =
		'sha256=' + crypto.createHmac( 'sha256', APP_SECRET ).update( body ).digest( 'hex' );

	const res = await request.post(
		'/wp-json/arraycodes-order-notifications-woocommerce/v1/webhook',
		{ data: body, headers: { 'content-type': 'application/json', 'x-hub-signature-256': signature } }
	);
	expect( res.status() ).toBe( 200 );
}
