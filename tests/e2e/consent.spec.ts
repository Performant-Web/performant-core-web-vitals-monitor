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

// Counts the calls the script makes to navigator.sendBeacon. The wrapper still calls the original,
// so a request that is sent still goes out.
async function countBeacons( page: Page ): Promise< void > {
	await page.addInitScript( () => {
		const counter = window as unknown as { __perfvitalsBeacons: number };
		const original = navigator.sendBeacon.bind( navigator );
		counter.__perfvitalsBeacons = 0;
		navigator.sendBeacon = ( ...args: Parameters< Navigator[ 'sendBeacon' ] > ) => {
			counter.__perfvitalsBeacons++;
			return original( ...args );
		};
	} );
}

// The page must carry the config the test is about: "w" is 1 when the option is on, absent when off.
// Without this, a page that never sends for another reason would pass the "nothing is sent" cases.
async function expectConfig( page: Page, waiting: boolean ): Promise< void > {
	const config = await page.evaluate( () =>
		JSON.parse( document.getElementById( 'perfvitals-config' )?.textContent ?? 'null' )
	);
	expect( config ).not.toBeNull();
	if ( waiting ) {
		expect( config ).toHaveProperty( 'w', 1 );
	} else {
		expect( config ).not.toHaveProperty( 'w' );
	}
}

async function hideAfter(
	page: Page,
	postId: number,
	consent: boolean[],
	waiting: boolean
): Promise< { beacons: number; posts: Request[] } > {
	await asVisitor( page );
	await countBeacons( page );
	const posts = watchPosts( page );
	await page.goto( `/?p=${ postId }` );
	await expectConfig( page, waiting );
	await page.mouse.click( 20, 20 );
	for ( const value of consent ) {
		await page.evaluate( ( v ) => {
			( window as unknown as { perfvitalsConsent: boolean } ).perfvitalsConsent = v;
		}, value );
	}
	// No wait needed: the script's handler runs inside the visibilitychange dispatch that setVisibility()
	// makes, so once it resolves the send has happened or never will.
	await setVisibility( page, 'hidden' );
	const beacons = await page.evaluate(
		() => ( window as unknown as { __perfvitalsBeacons: number } ).__perfvitalsBeacons
	);
	return { beacons, posts };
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
		const { beacons } = await hideAfter( page, postId, [], true );
		expect( beacons ).toBe( 0 );
	} );

	test( 'consent true before the hide: exactly one message', async ( { page } ) => {
		const { beacons, posts } = await hideAfter( page, postId, [ true ], true );
		expect( beacons ).toBe( 1 );
		await expect.poll( () => posts.length ).toBe( 1 );
	} );

	test( 'consent true, then false, before the hide: nothing is sent', async ( { page } ) => {
		const { beacons } = await hideAfter( page, postId, [ true, false ], true );
		expect( beacons ).toBe( 0 );
	} );

	test( 'option off: one message without the property', async ( { page } ) => {
		wpCli( 'option update perfvitals_wait_consent 0' );
		const { beacons, posts } = await hideAfter( page, postId, [], false );
		expect( beacons ).toBe( 1 );
		await expect.poll( () => posts.length ).toBe( 1 );
	} );
} );
