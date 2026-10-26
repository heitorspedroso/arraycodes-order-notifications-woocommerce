import { chromium } from '@playwright/test';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const __dirname = path.dirname( fileURLToPath( import.meta.url ) );

/**
 * Logs into wp-admin once and saves the session, so every spec starts already authenticated
 * (the plugin UI lives entirely inside wp-admin).
 */
export default async function globalSetup( config ) {
	const { baseURL } = config.projects[ 0 ].use;
	const browser = await chromium.launch();
	const page = await browser.newPage( { baseURL } );

	await page.goto( '/wp-login.php' );
	await page.fill( '#user_login', process.env.E2E_ADMIN_USER || 'admin' );
	await page.fill( '#user_pass', process.env.E2E_ADMIN_PASSWORD || 'password' );
	await page.click( '#wp-submit' );
	await page.waitForURL( '**/wp-admin/**' );

	const storagePath = path.join( __dirname, '.runtime', 'storage-state.json' );
	fs.mkdirSync( path.dirname( storagePath ), { recursive: true } );
	await page.context().storageState( { path: storagePath } );

	await browser.close();
}
