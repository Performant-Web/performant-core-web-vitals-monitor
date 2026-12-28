import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import type { Page, Locator } from '@playwright/test';
import { readFileSync } from 'fs';
import { testsCli } from './utils/debug-log';
import { METRICS, FLAG_WORDS, figure, flag, lastWindow, samplingRate, storedChanges, storedRows, text, thisWindow, visits, word, type Metric, type Row } from './utils/accuracy';

// QUALITY §9.2: every figure a screen or file shows is compared with an independent source. The known state is
// tests/fixtures/vitals/scenarios/accuracy.php. By hand, this window, phones, post:1 (100 visits):
//   LCP 60 in 1.5-2 s, 25 in 2-2.5 s, 15 in 2.5-3 s: 75th visit is the 15th of 25 in the 2-2.5 s bucket: 2,300 ms (2.3 s, good)
//   INP 50 in 50-100 ms, 30 in 150-200 ms, 20 in 250-300 ms: 150 + 50 * 25 / 30 = 191.7 ms (190 ms, good)
//   CLS 70 in 0.025-0.05, 30 in 0.15-0.2: 0.15 + 0.05 * 5 / 30 = 0.158 (0.16, needs improvement)
// The window before: LCP poor, CLS good, so LCP "Improved" and CLS "Got worse". page:2 has 19 visits: under 20.
const SLUG = 'performant-core-web-vitals-monitor';
const SCREEN = `tools.php?page=${ SLUG }`;
const LOAD = `wp eval-file wp-content/plugins/${ SLUG }/tests/fixtures/vitals/load.php accuracy`;

const cell = ( row: Locator, metric: Metric ): Locator => row.locator( `td[data-colname="${ metric.toUpperCase() }"]` );

/** The row of a list whose Visits cell is this number. */
const rowWith = ( page: Page, n: number ): Locator =>
	page.locator( 'table.wp-list-table tbody tr' ).filter( { has: page.locator( 'td[data-colname="Visits"]', { hasText: new RegExp( `^${ n.toLocaleString( 'en-US' ) }$` ) } ) } );

/** One list row against the stored rows it stands for. */
async function expectRow( row: Locator, rows: Row[] ): Promise< void > {
	await expect( row ).toHaveCount( 1 );
	for ( const metric of METRICS ) {
		const now = figure( metric, thisWindow( rows ) );
		const old = figure( metric, lastWindow( rows ) );
		const c = cell( row, metric );
		await expect( c ).toContainText( old.p75 === null ? text( metric, now ) : `${ text( metric, old ) } → ${ text( metric, now ) }` );
		if ( word( now ) ) {
			await expect( c ).toContainText( word( now ) );
		}
		const f = flag( now, old );
		for ( const [ key, label ] of Object.entries( { ...FLAG_WORDS, unknown: '—' } ) ) {
			if ( key === f ) {
				await expect( c ).toContainText( label );
			} else {
				await expect( c ).not.toContainText( label );
			}
		}
	}
}

test.describe( 'Accuracy', () => {
	test.beforeAll( () => {
		testsCli( LOAD );
		testsCli( 'wp eval \'\\Performant\\CoreWebVitalsMonitor\\Rest::set_measuring( true );\'' );
	} );
	test.afterAll( () => {
		testsCli( 'wp eval \'\\Performant\\CoreWebVitalsMonitor\\Rest::set_measuring( false );\'' );
	} );
	test.beforeEach( async ( { requestUtils } ) => {
		await requestUtils.activatePlugin( SLUG ).catch( () => {} );
	} );

	test.describe( 'Overview', () => {
		for ( const device of [ 'all', 'phone' ] ) {
			test( `cards equal the stored rows (${ device })`, async ( { admin, page } ) => {
				const rows = storedRows().filter( ( r ) => device === 'all' || r.device === device );
				await admin.visitAdminPage( `${ SCREEN }&device=${ device }` );
				for ( const [ i, metric ] of METRICS.entries() ) {
					const now = figure( metric, thisWindow( rows ) );
					const old = figure( metric, lastWindow( rows ) );
					const card = page.locator( '.perfvitals-card' ).nth( i );
					await expect( card.locator( '.perfvitals-figure' ) ).toHaveText( text( metric, now ) );
					await expect( card.locator( '.perfvitals-rating' ) ).toHaveText( word( now ) );
					await expect( card ).toContainText( `from ${ now.n.toLocaleString( 'en-US' ) } measured visits` );
					const f = flag( now, old );
					for ( const label of Object.values( FLAG_WORDS ) ) {
						const expected = f !== 'none' && f !== 'unknown' && FLAG_WORDS[ f ] === label;
						await expect( card.getByText( label, { exact: true } ) ).toHaveCount( expected ? 1 : 0 );
					}
				}
			} );
		}

		test( 'says how much of the visits are measured', async ( { admin, page } ) => {
			await admin.visitAdminPage( SCREEN );
			await expect( page.getByText( `Measuring ${ samplingRate() }% of visits.`, { exact: true } ) ).toBeVisible();
		} );
	} );

	test.describe( 'Pages', () => {
		test( 'each page row equals its stored rows, and 19 visits is not enough', async ( { admin, page } ) => {
			const rows = storedRows();
			await admin.visitAdminPage( `${ SCREEN }&tab=pages` );
			await expect( page.locator( 'table.wp-list-table tbody tr' ) ).toHaveCount( 2 );
			const one = rows.filter( ( r ) => r.page_key === 'post:1' );
			const two = rows.filter( ( r ) => r.page_key === 'page:2' );
			await expectRow( rowWith( page, visits( thisWindow( one ) ) ), one );
			await expectRow( rowWith( page, visits( two ) ), two );
			await expect( cell( rowWith( page, 19 ), 'lcp' ) ).toContainText( 'Not enough visits yet (19 of 20)' );
		} );
	} );

	test.describe( 'Templates', () => {
		test( 'each template row equals its stored rows', async ( { admin, page } ) => {
			const rows = storedRows();
			await admin.visitAdminPage( `${ SCREEN }&tab=templates` );
			await expect( page.locator( 'table.wp-list-table tbody tr' ) ).toHaveCount( 2 );
			for ( const template of [ 'single:post', 'single:page' ] ) {
				const mine = rows.filter( ( r ) => r.template === template );
				await expectRow( rowWith( page, visits( thisWindow( mine ) ) ), mine );
			}
		} );
	} );

	test.describe( 'Changes', () => {
		test.beforeAll( () => {
			const compare = "wp eval '\\Performant\\CoreWebVitalsMonitor\\Changes\\Recorder::compare();'";
			testsCli( "wp eval '\\Performant\\CoreWebVitalsMonitor\\Changes\\Recorder::snapshot_if_missing();'" );
			testsCli( compare ); // What differs before this test starts is logged now, not as its two changes.
			testsCli( 'wp plugin activate hello' );
			testsCli( 'wp theme activate twentytwentyfive' );
			testsCli( compare ); // The log is written by a background job; run it here.
		} );
		test.afterAll( () => {
			testsCli( 'wp plugin deactivate hello' );
			testsCli( 'wp theme activate ipsum' );
			testsCli( "wp eval '\\Performant\\CoreWebVitalsMonitor\\Changes\\Recorder::compare();'" );
		} );

		test( 'lists each logged change once, as the log says it', async ( { admin, page } ) => {
			const changes = storedChanges();
			const kinds = changes.map( ( c ) => c.kind );
			expect( kinds ).toContain( 'activated' );
			expect( kinds ).toContain( 'switched' );
			await admin.visitAdminPage( `${ SCREEN }&tab=changes` );
			const items = page.locator( '.perfvitals-change-rows li' );
			await expect( items ).toHaveCount( changes.length );
			for ( const c of changes ) {
				const name = c.name || c.slug;
				const line =
					c.kind === 'activated' ? `${ name } activated (${ c.to_text })` : c.kind === 'switched' ? `Theme switched: ${ c.from_text } → ${ name } (${ c.to_text })` : `${ name } deactivated (${ c.from_text })`;
				await expect( items.filter( { hasText: line } ) ).toHaveCount( 1 );
			}
		} );
	} );

	test.describe( 'Download CSV', () => {
		for ( const by of [ 'template', 'page' ] ) {
			test( `the ${ by } file equals WP-CLI and the stored rows`, async ( { admin, page } ) => {
				await admin.visitAdminPage( `${ SCREEN }&tab=${ by }s` );
				const download = page.waitForEvent( 'download' );
				await page.getByRole( 'link', { name: 'Download CSV' } ).click();
				const file = readFileSync( ( await ( await download ).path() ) as string, 'utf8' );
				const cli = testsCli( `wp performant-vitals list --by=${ by } --days=28 --device=all --format=csv` );
				const lines = ( s: string ): string[] => s.replace( /\r/g, '' ).trim().split( '\n' );
				expect( lines( file ) ).toEqual( lines( cli ) );

				const rows = storedRows();
				const [ head, ...body ] = lines( file ).map( ( l ) => l.split( ',' ) );
				const at = ( name: string ): number => head.indexOf( name );
				for ( const line of body ) {
					const mine = rows.filter( ( r ) => ( by === 'page' ? r.page_key === line[ at( 'key' ) ] : r.template === line[ at( 'key' ) ] ) );
					const now = thisWindow( mine );
					expect( Number( line[ at( 'visits' ) ] ) ).toBe( visits( now ) );
					for ( const metric of METRICS ) {
						const f = figure( metric, now );
						const shown = f.p75 === null ? '' : metric === 'cls' ? f.p75.toFixed( 3 ) : String( Math.round( f.p75 ) );
						expect( line[ at( `${ metric }_p75` ) ] ).toBe( shown );
						expect( line[ at( `${ metric }_rating` ) ] ).toBe( f.rating );
						expect( line[ at( `${ metric }_flag` ) ] ).toBe( flag( f, figure( metric, lastWindow( mine ) ) ) );
					}
				}
			} );
		}
	} );

	test.describe( 'Google', () => {
		const ORIGIN = {
			phone: {
				ends: [ '2026-11-10', '2026-12-08' ],
				lcp: [ 2600, 2100 ],
				inp: [ 250, 180 ],
				cls: [ 0.12, 0.08 ],
				shares: { lcp: [ 0.7, 0.2, 0.1 ], inp: [ 0.8, 0.15, 0.05 ], cls: [ 0.9, 0.06, 0.04 ] },
			},
			desktop: { ends: [ '2026-12-08' ], lcp: [ 1900 ], inp: [ 90 ], cls: [ 0.02 ], shares: { lcp: [ 0.9, 0.07, 0.03 ], inp: [ 0.95, 0.03, 0.02 ], cls: [ 0.97, 0.02, 0.01 ] } },
		};
		test.beforeAll( () => {
			// Saved by hand into the options, as Crux\Saved keeps them: nothing is asked of Google.
			testsCli( 'wp option update perfvitals_crux_key FAKEKEY-perfvitals-accuracy --autoload=no' );
			testsCli( 'wp option update perfvitals_crux_connected 1' );
			testsCli( `wp option update perfvitals_crux_origin '${ JSON.stringify( { phone: { ...ORIGIN.phone, fetched: 1 }, desktop: { ...ORIGIN.desktop, fetched: 1 } } ) }' --format=json --autoload=no` );
		} );
		test.afterAll( () => {
			testsCli( 'wp eval \'\\Performant\\CoreWebVitalsMonitor\\Crux\\Saved::disconnect();\'' );
		} );

		test( 'saved periods and per-device figures equal the stored option', async ( { admin, page } ) => {
			const saved = JSON.parse( testsCli( 'wp option get perfvitals_crux_origin --format=json' ) );
			await admin.visitAdminPage( `${ SCREEN }&tab=google` );
			for ( const [ device, heading ] of [ [ 'phone', 'Phones' ], [ 'desktop', 'Desktop' ] ] ) {
				const s = saved[ device ];
				const table = page.locator( '.perfvitals-google-periods' ).nth( device === 'phone' ? 0 : 1 );
				await expect( page.getByRole( 'heading', { name: heading } ) ).toBeVisible();
				await expect( table.locator( 'tbody tr' ) ).toHaveCount( s.ends.length );
				// Newest period first.
				for ( const [ k, i ] of [ ...s.ends.keys() ].reverse().entries() ) {
					const row = table.locator( 'tbody tr' ).nth( k );
					for ( const metric of METRICS ) {
						const v = s[ metric ][ i ];
						const shown = { open: false, n: 20, p75: v, rating: 'good' as const };
						await expect( row.locator( `td[data-colname="${ metric.toUpperCase() }"]` ) ).toHaveText( text( metric, shown ) );
					}
				}
				// The latest period's cards.
				const last = s.ends.length - 1;
				const cards = page.locator( '.perfvitals-cards' ).nth( device === 'phone' ? 0 : 1 ).locator( '.perfvitals-figure' );
				for ( const [ i, metric ] of METRICS.entries() ) {
					await expect( cards.nth( i ) ).toHaveText( text( metric, { n: 20, p75: s[ metric ][ last ], open: false, rating: 'good' } ) );
				}
			}
		} );
	} );
} );
