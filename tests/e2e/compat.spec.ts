import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import type { Page, Request } from '@playwright/test';
import { clearDebugLog, ourLogLines, readDebugLog, testsCli, wpCli } from './utils/debug-log';
import { asVisitor, clearViews, createPost, deletePost, setVisibility, storedViews } from './utils/measure';
import { mainFlow } from './utils/main-flow';

// SPEC §11: runs alongside LiteSpeed Cache with page caching, and its JavaScript combining and deferring,
// on. The factory's conflict set is not in this file (#173 adds the nightly job for it).
const LITESPEED = 'litespeed-cache';
const COLLECT = 'performant-vitals/v1/collect';
// LiteSpeed option IDs as `wp litespeed-option` names them: page cache, JS combine, JS defer.
const LITESPEED_ON: [ string, string ][] = [ [ 'cache', '1' ], [ 'optm-js_comb', '1' ], [ 'optm-js_defer', '1' ] ];
const LITESPEED_OFF: [ string, string ][] = [ [ 'cache', '0' ], [ 'optm-js_comb', '0' ], [ 'optm-js_defer', '0' ] ];

/** True when the plugin is in the tests site. The image may not carry it; the spec then skips, never downloads. */
function litespeedInstalled(): boolean {
	try {
		testsCli( `wp plugin is-installed ${ LITESPEED }` );
		return true;
	} catch {
		return false;
	}
}

/** POSTs to the collect address, counted from the page's request events. */
function watchPosts( page: Page ): Request[] {
	const posts: Request[] = [];
	page.on( 'request', ( request ) => {
		if ( request.method() === 'POST' && request.url().includes( COLLECT ) ) {
			posts.push( request );
		}
	} );
	return posts;
}

function setLiteSpeed( settings: [ string, string ][] ): void {
	for ( const [ id, value ] of settings ) {
		wpCli( `litespeed-option set ${ id } ${ value }` );
	}
}

test.describe( 'compat: LiteSpeed Cache with page caching and JS combine and defer on', () => {
	test.describe.configure( { timeout: 300_000 } );
	let postId = 0;

	test.beforeAll( () => {
		test.skip( ! litespeedInstalled(), 'LiteSpeed Cache is not in this image: skipped, not downloaded' );
		wpCli( `plugin activate ${ LITESPEED }` );
		setLiteSpeed( LITESPEED_ON );
		wpCli( 'option update perfvitals_measuring 1' );
		wpCli( 'option update perfvitals_rate 100' );
		postId = createPost( 'Compat post' );
	} );

	test.afterAll( () => {
		if ( ! postId ) {
			return;
		}
		deletePost( postId );
		clearViews();
		setLiteSpeed( LITESPEED_OFF );
		wpCli( `plugin deactivate ${ LITESPEED }` );
		wpCli( 'option update perfvitals_measuring 0' );
	} );

	test.describe( 'visitors', () => {
		test.use( { storageState: { cookies: [], origins: [] } } );

		test.beforeEach( () => {
			clearViews();
			wpCli( 'option update perfvitals_measuring 1' );
			wpCli( 'option update perfvitals_rate 100' );
		} );

		test( 'a visit posts its figures with LiteSpeed on', async ( { page } ) => {
			await asVisitor( page );
			const posts = watchPosts( page );
			clearDebugLog();
			await page.goto( `/?p=${ postId }` );
			await page.mouse.click( 20, 20 );
			await setVisibility( page, 'hidden' );
			await expect.poll( () => posts.length ).toBe( 1 );
			await expect.poll( () => storedViews( `post:${ postId }` ) ).toBe( 1 );
			expect( ourLogLines( readDebugLog() ) ).toEqual( [] );
		} );

		test( 'a page cached before measuring was switched off still posts, and the message is dropped', async ( { browser } ) => {
			const url = `/?p=${ postId }`;
			// The HTML a page cache would hold: fetched while measuring was on, then replayed below.
			const setup = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
			const cachedHtml = await ( await setup.request.get( url ) ).text();
			await setup.close();

			wpCli( 'option update perfvitals_measuring 0' );
			clearViews();
			const context = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
			try {
				const page = await context.newPage();
				await page.route(
					( target ) => target.searchParams.get( 'p' ) === String( postId ),
					( route ) => route.fulfill( { status: 200, contentType: 'text/html; charset=UTF-8', body: cachedHtml } )
				);
				await asVisitor( page );
				const collected = page.waitForResponse( ( r ) => r.url().includes( COLLECT ) && r.request().method() === 'POST' );
				await page.goto( url );
				await page.mouse.click( 20, 20 );
				await setVisibility( page, 'hidden' );
				const response = await collected;
				expect( response.status() ).toBeGreaterThanOrEqual( 200 );
				expect( response.status() ).toBeLessThan( 300 );
				expect( storedViews( `post:${ postId }` ) ).toBe( 0 );
				expect( ourLogLines( readDebugLog() ) ).toEqual( [] );
			} finally {
				await context.close();
				wpCli( 'option update perfvitals_measuring 1' );
			}
		} );
	} );

	test( 'the main flow works with LiteSpeed on', async ( { browser, page, admin, editor, requestUtils } ) => {
		clearDebugLog();
		await mainFlow( { browser, page, admin, editor, requestUtils } );
		expect( ourLogLines( readDebugLog() ) ).toEqual( [] );
	} );
} );
