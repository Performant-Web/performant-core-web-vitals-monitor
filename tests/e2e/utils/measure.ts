import type { Page } from '@playwright/test';
import { testsCli, wpCli } from './debug-log';

/** Publish a post and return its ID (the spec's own content, removed again by deletePost). */
export function createPost( title: string ): number {
	return Number( wpCli( `post create --post_status=publish --post_title='${ title }' --porcelain` ).trim() );
}

export function deletePost( id: number ): void {
	wpCli( `post delete ${ id } --force` );
}

/** Sum of stored views for one page key, read straight from our table. */
export function storedViews( pageKey: string ): number {
	const code = `global $wpdb; echo (int) $wpdb->get_var( $wpdb->prepare( "SELECT SUM(views) FROM " . Performant\\CoreWebVitalsMonitor\\Lifecycle::table( "daily" ) . " WHERE page_key = %s", "${ pageKey }" ) );`;
	return Number( testsCli( `wp eval '${ code }'` ).trim() );
}

export function clearViews(): void {
	testsCli( `wp eval 'global $wpdb; $wpdb->query( "DELETE FROM " . Performant\\CoreWebVitalsMonitor\\Lifecycle::table( "daily" ) );'` );
}

/** Make a page report as a real visitor: not automated, with Math.random fixed when given. */
export async function asVisitor( page: Page, random?: number, webdriver = false ): Promise< void > {
	await page.addInitScript( ( [ value, driver ] ) => {
		Object.defineProperty( navigator, 'webdriver', { get: () => driver } );
		if ( value !== null ) {
			Math.random = () => value;
		}
	}, [ random ?? null, webdriver ] as const );
}

/** Hide or show the page the way the browser reports it, without a real tab switch. */
export async function setVisibility( page: Page, state: 'hidden' | 'visible' ): Promise< void > {
	await page.evaluate( ( value ) => {
		Object.defineProperty( document, 'visibilityState', { configurable: true, get: () => value } );
		document.dispatchEvent( new Event( 'visibilitychange' ) );
	}, state );
}
