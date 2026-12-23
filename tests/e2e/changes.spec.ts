import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { testsCli } from './utils/debug-log';

const SCREEN = 'tools.php?page=performant-core-web-vitals-monitor&tab=changes';
const SLUG = 'performant-core-web-vitals-monitor';

test.describe( 'Changes tab', () => {
	test.beforeEach( async ( { requestUtils } ) => {
		await requestUtils.activatePlugin( SLUG ).catch( () => {} );
		testsCli( 'wp eval \'global $wpdb; $wpdb->query( "DELETE FROM " . \\Performant\\CoreWebVitalsMonitor\\Lifecycle::table( "changes" ) );\'' );
	} );

	test( 'add a note, see it under its date, delete it', async ( { admin, page } ) => {
		await admin.visitAdminPage( SCREEN );
		await expect( page.getByText( 'No changes recorded yet.' ) ).toBeVisible();

		const yesterday = new Date( Date.now() - 86400000 ).toISOString().slice( 0, 10 );
		await page.getByLabel( 'Date' ).fill( yesterday );
		await page.getByLabel( 'Note', { exact: true } ).fill( 'moved to the new host' );
		await page.getByRole( 'button', { name: 'Add note' } ).click();
		await expect( page.getByText( 'Note added.' ) ).toBeVisible();
		await expect( page.getByText( 'Note: moved to the new host' ) ).toBeVisible();

		await page.getByRole( 'button', { name: 'Delete' } ).click();
		await expect( page.getByText( 'Note deleted.' ) ).toBeVisible();
		await expect( page.getByText( 'No changes recorded yet.' ) ).toBeVisible();
	} );
} );
