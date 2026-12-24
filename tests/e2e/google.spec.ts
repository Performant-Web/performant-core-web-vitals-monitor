import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { testsCli } from './utils/debug-log';

// SPEC F7's main flow, against the CrUX lab mu-plugin (tests/e2e/fixtures/crux-lab.php): no call leaves the site.
const SCREEN = 'tools.php?page=performant-core-web-vitals-monitor';
const SLUG = 'performant-core-web-vitals-monitor';
const KEY = 'FAKEKEY-perfvitals-e2e-0123456789';
const CALLS = 'wp-content/perfvitals-crux-calls.jsonl';

function calls(): { url: string }[] {
	return testsCli( `cat ${ CALLS } 2>/dev/null || true` )
		.split( '\n' )
		.filter( ( line ) => line.trim() !== '' )
		.map( ( line ) => JSON.parse( line ) );
}

function lab( on: boolean ): void {
	testsCli( 'wp eval \'\\Performant\\CoreWebVitalsMonitor\\Crux\\Saved::disconnect();\'' );
	testsCli(
		on
			? `mkdir -p wp-content/mu-plugins && cp wp-content/plugins/${ SLUG }/tests/e2e/fixtures/crux-lab.php wp-content/mu-plugins/perfvitals-crux-lab.php && rm -f ${ CALLS } && wp option update perfvitals_lab_crux '["ok-origin","ok-history","ok-history","ok-url","ok-url"]' --format=json`
			: `rm -f wp-content/mu-plugins/perfvitals-crux-lab.php ${ CALLS } && wp option delete perfvitals_lab_crux`
	);
}

test.describe( 'Google tab', () => {
	test.beforeAll( () => lab( true ) );
	test.afterAll( () => lab( false ) );

	test( 'save a key, see the figures, ask about a page, disconnect', async ( { admin, page, requestUtils } ) => {
		await requestUtils.activatePlugin( SLUG ).catch( () => {} );
		testsCli( `wp eval-file wp-content/plugins/${ SLUG }/tests/fixtures/vitals/load.php site-20` );

		await admin.visitAdminPage( SCREEN + '&tab=google' );
		await expect( page.getByText( 'Chrome UX Report API', { exact: false } ).first() ).toBeVisible();
		await page.getByLabel( 'Google API key' ).fill( KEY );
		await page.getByRole( 'button', { name: 'Save key' } ).click();

		await expect( page.getByText( 'Connected', { exact: true } ) ).toBeVisible();
		await expect( page.getByRole( 'heading', { name: 'Phones' } ) ).toBeVisible();
		await expect( page.locator( '.perfvitals-google-periods' ).first() ).toBeVisible();
		await expect( page.getByLabel( 'Google API key' ) ).toHaveCount( 0 );
		expect( await page.content() ).not.toContain( KEY );

		const made = calls();
		expect( made ).toHaveLength( 3 );
		for ( const call of made ) {
			expect( new URL( call.url ).host ).toBe( 'chromeuxreport.googleapis.com' );
		}

		await admin.visitAdminPage( SCREEN + '&tab=pages' );
		const ask = page.getByRole( 'button', { name: 'Ask Google about this page' } ).first();
		await page.locator( 'tbody tr', { has: ask } ).hover();
		await ask.click();
		await expect( page.locator( '.perfvitals-google-line' ).first() ).toContainText( /Google, 28 days to .+: phones LCP/ );
		expect( calls() ).toHaveLength( 5 );
		expect( await page.content() ).not.toContain( KEY );

		await admin.visitAdminPage( SCREEN + '&tab=google' );
		await page.getByRole( 'button', { name: 'Disconnect' } ).click();
		await expect( page.getByLabel( 'Google API key' ) ).toBeVisible();
	} );
} );
