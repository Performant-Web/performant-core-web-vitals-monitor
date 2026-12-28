import { testsCli } from './debug-log';

/**
 * Independent source of truth for tests/e2e/accuracy.spec.ts: the stored rows read back with SQL, and the
 * p75, rating, flag and text rules written out again from SPEC F2 and F4. Nothing here imports the plugin's
 * own arithmetic (Buckets, Stats), so a wrong figure on a screen cannot also be wrong here.
 */
export type Metric = 'lcp' | 'inp' | 'cls';
export const METRICS: Metric[] = [ 'lcp', 'inp', 'cls' ];
const PREFIX = { lcp: 'l', inp: 'i', cls: 'c' };
const EDGES = {
	lcp: [ 500, 1000, 1500, 2000, 2500, 3000, 3500, 4000, 5000, 6000, 8000 ],
	inp: [ 50, 100, 150, 200, 250, 300, 400, 500, 750, 1000, 2000 ],
	cls: [ 0.01, 0.025, 0.05, 0.075, 0.1, 0.15, 0.2, 0.25, 0.35, 0.5, 1 ],
};
const LIMITS = { lcp: [ 2500, 4000 ], inp: [ 200, 500 ], cls: [ 0.1, 0.25 ] };
const RANK = { good: 0, 'needs-improvement': 1, poor: 2 };
const WORDS = { good: 'Good', 'needs-improvement': 'Needs improvement', poor: 'Poor' };

export type Row = Record< string, string >;
export type Figure = { n: number; p75: number | null; open: boolean; rating: keyof typeof RANK | 'none' };

/** The measurements table as stored; `ago` is the days between today (UTC) and the row's day. */
export function storedRows(): Row[] {
	return JSON.parse(
		testsCli(
			'wp eval \'global $wpdb; $t = \\Performant\\CoreWebVitalsMonitor\\Lifecycle::table( "daily" ); echo wp_json_encode( $wpdb->get_results( "SELECT *, DATEDIFF( UTC_DATE(), day ) AS ago FROM $t", ARRAY_A ) );\''
		)
	);
}

export function storedChanges(): Row[] {
	return JSON.parse(
		testsCli(
			'wp eval \'global $wpdb; $t = \\Performant\\CoreWebVitalsMonitor\\Lifecycle::table( "changes" ); echo wp_json_encode( $wpdb->get_results( "SELECT * FROM $t ORDER BY id", ARRAY_A ) );\''
		)
	);
}

export const thisWindow = ( rows: Row[] ): Row[] => rows.filter( ( r ) => Number( r.ago ) <= 27 );
export const lastWindow = ( rows: Row[] ): Row[] => rows.filter( ( r ) => Number( r.ago ) >= 28 && Number( r.ago ) <= 55 );

export const visits = ( rows: Row[] ): number => rows.reduce( ( sum, r ) => sum + Number( r.views ), 0 );

/** The 75th percentile from the stored counters: the bucket holding the 75th visit, interpolated inside it. */
export function figure( metric: Metric, rows: Row[] ): Figure {
	const edges = EDGES[ metric ];
	const counts = [ ...Array( 12 ).keys() ].map( ( i ) => rows.reduce( ( sum, r ) => sum + Number( r[ PREFIX[ metric ] + i ] ), 0 ) );
	const n = counts.reduce( ( a, b ) => a + b, 0 );
	if ( n < 20 ) {
		return { n, p75: null, open: false, rating: 'none' };
	}
	let before = 0;
	let index = 0;
	for ( ; index < 12; index++ ) {
		if ( before + counts[ index ] >= 0.75 * n ) {
			break;
		}
		before += counts[ index ];
	}
	const open = index === 11;
	const lower = index === 0 ? 0 : edges[ index - 1 ];
	const p75 = open ? edges[ 10 ] : lower + ( ( edges[ index ] - lower ) * ( 0.75 * n - before ) ) / counts[ index ];
	const [ good, poor ] = LIMITS[ metric ];
	const rating = open || p75 > poor ? 'poor' : p75 <= good ? 'good' : 'needs-improvement';
	return { n, p75, open, rating };
}

/** How a figure reads on a screen. */
export function text( metric: Metric, f: Figure ): string {
	if ( f.p75 === null ) {
		return `Not enough visits yet (${ f.n } of 20)`;
	}
	const shown =
		metric === 'lcp' ? `${ ( f.p75 / 1000 ).toFixed( 1 ) } s` : metric === 'inp' ? `${ ( Math.round( f.p75 / 10 ) * 10 ).toLocaleString( 'en-US' ) } ms` : f.p75.toFixed( 2 );
	return f.open ? `more than ${ shown }` : shown;
}

export const word = ( f: Figure ): string => ( f.rating === 'none' ? '' : WORDS[ f.rating ] );

/** The flag by SPEC F4: a rating step between two windows that each have 20 visits. */
export function flag( now: Figure, old: Figure ): 'unknown' | 'worse' | 'better' | 'none' {
	if ( now.rating === 'none' || old.rating === 'none' ) {
		return 'unknown';
	}
	const step = RANK[ now.rating ] - RANK[ old.rating ];
	return step > 0 ? 'worse' : step < 0 ? 'better' : 'none';
}

export const FLAG_WORDS = { worse: 'Got worse', better: 'Improved' };

/** What the plugin's own sampling setting is, read from the site. */
export function samplingRate(): number {
	return Number( testsCli( 'wp eval \'echo \\Performant\\CoreWebVitalsMonitor\\Sampling::rate();\'' ).trim() );
}
