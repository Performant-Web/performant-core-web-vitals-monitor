import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import type { Page, Request } from '@playwright/test';
import { wpCli } from './utils/debug-log';
import { asVisitor, clearViews, createPost, deletePost, setVisibility } from './utils/measure';

// SPEC F11 (front end): with "w" in the tag, the script sends only if window.perfvitalsConsent is true
// at the moment the page is hidden.
test.use( { storageState: { cookies: [], origins: [] } } );

function watchPosts( page: Page ): Request[] {
	const posts: Request[] = [];
	page.on( 'request', ( request ) => {
		if ( request.method() === 'POST' && request.url().includes( 'performant-vitals/v1/collect' ) ) {
			posts.push( request );
		}
	} );
	return posts;
}

async function hideAfter( page: Page, postId: number, consent: boolean[] ): Promise< Request[] > {
	await asVisitor( page );
	const posts = watchPosts( page );
	await page.goto( `/?p=${ postId }` );
	await page.mouse.click( 20, 20 );
	for ( const value of consent ) {
		await page.evaluate( ( v ) => {
			( window as unknown as { perfvitalsConsent: boolean } ).perfvitalsConsent = v;
		}, value );
	}
	await setVisibility( page, 'hidden' );
	await page.waitForTimeout( 1000 );
	return posts;
}

test.describe( 'consent: wait for the page to say yes', () => {
	let postId = 0;

	test.beforeAll( () => {
		wpCli( 'option update perfvitals_measuring 1' );
		wpCli( 'option update perfvitals_rate 100' );
		postId = createPost( 'Consent post' );
	} );

	test.afterAll( () => {
		deletePost( postId );
		clearViews();
		wpCli( 'option delete perfvitals_wait_consent' );
		wpCli( 'option update perfvitals_measuring 0' );
	} );

	test.beforeEach( () => {
		clearViews();
		wpCli( 'option update perfvitals_wait_consent 1' );
	} );

	test( 'consent never set: nothing is sent', async ( { page } ) => {
		expect( ( await hideAfter( page, postId, [] ) ).length ).toBe( 0 );
	} );

	test( 'consent true before the hide: exactly one message', async ( { page } ) => {
		expect( ( await hideAfter( page, postId, [ true ] ) ).length ).toBe( 1 );
	} );

	test( 'consent true, then false, before the hide: nothing is sent', async ( { page } ) => {
		expect( ( await hideAfter( page, postId, [ true, false ] ) ).length ).toBe( 0 );
	} );

	test( 'option off: one message without the property', async ( { page } ) => {
		wpCli( 'option update perfvitals_wait_consent 0' );
		expect( ( await hideAfter( page, postId, [] ) ).length ).toBe( 1 );
	} );
} );
