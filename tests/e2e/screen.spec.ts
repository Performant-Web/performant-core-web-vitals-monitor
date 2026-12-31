import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { collectBlocker, testsCli } from './utils/debug-log';

const SCREEN = 'tools.php?page=performant-core-web-vitals-monitor';
const SLUG = 'performant-core-web-vitals-monitor';

/** Measuring on or off through the plugin's own switch, which also clears the stored Test result. */
function setMeasuring( on: boolean ): void {
	testsCli( `wp eval '\\Performant\\CoreWebVitalsMonitor\\Rest::set_measuring( ${ on ? 'true' : 'false' } );'` );
}

test.describe( 'Screen', () => {
	test.beforeEach( async ( { requestUtils } ) => {
		await requestUtils.activatePlugin( SLUG ).catch( () => {} );
	} );

	test( 'the switch runs Test and the collect request carries no cookie', async ( { admin, page } ) => {
		await admin.visitAdminPage( SCREEN );
		// request.headers() leaves out security headers such as cookie; allHeaders() includes them.
		const collect = page.waitForRequest( ( request ) => request.url().includes( 'performant-vitals' ) && request.url().includes( 'collect' ) );
		await page.getByLabel( 'Measure real visitors' ).check();
		await page.getByRole( 'button', { name: 'Save' } ).first().click();
		const headers = await ( await collect ).allHeaders();
		await expect( page.getByText( 'The measurement address answers.' ) ).toBeVisible();
		expect( headers ).not.toHaveProperty( 'cookie' );
	} );

	test( 'a blocked collect address is reported and measuring stays on', async ( { admin, page } ) => {
		collectBlocker( true );
		// Start clean: a stored failed test from an earlier run would make PHP render the same sentence on reload.
		setMeasuring( false );
		try {
			await admin.visitAdminPage( SCREEN );
			// Self-check: prove the collect address was actually refused before asserting the failure text.
			const refused = page.waitForResponse( ( response ) => response.url().includes( 'performant-vitals' ) && response.url().includes( 'collect' ) );
			await page.getByLabel( 'Measure real visitors' ).check();
			await page.getByRole( 'button', { name: 'Save' } ).first().click();
			expect( ( await refused ).status() ).toBe( 403 );
			// Only the paragraph assets/admin.js fills, so the PHP-rendered status line cannot satisfy this.
			await expect( page.locator( '#perfvitals-test-result' ) ).toContainText( "Visitors' browsers can't reach the measurement address (403)" );
			await page.reload();
			await expect( page.getByLabel( 'Measure real visitors' ) ).toBeChecked();
		} finally {
			collectBlocker( false );
			setMeasuring( false );
		}
	} );
	test( 'the Overview shows the site cards and the Device filter is kept', async ( { admin, page } ) => {
		testsCli( 'wp eval-file wp-content/plugins/performant-core-web-vitals-monitor/tests/fixtures/vitals/load.php site-20' );
		await admin.visitAdminPage( SCREEN );
		await expect( page.locator( '.perfvitals-card' ) ).toHaveCount( 5 );
		await expect( page.locator( '.perfvitals-card h3' ).nth( 3 ) ).toHaveText( 'Time to First Byte (TTFB)' );
		const card = page.locator( '.perfvitals-card' ).first();
		await expect( card ).toContainText( '2.4 s' );
		await expect( card ).toContainText( 'Good' );
		await page.getByLabel( 'Device' ).selectOption( 'phone' );
		await page.getByRole( 'button', { name: 'Filter' } ).click();
		await expect( page ).toHaveURL( /device=phone/ );
		await expect( page.locator( '.nav-tab', { hasText: 'Pages' } ) ).toHaveAttribute( 'href', /device=phone/ );
	} );
	test( 'the Templates tab lists the worst template first and links to Pages', async ( { admin, page } ) => {
		testsCli( 'wp eval-file wp-content/plugins/performant-core-web-vitals-monitor/tests/fixtures/vitals/load.php order' );
		await admin.visitAdminPage( SCREEN + '&tab=templates' );
		await expect( page.locator( 'table.wp-list-table tbody tr' ) ).toHaveCount( 3 );
		await expect( page.locator( 'table.wp-list-table tbody tr' ).first() ).toContainText( 'single:page' );
		await page.locator( 'table.wp-list-table tbody tr' ).first().getByRole( 'link' ).click();
		await expect( page ).toHaveURL( /tab=pages/ );
		await expect( page ).toHaveURL( /template=single:page|template=single%3Apage/ );
	} );
	test( 'the Pages tab lists 50 rows and filters to a template', async ( { admin, page } ) => {
		testsCli( 'wp eval-file wp-content/plugins/performant-core-web-vitals-monitor/tests/fixtures/vitals/load.php pages-1200' );
		await admin.visitAdminPage( SCREEN + '&tab=pages' );
		await expect( page.locator( 'table.wp-list-table tbody tr' ) ).toHaveCount( 50 );
		await page.getByLabel( 'Template' ).selectOption( 'single:page' );
		await page.getByRole( 'button', { name: 'Filter' } ).click();
		await expect( page.getByText( 'Page 1 of 4' ) ).toBeVisible();
	} );
	test( 'at 390 px each stacked cell in the tables shows its metric label', async ( { admin, page } ) => {
		testsCli( 'wp eval-file wp-content/plugins/performant-core-web-vitals-monitor/tests/fixtures/vitals/load.php order' );
		await page.setViewportSize( { width: 390, height: 800 } );
		for ( const tab of [ 'templates', 'pages' ] ) {
			await admin.visitAdminPage( SCREEN + '&tab=' + tab );
			const cell = page.locator( 'table.wp-list-table tbody tr' ).first().locator( 'td[data-colname="LCP"]' );
			await expect( cell ).toBeVisible();
			const label = await cell.evaluate( ( el ) => getComputedStyle( el, '::before' ).content );
			expect( label ).toContain( 'LCP' );
			await expect( page.locator( 'table.wp-list-table thead' ) ).toBeHidden();
		}
	} );
} );
