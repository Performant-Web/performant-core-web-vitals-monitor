import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { forgetOurOptions, outboundLogger, outboundRequests, runDueCron, testsCli, wpCli } from './utils/debug-log';
import { setPluginStatus } from './utils/main-flow';

// SPEC §12 "Must never 5" (issue #82): a fresh install that switches measuring on, stores one sample and
// visits every tab makes no outbound request from our files. Loopbacks to the site itself are allowed:
// the screen's Test posts to the collect address on the site. The test-only logger
// (tests/e2e/fixtures/outbound-logger.php) notes each pre_http_request with its call stack.
const OURS = 'plugins/performant-core-web-vitals-monitor/';
const SCREEN = 'tools.php?page=performant-core-web-vitals-monitor';
const TABS = [ 'Overview', 'Pages', 'Templates', 'Changes' ];
const LAB = 'wp-content/plugins/performant-core-web-vitals-monitor/tests/fixtures/vitals/Lab.php';
// The page that storeOneSample() posts (Lab::post_sample's defaults): the chart page opened below is its page.
const STORED_KEY = 'post:123';
const STORED_TEMPLATE = 'single:post';

/** Run PHP in the site through WP-CLI, with the vitals lab loaded; returns what it printed. */
function labEval( code: string ): string {
	return testsCli( `wp eval 'require_once "${ LAB }"; ${ code }'` ).trim();
}

/** Empty both tables, then post one signed sample as a tagged page would; returns the row count. */
function storeOneSample(): number {
	labEval( 'Performant\\CoreWebVitalsMonitor\\Tests\\Fixtures\\Lab::load_rows( array() );' );
	labEval( 'Performant\\CoreWebVitalsMonitor\\Tests\\Fixtures\\Lab::post_sample( array( "l" => 2400, "i" => 180, "c" => 0.04 ) );' );
	return Number( labEval( 'echo Performant\\CoreWebVitalsMonitor\\Store::count_rows();' ) );
}

test.describe( 'Fresh install: measuring on makes no outbound request', () => {
	test.describe.configure( { timeout: 300_000 } );

	test.beforeAll( () => {
		outboundLogger( 'on' );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		wpCli( 'performant-vitals measuring off' );
		labEval( 'Performant\\CoreWebVitalsMonitor\\Tests\\Fixtures\\Lab::load_rows( array() );' );
		outboundLogger( 'off' );
		await setPluginStatus( requestUtils, 'active' );
	} );

	test( 'activation, switching measuring on, one stored sample and every tab send nothing off the site from our files', async ( { admin, page, requestUtils } ) => {
		// A first activation: our options gone, the plugin deactivated and activated again.
		await setPluginStatus( requestUtils, 'inactive' );
		forgetOurOptions();
		await setPluginStatus( requestUtils, 'active' );

		// Measuring on, from the screen; the switch runs Test against the site's own collect address.
		await admin.visitAdminPage( SCREEN );
		await page.getByLabel( 'Measure real visitors' ).check();
		await page.getByRole( 'button', { name: 'Save' } ).first().click();
		await expect( page.getByText( 'The measurement address answers.' ) ).toBeVisible();

		// One signed sample, stored: the spec fails if the sample was dropped rather than passing silently.
		expect( storeOneSample(), 'rows stored after one posted sample' ).toBe( 1 );

		// Every tab that exists on main, opened from the screen's own tab bar.
		await admin.visitAdminPage( SCREEN );
		for ( const label of TABS ) {
			await page.locator( '.nav-tab', { hasText: label } ).click();
			await expect( page.locator( '.nav-tab-active' ) ).toContainText( label );
		}

		// F9 and F10 (SPEC §12 "Must never 5"): the chart page of the stored page, then the Pages CSV.
		await admin.visitAdminPage( `${ SCREEN }&tab=pages&chart=${ encodeURIComponent( STORED_KEY ) }&template=${ encodeURIComponent( STORED_TEMPLATE ) }` );
		await expect( page.getByRole( 'link', { name: 'Back to the Pages list' } ) ).toBeVisible();
		await admin.visitAdminPage( `${ SCREEN }&tab=pages` );
		const csv = await page.getByRole( 'link', { name: 'Download CSV' } ).getAttribute( 'href' );
		expect( csv, 'the Pages tab has a Download CSV link' ).not.toBeNull();
		expect( ( await page.request.get( csv as string ) ).status() ).toBe( 200 );

		runDueCron();

		const requests = outboundRequests();
		console.table( requests.map( ( request ) => ( { url: request.url, loopback: request.loopback } ) ) );
		const ours = requests.filter( ( request ) => ! request.loopback && request.callers.some( ( file ) => file.startsWith( OURS ) ) );
		expect( ours, 'outbound requests made from our files (SPEC §12, Must never 5)' ).toEqual( [] );
	} );
} );
