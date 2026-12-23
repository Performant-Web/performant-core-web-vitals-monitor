import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { collectBlocker } from './utils/debug-log';

const SCREEN = 'tools.php?page=performant-core-web-vitals-monitor';
const SLUG = 'performant-core-web-vitals-monitor';

test.describe( 'Screen', () => {
	test.beforeEach( async ( { requestUtils } ) => {
		await requestUtils.activatePlugin( SLUG ).catch( () => {} );
	} );

	test( 'the switch runs Test and the collect request carries no cookie', async ( { admin, page } ) => {
		await admin.visitAdminPage( SCREEN );
		let cookie: string | undefined = 'unset';
		page.on( 'request', ( request ) => {
			if ( request.url().includes( 'performant-vitals' ) && request.url().includes( 'collect' ) ) {
				cookie = request.headers()[ 'cookie' ];
			}
		} );
		await page.getByLabel( 'Measure real visitors' ).check();
		await page.getByRole( 'button', { name: 'Save' } ).first().click();
		await expect( page.getByText( 'The measurement address answers.' ) ).toBeVisible();
		expect( cookie ).toBeUndefined();
	} );

	test( 'a blocked collect address is reported and measuring stays on', async ( { admin, page } ) => {
		collectBlocker( true );
		try {
			await admin.visitAdminPage( SCREEN );
			await page.getByLabel( 'Measure real visitors' ).check();
			await page.getByRole( 'button', { name: 'Save' } ).first().click();
			await expect( page.getByText( "Visitors' browsers can't reach the measurement address (403)" ) ).toBeVisible();
			await page.reload();
			await expect( page.getByLabel( 'Measure real visitors' ) ).toBeChecked();
		} finally {
			collectBlocker( false );
		}
	} );
} );
