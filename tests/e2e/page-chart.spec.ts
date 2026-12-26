import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { testsCli } from './utils/debug-log';

const SLUG = 'performant-core-web-vitals-monitor';
const SCREEN = `tools.php?page=${ SLUG }&tab=pages`;

test.describe( 'Chart per page', () => {
	test.beforeEach( async ( { requestUtils } ) => {
		await requestUtils.activatePlugin( SLUG ).catch( () => {} );
		testsCli( `wp eval-file wp-content/plugins/${ SLUG }/tests/fixtures/vitals/load.php page-chart` );
	} );

	test( 'the Chart row action opens three charts and loads no extra assets', async ( { admin, page } ) => {
		await admin.visitAdminPage( SCREEN );
		const assets: string[] = [];
		page.on( 'request', ( r ) => {
			if ( [ 'script', 'stylesheet' ].includes( r.resourceType() ) ) {
				assets.push( r.url() );
			}
		} );
		const row = page.locator( 'tr:has(a[href*="chart=post%3A5"])' );
		await row.hover();
		await row.getByRole( 'link', { name: 'Chart' } ).click();
		await expect( page.getByRole( 'link', { name: 'Back to the Pages list' } ) ).toBeVisible();
		await expect( page.locator( 'svg[role="img"]' ) ).toHaveCount( 3 );
		const own = assets.filter( ( u ) => u.includes( `/plugins/${ SLUG }/` ) ).map( ( u ) => u.split( '?' )[ 0 ].split( '/' ).pop() );
		expect( [ ...new Set( own ) ].filter( ( f ) => ! [ 'admin.css', 'admin.js' ].includes( f as string ) ) ).toEqual( [] );

		const form = page.locator( 'form:has(input[name="chart"])' );
		await form.locator( 'select[name="device"]' ).selectOption( 'phone' );
		await form.getByRole( 'button', { name: 'Filter' } ).click();
		await expect( page.getByText( 'Not enough visits yet (0 of 20)' ) ).toHaveCount( 3 );
	} );
} );
