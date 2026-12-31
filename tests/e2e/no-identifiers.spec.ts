import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { wpCli } from './utils/debug-log';
import { asVisitor, clearViews, createPost, deletePost, setVisibility } from './utils/measure';

// SPEC Must never 3 and 4: a measured page view leaves the browser's cookies and storage as they were
// and talks only to the site itself. Runs in Chromium and WebKit (SPEC §12, issue #89).
test.use( { storageState: { cookies: [], origins: [] } } );

test( 'a measured view changes no cookie or storage and contacts no other host', async ( { page, baseURL } ) => {
	wpCli( 'option update perfvitals_measuring 1' );
	const postId = createPost( 'No identifiers' );
	try {
		await asVisitor( page );
		const hosts = new Set< string >();
		page.on( 'request', ( request ) => {
			if ( /^https?:/.test( request.url() ) ) {
				hosts.add( new URL( request.url() ).host );
			}
		} );
		// WordPress core's own emoji check writes one sessionStorage key after load; it is not ours.
		const state = () =>
			page.evaluate( () => {
				const { wpEmojiSettingsSupports, ...session } = { ...sessionStorage };
				return JSON.stringify( [ document.cookie, { ...localStorage }, session ] );
			} );
		await page.goto( `/?p=${ postId }` );
		const before = await state();
		await page.mouse.click( 20, 20 );
		await setVisibility( page, 'hidden' );
		await page.waitForTimeout( 1000 );
		expect( await state() ).toBe( before );
		expect( [ ...hosts ] ).toEqual( [ new URL( baseURL as string ).host ] );
	} finally {
		deletePost( postId );
		clearViews();
		wpCli( 'option update perfvitals_measuring 0' );
	}
} );

test( 'with "w" and consent given, the message holds only the nine keys and nothing is stored', async ( { page, baseURL } ) => {
	wpCli( 'option update perfvitals_measuring 1' );
	wpCli( 'option update perfvitals_wait_consent 1' );
	const postId = createPost( 'No identifiers, consent' );
	try {
		await asVisitor( page );
		const hosts = new Set< string >();
		const bodies: string[] = [];
		page.on( 'request', ( request ) => {
			if ( /^https?:/.test( request.url() ) ) {
				hosts.add( new URL( request.url() ).host );
			}
			if ( request.method() === 'POST' && request.url().includes( 'performant-vitals/v1/collect' ) ) {
				bodies.push( request.postData() ?? '{}' );
			}
		} );
		const state = () =>
			page.evaluate( () => {
				const { wpEmojiSettingsSupports, ...session } = { ...sessionStorage };
				return JSON.stringify( [ document.cookie, { ...localStorage }, session ] );
			} );
		await page.goto( `/?p=${ postId }` );
		const before = await state();
		await page.evaluate( () => {
			( window as unknown as { perfvitalsConsent: boolean } ).perfvitalsConsent = true;
		} );
		await page.mouse.click( 20, 20 );
		await setVisibility( page, 'hidden' );
		await expect.poll( () => bodies.length ).toBe( 1 );
		expect( await state() ).toBe( before );
		for ( const key of Object.keys( JSON.parse( bodies[ 0 ] ) ) ) {
			expect( [ 'k', 't', 's', 'd', 'l', 'i', 'c', 'b', 'f' ] ).toContain( key );
		}
		expect( [ ...hosts ] ).toEqual( [ new URL( baseURL as string ).host ] );
	} finally {
		deletePost( postId );
		clearViews();
		wpCli( 'option delete perfvitals_wait_consent' );
		wpCli( 'option update perfvitals_measuring 0' );
	}
} );
