import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import type { Page, Request } from '@playwright/test';
import { wpCli } from './utils/debug-log';
import { asVisitor, clearViews, createPost, deletePost, setVisibility, storedViews } from './utils/measure';

// SPEC F1 (the script), Must never 3, 4, 9 and 10. Runs in Chromium, Firefox and WebKit (SPEC §12);
// values are asserted in range, never as timings. CLS (`c`) is Chromium's only (SPEC §11), and the
// navigator.webdriver test runs on Chromium only.
const SLUG = 'performant-core-web-vitals-monitor';
const KEYS = [ 'k', 't', 's', 'd', 'l', 'i', 'c', 'b', 'f' ];

test.use( { storageState: { cookies: [], origins: [] } } );

/** POSTs to the collect address, counted from the page's request events. */
function watchPosts( page: Page ): Request[] {
	const posts: Request[] = [];
	page.on( 'request', ( request ) => {
		if ( request.method() === 'POST' && request.url().includes( 'performant-vitals/v1/collect' ) ) {
			posts.push( request );
		}
	} );
	return posts;
}

test.describe( 'measure: the script on a measured page', () => {
	let postId = 0;

	test.beforeAll( () => {
		wpCli( 'option update perfvitals_measuring 1' );
		wpCli( 'option update perfvitals_rate 100' );
		postId = createPost( 'Measured post' );
	} );

	test.afterAll( () => {
		deletePost( postId );
		clearViews();
		wpCli( 'option update perfvitals_rate 100' );
		wpCli( 'option update perfvitals_measuring 0' );
	} );

	test.beforeEach( () => {
		clearViews();
		wpCli( 'option update perfvitals_rate 100' );
	} );

	test( 'one view, clicked once and hidden, stores one sample', async ( { page, browserName } ) => {
		await asVisitor( page );
		const posts = watchPosts( page );
		await page.goto( `/?p=${ postId }` );
		await page.mouse.click( 20, 20 );
		await setVisibility( page, 'hidden' );
		await expect.poll( () => posts.length ).toBe( 1 );
		const message = JSON.parse( posts[ 0 ].postData() ?? '{}' );
		if ( 'l' in message ) {
			expect( message.l ).toBeGreaterThan( 0 );
		}
		// SPEC F12: TTFB and FCP are whole milliseconds above 0 in every browser; values checked in range only.
		for ( const key of [ 'b', 'f' ] ) {
			expect( Number.isInteger( message[ key ] ), key ).toBe( true );
			expect( message[ key ], key ).toBeGreaterThan( 0 );
			expect( message[ key ], key ).toBeLessThan( 60000 );
		}
		if ( browserName !== 'chromium' ) {
			// SPEC §11: Firefox and WebKit have no CLS; a desktop browser has no userAgentData and no "Mobi".
			expect( message ).not.toHaveProperty( 'c' );
			expect( message.d ).toBe( 'd' );
		}
		await expect.poll( () => storedViews( `post:${ postId }` ) ).toBe( 1 );
	} );

	test( 'the draw: 0.24 measures at a rate of 25, 0.25 does not', async ( { browser } ) => {
		wpCli( 'option update perfvitals_rate 25' );
		for ( const [ random, expected ] of [ [ 0.24, 1 ], [ 0.25, 0 ] ] ) {
			const context = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
			const page = await context.newPage();
			await asVisitor( page, random );
			const posts = watchPosts( page );
			await page.goto( `/?p=${ postId }` );
			await page.mouse.click( 20, 20 );
			await setVisibility( page, 'hidden' );
			await page.waitForTimeout( 1000 );
			expect( posts.length, `Math.random ${ random }` ).toBe( expected );
			await context.close();
		}
	} );

	test( 'an automated browser sends nothing', async ( { page, browserName } ) => {
		// The one test that leaves navigator.webdriver true, so it runs on Chromium only.
		test.skip( browserName !== 'chromium', 'navigator.webdriver is true in this test; run on Chromium only' );
		await asVisitor( page, undefined, true );
		const posts = watchPosts( page );
		await page.goto( `/?p=${ postId }` );
		await page.mouse.click( 20, 20 );
		await setVisibility( page, 'hidden' );
		await page.waitForTimeout( 1000 );
		expect( posts.length ).toBe( 0 );
	} );

	test( 'hidden, shown and hidden again sends one small message with known keys', async ( { page } ) => {
		await asVisitor( page );
		const posts = watchPosts( page );
		await page.goto( `/?p=${ postId }` );
		await page.mouse.click( 20, 20 );
		await setVisibility( page, 'hidden' );
		await setVisibility( page, 'visible' );
		await setVisibility( page, 'hidden' );
		await page.waitForTimeout( 1000 );
		expect( posts.length ).toBe( 1 );
		const body = posts[ 0 ].postData() ?? '';
		expect( Buffer.byteLength( body ) ).toBeLessThanOrEqual( 512 );
		for ( const key of Object.keys( JSON.parse( body ) ) ) {
			expect( KEYS ).toContain( key );
		}
	} );

	test( 'the script is deferred, no stylesheet of ours loads, nothing else of ours is requested before the hide', async ( { page } ) => {
		await asVisitor( page );
		const ours: string[] = [];
		page.on( 'request', ( request ) => {
			if ( request.url().includes( SLUG ) || request.url().includes( 'performant-vitals' ) ) {
				ours.push( request.url() );
			}
		} );
		await page.goto( `/?p=${ postId }` );
		await page.mouse.click( 20, 20 );
		await expect( page.locator( 'script#perfvitals-js[defer]' ) ).toHaveCount( 1 );
		expect( await page.locator( `link[rel="stylesheet"][href*="${ SLUG }"]` ).count() ).toBe( 0 );
		expect( ours.filter( ( url ) => ! url.includes( 'assets/vitals.js' ) ) ).toEqual( [] );
	} );

	test( 'the HTML is the inactive plugin\'s plus the config tag and the script tag', async ( { request } ) => {
		// Cut our two tags out by position, found by id, so nothing else is touched.
		const strip = ( html: string ) =>
			[ 'perfvitals-config', 'perfvitals-js' ].reduce( ( rest, id ) => {
				const start = rest.lastIndexOf( '<script', rest.indexOf( `id="${ id }"` ) );
				let end = rest.indexOf( '</script>', start ) + '</script>'.length;
				while ( /\s/.test( rest[ end ] ?? '' ) ) {
					end++;
				}
				return rest.slice( 0, start ) + rest.slice( end );
			}, html );
		const url = `/?p=${ postId }`;
		const on = await ( await request.get( url ) ).text();
		expect( on ).toContain( 'perfvitals-config' );
		expect( on ).toContain( 'perfvitals-js' );
		wpCli( `plugin deactivate ${ SLUG }` );
		try {
			const off = await ( await request.get( url ) ).text();
			expect( off ).not.toContain( 'perfvitals' );
			expect( strip( on ) ).toBe( off );
		} finally {
			wpCli( `plugin activate ${ SLUG }` );
		}
	} );
} );
