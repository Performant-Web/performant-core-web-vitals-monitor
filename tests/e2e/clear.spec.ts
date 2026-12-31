import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { testsCli } from './utils/debug-log';

const SLUG = 'performant-core-web-vitals-monitor';

// SPEC F13: Clear measurements, its confirm step, then the Overview's empty state.
test.describe( 'Clear measurements', () => {
	test.beforeEach( async ( { requestUtils } ) => {
		await requestUtils.activatePlugin( SLUG ).catch( () => {} );
		testsCli( `wp eval-file wp-content/plugins/${ SLUG }/tests/fixtures/vitals/load.php site-20` );
		testsCli( 'wp option update perfvitals_measuring 1' );
	} );

	test.afterEach( () => {
		testsCli( 'wp option update perfvitals_measuring 0' );
	} );

	test( 'the button asks with the row count, then empties the measurements', async ( { admin, page } ) => {
		const rows = Number( testsCli( "wp eval 'echo \\Performant\\CoreWebVitalsMonitor\\Store::count_rows();'" ).trim() );
		expect( rows ).toBeGreaterThan( 0 );
		await admin.visitAdminPage( `tools.php?page=${ SLUG }&tab=templates` );
		await page.getByRole( 'link', { name: 'Clear measurements…' } ).click();
		await expect( page.getByText( `Delete all ${ rows.toLocaleString( 'en-US' ) } measurement rows?` ) ).toBeVisible();
		await expect( page.getByText( "The change log, your notes, Google's figures and the settings stay. This can't be undone." ) ).toBeVisible();
		await page.getByRole( 'button', { name: 'Yes, clear measurements' } ).click();
		await expect( page.getByText( 'Measurements cleared.' ) ).toBeVisible();
		await expect( page.getByText( 'Waiting for the first visits.' ) ).toBeVisible();
		await expect( page.getByRole( 'link', { name: 'Clear measurements…' } ) ).toHaveCount( 0 );
	} );
} );
