import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import type { Page } from '@playwright/test';
import { testsCli, wpCli } from './utils/debug-log';
import { clearViews } from './utils/measure';

// SPEC F8 (the status header) and §12 `status.spec` (issue #90): each line of the header, on the Tools
// screen, in the state that sets it. The header reads the options, the run state and the daily table,
// so each test sets those, and every option it touched is restored afterwards.
const SCREEN = 'tools.php?page=performant-core-web-vitals-monitor';
const SLUG = 'performant-core-web-vitals-monitor';
const OPTIONS = [ 'perfvitals_measuring', 'perfvitals_paused_day', 'perfvitals_state', 'perfvitals_rate' ];
const DAY = 86400;

// What each option held before the test; '' when it was absent.
let saved: Record< string, string > = {};

function now(): number {
	return Math.floor( Date.now() / 1000 );
}

/** One line of PHP, run in the site through WP-CLI; returns what it printed. Test constants only. */
function wpEval( code: string ): string {
	return testsCli( `wp eval '${ code }'` ).trim();
}

function setOption( name: string, value: string | number ): void {
	testsCli( `wp option update ${ name } '${ value }'` );
}

/** The run state the header reads (SPEC §9). */
function setState( state: Record< string, unknown > ): void {
	setOption( 'perfvitals_state', JSON.stringify( state ) );
}

function siteToday(): string {
	return wpEval( 'echo wp_date( "Y-m-d" );' );
}

/** A timestamp in the site's date format, as the header prints a date. */
function siteDate( timestamp: number ): string {
	return wpEval( `echo wp_date( get_option( "date_format" ), ${ timestamp } );` );
}

/** A Y-m-d day in the site's date format, as the header prints a day. */
function siteDay( day: string ): string {
	return wpEval( `echo wp_date( get_option( "date_format" ), ( new DateTimeImmutable( "${ day }", wp_timezone() ) )->getTimestamp() );` );
}

/** Add one row of views, `daysAgo` days before today, on one page; returns the row's day. */
function addViews( daysAgo: number, views: number ): string {
	return wpEval(
		`global $wpdb; $day = ( new DateTimeImmutable( wp_date( "Y-m-d" ), wp_timezone() ) )->modify( "-${ daysAgo } days" )->format( "Y-m-d" ); ` +
			`$wpdb->insert( Performant\\CoreWebVitalsMonitor\\Lifecycle::table( "daily" ), array( "day" => $day, "page_key" => "post:1", "template" => "single:post", "device" => "desktop", "views" => ${ views } ) ); echo $day;`
	);
}

/** Open the Tools screen and check the one header line: its colour class and its exact text. */
async function expectHeader( admin: { visitAdminPage( path: string ): Promise< void > }, page: Page, colour: string, text: string ): Promise< void > {
	await admin.visitAdminPage( SCREEN );
	const header = page.locator( '.perfvitals-status' );
	await expect( header ).toHaveCount( 1 );
	await expect( header ).toHaveClass( new RegExp( `perfvitals-status--${ colour }` ) );
	await expect( header.locator( 'strong' ) ).toHaveText( text );
}

test.describe( 'Status header: each line on the Tools screen', () => {
	test.beforeEach( async ( { requestUtils } ) => {
		await requestUtils.activatePlugin( SLUG ).catch( () => {} );
		saved = {};
		for ( const name of OPTIONS ) {
			saved[ name ] = wpCli( `option get ${ name }` ).trim();
		}
		clearViews();
		setOption( 'perfvitals_rate', 100 );
		setOption( 'perfvitals_measuring', 0 );
		testsCli( 'wp option delete perfvitals_paused_day || true' );
		setState( {} );
	} );

	test.afterEach( () => {
		clearViews();
		for ( const name of OPTIONS ) {
			if ( saved[ name ] === '' ) {
				testsCli( `wp option delete ${ name } || true` );
			} else {
				setOption( name, saved[ name ] );
			}
		}
	} );

	test( 'measuring off says so (grey)', async ( { admin, page } ) => {
		await expectHeader( admin, page, 'grey', 'Measuring is off.' );
	} );

	test( 'measuring on with visits says the share and the count (green)', async ( { admin, page } ) => {
		setOption( 'perfvitals_measuring', 1 );
		setState( { measuring_since: now(), daily_finished_at: now() } );
		addViews( 0, 1234 );
		await expectHeader( admin, page, 'green', 'Measuring 100% of visits. 1,234 measured in the last 28 days.' );
	} );

	test( 'measuring for a day with no visit today or yesterday names the latest day (amber)', async ( { admin, page } ) => {
		setOption( 'perfvitals_measuring', 1 );
		setState( { measuring_since: now() - 3 * DAY, daily_finished_at: now() } );
		const day = addViews( 5, 3 );
		await expectHeader( admin, page, 'amber', `No visit has been measured since ${ siteDay( day ) }.` );
	} );

	test( 'with an empty table, no visit names the day measuring was switched on (amber)', async ( { admin, page } ) => {
		const since = now() - 3 * DAY;
		setOption( 'perfvitals_measuring', 1 );
		setState( { measuring_since: since, daily_finished_at: now() } );
		await expectHeader( admin, page, 'amber', `No visit has been measured since ${ siteDate( since ) }.` );
	} );

	test( 'paused for today says so until midnight (amber)', async ( { admin, page } ) => {
		setOption( 'perfvitals_measuring', 1 );
		setOption( 'perfvitals_paused_day', siteToday() );
		setState( { measuring_since: now(), daily_finished_at: now() } );
		await expectHeader(
			admin,
			page,
			'amber',
			'Measuring is paused until midnight: this site had more visits today than the plugin measures in a day. The share of visits measured lowers itself tomorrow.'
		);
	} );

	test( 'older rows removed early name the cap (amber)', async ( { admin, page } ) => {
		setOption( 'perfvitals_measuring', 1 );
		setState( { measuring_since: now(), daily_finished_at: now(), rowcap_deleted: 12000 } );
		await expectHeader( admin, page, 'amber', 'Older measurements were removed early to stay under 12,000 rows.' );
	} );

	test( 'a failed background task names the task and the error (amber)', async ( { admin, page } ) => {
		setOption( 'perfvitals_measuring', 1 );
		setState( {
			measuring_since: now(),
			daily_finished_at: now(),
			failed_job: { job: 'Daily', error: 'Table is locked.', time: now() },
		} );
		await expectHeader( admin, page, 'amber', 'A background task failed (Daily): Table is locked.' );
	} );

	test( 'the daily tidy-up not run for two days names its last run (amber)', async ( { admin, page } ) => {
		const finished = now() - 3 * DAY;
		setOption( 'perfvitals_measuring', 1 );
		setState( { measuring_since: now(), daily_finished_at: finished } );
		await expectHeader( admin, page, 'amber', `The daily tidy-up hasn't run since ${ siteDate( finished ) }.` );
	} );

	test( 'paused and a failed task together show the paused line, the higher one (F8 precedence)', async ( { admin, page } ) => {
		setOption( 'perfvitals_measuring', 1 );
		setOption( 'perfvitals_paused_day', siteToday() );
		setState( {
			measuring_since: now(),
			daily_finished_at: now(),
			failed_job: { job: 'Daily', error: 'Table is locked.', time: now() },
		} );
		await admin.visitAdminPage( SCREEN );
		const header = page.locator( '.perfvitals-status' );
		await expect( header ).toHaveClass( /perfvitals-status--amber/ );
		await expect( header.locator( 'strong' ) ).toHaveText(
			'Measuring is paused until midnight: this site had more visits today than the plugin measures in a day. The share of visits measured lowers itself tomorrow.'
		);
		await expect( header ).not.toContainText( 'background task failed' );
	} );
} );
