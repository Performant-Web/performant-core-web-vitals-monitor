/**
 * The measuring script (SPEC F1). Bundles web-vitals 6.2.3 (Apache-2.0, https://github.com/GoogleChrome/web-vitals).
 * Writes nothing to the browser: no cookie, no storage. Sends one message per page view, when the page is first hidden.
 */
import { onCLS, onFCP, onINP, onLCP, onTTFB } from 'web-vitals';

( function () {
	const tag = document.getElementById( 'perfvitals-config' );
	const nav = navigator;
	if ( ! tag || nav.webdriver || ! nav.sendBeacon ) {
		return;
	}
	if ( /bot|crawl|spider|headless|lighthouse|pagespeed|gtmetrix|pingdom/i.test( nav.userAgent ) ) {
		return;
	}
	let config;
	try {
		config = JSON.parse( tag.textContent );
	} catch ( e ) {
		return;
	}
	if ( ! config || ! config.u || Math.random() * 100 >= config.r ) {
		return;
	}

	const mobile = nav.userAgentData ? nav.userAgentData.mobile : /Mobi/.test( nav.userAgent );
	const values = {};
	let sent = false;

	onLCP( ( m ) => ( values.l = Math.round( m.value ) ) );
	onINP( ( m ) => ( values.i = Math.round( m.value ) ) );
	onCLS( ( m ) => ( values.c = Math.round( m.value * 1000 ) / 1000 ) );
	onTTFB( ( m ) => ( values.b = Math.round( m.value ) ) );
	onFCP( ( m ) => ( values.f = Math.round( m.value ) ) );

	// Registered after the library's own listeners, so its values for this moment are in before we send.
	document.addEventListener( 'visibilitychange', () => {
		if ( document.visibilityState !== 'hidden' || sent || ! Object.keys( values ).length ) {
			return;
		}
		sent = true;
		// The owner asked to wait for consent: send only if the page says so right now. Nothing is stored.
		if ( config.w && window.perfvitalsConsent !== true ) {
			return;
		}
		nav.sendBeacon(
			config.u,
			JSON.stringify( { k: config.k, t: config.t, s: config.s, d: mobile ? 'p' : 'd', ...values } )
		);
	} );

	// A page restored from the back/forward cache is a new page view, without a new draw.
	addEventListener( 'pageshow', ( e ) => {
		if ( e.persisted ) {
			sent = false;
			for ( const k in values ) {
				delete values[ k ];
			}
		}
	} );
} )();
