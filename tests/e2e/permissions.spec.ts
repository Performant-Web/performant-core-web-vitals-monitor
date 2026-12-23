import { test, expect } from '@wordpress/e2e-test-utils-playwright';

test( 'a subscriber opening the screen is refused', async ( { browser, requestUtils } ) => {
	const login = `sub${ Date.now() }`;
	await requestUtils.createUser( { username: login, email: `${ login }@example.com`, password: 'password-1234-x', roles: [ 'subscriber' ] } );
	const context = await browser.newContext( { baseURL: process.env.WP_BASE_URL } );
	const page = await context.newPage();
	await page.goto( '/wp-login.php' );
	await page.locator( '#user_login' ).fill( login );
	await page.locator( '#user_pass' ).fill( 'password-1234-x' );
	await page.locator( '#wp-submit' ).click();
	await page.goto( '/wp-admin/tools.php?page=performant-core-web-vitals-monitor' );
	await expect( page.getByText( /not allowed to access this page/i ) ).toBeVisible();
	await context.close();
} );
