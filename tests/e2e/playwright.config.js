import { defineConfig, devices } from '@playwright/test';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const __dirname = path.dirname( fileURLToPath( import.meta.url ) );

/**
 * E2E suite of the admin screens. It runs against the wp-env development site
 * (http://localhost:8888, admin / password), prepared by `npm run test:e2e:setup`.
 * Override with E2E_BASE_URL / E2E_ADMIN_USER / E2E_ADMIN_PASSWORD.
 */
export default defineConfig( {
	testDir: './tests',
	forbidOnly: !! process.env.CI,
	retries: 0,
	fullyParallel: false,
	workers: 1,
	globalSetup: './global-setup.js',
	reporter: [ [ 'list' ], [ 'html', { open: 'never', outputFolder: './results/html' } ] ],
	outputDir: './results/artifacts',
	use: {
		baseURL: process.env.E2E_BASE_URL || 'http://localhost:8888',
		storageState: path.join( __dirname, '.runtime', 'storage-state.json' ),
		screenshot: 'only-on-failure',
		trace: 'retain-on-failure',
	},
	projects: [ { name: 'chromium', use: { ...devices[ 'Desktop Chrome' ] } } ],
} );
