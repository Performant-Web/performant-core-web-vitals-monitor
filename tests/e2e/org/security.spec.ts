import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { randomBytes } from 'node:crypto';
import type { APIRequestContext } from '@playwright/test';
import { ourState, roleAccount, securityProbe } from '../utils/debug-log';
import { submitLoginForm } from '../utils/login';
import { setPluginStatus } from '../utils/main-flow';

// Org pain suite, security (QUALITY §3, SPEC §13): every entry point of ours refuses anonymous users,
// subscribers and requests without a valid nonce, and nothing changes. An empty plugin has none. The
// PR that adds one (a REST route, an admin-ajax or admin-post action) lists it here and adds its
// refusals: anonymous, a subscriber with their own valid nonce, and the administrator with a missing
// or wrong one. tests/e2e/fixtures/security-probe.php lists our hooks and routes, and gives a user's
// own nonce for an action (`nonce_for`).
// POST /performant-vitals/v1/collect is the plugin's declared public write (SPEC §13): it takes no login and
// answers 204 whatever happens, so the refusal checks skip it and the test below checks it instead.
const NS = '/performant-vitals/v1';
const REST: string[] = [
	`${ NS }/collect`,
	`${ NS }/measuring`,
	`${ NS }/measuring/test-result`,
	`${ NS }/settings`,
	`${ NS }/changes/note`,
	`${ NS }/changes/note/(?P<id>\\d+)`,
	`${ NS }/google/key`,
	`${ NS }/google/refresh`,
	`${ NS }/google/page`,
];
const AJAX: string[] = [];
const ADMIN_POST: string[] = [ 'perfvitals_measuring', 'perfvitals_settings', 'perfvitals_note', 'perfvitals_note_delete', 'perfvitals_export', 'perfvitals_clear' ];
// The admin routes (every REST route but collect) as [ method, path to call ].
const ADMIN_ROUTES: [ string, string ][] = [
	[ 'POST', `${ NS }/measuring` ],
	[ 'POST', `${ NS }/measuring/test-result` ],
	[ 'POST', `${ NS }/settings` ],
	[ 'POST', `${ NS }/changes/note` ],
	[ 'DELETE', `${ NS }/changes/note/1` ],
	[ 'POST', `${ NS }/google/key` ],
	[ 'DELETE', `${ NS }/google/key` ],
	[ 'POST', `${ NS }/google/refresh` ],
	[ 'POST', `${ NS }/google/page` ],
];
const NOT_ALLOWED = 'Sorry, you are not allowed to do that.';

type Probe = { ajax: string[]; admin_post: string[]; rest: string[]; nonce: string };

test.describe( 'Org pain suite: our entry points', () => {
	test.beforeAll( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		securityProbe( 'on' );
	} );

	test.afterAll( () => securityProbe( 'off' ) );

	test( 'are the ones this spec checks', async ( { page } ) => {
		const response = await page.request.get( '/wp-admin/admin-ajax.php?action=e2e_security_probe' );
		expect( response.status(), 'the security probe answers' ).toBe( 200 );
		const found = ( await response.json() ) as Probe;
		expect( found.rest, 'REST routes of ours (add them to this spec)' ).toEqual( REST );
		expect( found.ajax, 'admin-ajax actions of ours (add them to this spec)' ).toEqual( AJAX );
		expect( found.admin_post.map( ( hook ) => hook.replace( 'admin_post_', '' ) ), 'admin-post actions of ours (add them to this spec)' ).toEqual( [ ...ADMIN_POST ].sort() );
	} );

	test( 'the public collect route answers an anonymous bad message with 204 and stores nothing', async ( { page } ) => {
		const response = await page.request.post( '/index.php?rest_route=/performant-vitals/v1/collect', {
			headers: { 'Content-Type': 'text/plain' },
			data: '{"k":"x"}',
		} );
		expect( response.status() ).toBe( 204 );
		expect( await response.text() ).toBe( '' );
	} );

	test.describe( 'refusals', () => {
		const sendRest = ( request: APIRequestContext, [ method, path ]: [ string, string ], nonce?: string ) =>
			request.fetch( `/index.php?rest_route=${ path }`, {
				method,
				headers: nonce === undefined ? {} : { 'X-WP-Nonce': nonce },
				data: { on: true, note: 'x' },
			} );
		const sendAdminPost = ( request: APIRequestContext, action: string, nonce?: string ) =>
			request.post( '/wp-admin/admin-post.php', {
				form: { action, ...( nonce === undefined ? {} : { _wpnonce: nonce } ), id: '1', note: 'x', keep_data: '1' },
				maxRedirects: 0,
			} );
		const probeNonce = async ( request: APIRequestContext, action: string ) => {
			const response = await request.get( `/wp-admin/admin-ajax.php?action=e2e_security_probe&nonce_for=${ action }` );
			return ( ( await response.json() ) as Probe ).nonce;
		};

		test( 'anonymous callers are refused with 401 (REST) and the log-in redirect (admin-post)', async ( { playwright, baseURL } ) => {
			const anonymous = await playwright.request.newContext( { baseURL } );
			const before = ourState();
			for ( const route of ADMIN_ROUTES ) {
				expect( ( await sendRest( anonymous, route ) ).status(), `${ route[ 0 ] } ${ route[ 1 ] }` ).toBe( 401 );
			}
			for ( const action of ADMIN_POST ) {
				const response = await sendAdminPost( anonymous, action );
				expect( [ 302, 400, 403 ], `admin-post ${ action } as anonymous` ).toContain( response.status() );
			}
			expect( ourState(), 'nothing changed' ).toBe( before );
			await anonymous.dispose();
		} );

		test( 'the administrator with a wrong nonce is refused with 403', async ( { page } ) => {
			const before = ourState();
			for ( const route of ADMIN_ROUTES ) {
				expect( ( await sendRest( page.request, route, 'a1b2c3d4e5' ) ).status(), `${ route[ 0 ] } ${ route[ 1 ] }` ).toBe( 403 );
			}
			for ( const action of ADMIN_POST ) {
				for ( const nonce of [ undefined, '', 'a1b2c3d4e5' ] ) {
					const response = await sendAdminPost( page.request, action, nonce );
					expect( response.status(), `admin-post ${ action }, nonce ${ JSON.stringify( nonce ) }` ).toBe( 403 );
				}
			}
			expect( ourState(), 'nothing changed' ).toBe( before );
		} );

		test.describe( 'as a subscriber', () => {
			test.use( { storageState: { cookies: [], origins: [] } } );
			const login = 'perfvitals_e2e_subscriber';
			const password = `E2e${ randomBytes( 16 ).toString( 'hex' ) }`;

			test.beforeAll( () => {
				try {
					roleAccount( 'delete', login );
				} catch {
					// Not there: the usual case.
				}
				roleAccount( 'create', login, 'subscriber', password );
			} );

			test.afterAll( () => roleAccount( 'delete', login ) );

			test( 'refused with 403 even with their own valid nonce', async ( { page } ) => {
				await submitLoginForm( page, login, password );
				const before = ourState();
				const restNonce = await probeNonce( page.request, 'wp_rest' );
				for ( const route of ADMIN_ROUTES ) {
					expect( ( await sendRest( page.request, route, restNonce ) ).status(), `${ route[ 0 ] } ${ route[ 1 ] }` ).toBe( 403 );
				}
				for ( const action of ADMIN_POST ) {
					const response = await sendAdminPost( page.request, action, await probeNonce( page.request, action ) );
					expect( response.status(), `admin-post ${ action }` ).toBe( 403 );
					expect( await response.text() ).toContain( NOT_ALLOWED );
				}
				expect( ourState(), 'nothing changed' ).toBe( before );
			} );
		} );
	} );
} );
