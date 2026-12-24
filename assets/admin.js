( function () {
	var copy = document.getElementById( 'perfvitals-copy' );
	var box = document.getElementById( 'perfvitals-diagnostics' );
	if ( copy && box && window.navigator.clipboard ) {
		copy.hidden = false;
		copy.addEventListener( 'click', function () {
			window.navigator.clipboard.writeText( box.value ).then( function () {
				document.getElementById( 'perfvitals-copied' ).textContent = 'Copied.';
			} );
		} );
	}

	googleButtons();

	var config = window.perfvitalsAdmin;
	var out = document.getElementById( 'perfvitals-test-result' );
	if ( ! config || ! out || ! window.wp || ! window.wp.apiFetch ) {
		return;
	}

	function show( text ) {
		out.textContent = text;
	}

	function report( ok, code ) {
		code = String( code ).slice( 0, 100 );
		show(
			ok
				? config.okText
				: config.failText.replace( '%s', code ) + ' ' + config.fixText
		);
		return window.wp
			.apiFetch( {
				path: '/performant-vitals/v1/measuring/test-result',
				method: 'POST',
				data: { ok: ok, code: code },
			} )
			.catch( function () {} );
	}

	function runTest() {
		return window
			.fetch( config.collect, {
				method: 'POST',
				body: '{"test":1}',
				credentials: 'omit',
			} )
			.then( function ( response ) {
				return response.json().then(
					function ( json ) {
						return report( response.status === 200 && json && json.ok === true, response.status );
					},
					function () {
						return report( false, response.status );
					}
				);
			} )
			.catch( function ( error ) {
				return report( false, error && error.message ? error.message : 'error' );
			} );
	}

	var button = document.getElementById( 'perfvitals-test' );
	if ( button ) {
		button.addEventListener( 'click', function () {
			runTest();
		} );
	}
	if ( config.autorun ) {
		runTest();
	}

	var keep = document.getElementById( 'perfvitals-keep-data' );
	if ( keep ) {
		keep.addEventListener( 'change', function () {
			window.wp.apiFetch( {
				path: '/performant-vitals/v1/settings',
				method: 'POST',
				data: { keep_data: keep.checked },
			} );
		} );
	}

	// F7: post the Google buttons to Crux\Routes; on 200 reload, else show the route's message.
	function googleButtons() {
		if ( ! window.wp || ! window.wp.apiFetch ) {
			return;
		}
		function notice( text ) {
			var box = document.getElementById( 'perfvitals-google-notice' );
			if ( ! box ) {
				box = document.createElement( 'div' );
				box.id = 'perfvitals-google-notice';
				box.setAttribute( 'aria-live', 'polite' );
				var nav = document.querySelector( '.nav-tab-wrapper' );
				if ( ! nav ) {
					return;
				}
				nav.parentNode.insertBefore( box, nav.nextSibling );
			}
			box.innerHTML = '';
			var div = document.createElement( 'div' );
			div.className = 'notice notice-error inline';
			var p = document.createElement( 'p' );
			p.textContent = text;
			div.appendChild( p );
			box.appendChild( div );
		}
		function post( button, path, method, data ) {
			button.disabled = true;
			window.wp
				.apiFetch( { path: '/performant-vitals/v1/google/' + path, method: method, data: data } )
				.then( function () {
					window.location.reload();
				} )
				.catch( function ( error ) {
					button.disabled = false;
					notice( error && error.message ? error.message : String( error ) );
				} );
		}
		function on( id, handler ) {
			var button = document.getElementById( id );
			if ( button ) {
				button.addEventListener( 'click', function () {
					handler( button );
				} );
			}
		}
		on( 'perfvitals-google-save', function ( button ) {
			var field = document.getElementById( 'perfvitals-google-key' );
			post( button, 'key', 'POST', { key: field ? field.value : '' } );
		} );
		on( 'perfvitals-google-refresh', function ( button ) {
			post( button, 'refresh', 'POST', {} );
		} );
		on( 'perfvitals-google-disconnect', function ( button ) {
			post( button, 'key', 'DELETE', {} );
		} );
		document.querySelectorAll( '.perfvitals-google-page' ).forEach( function ( button ) {
			button.addEventListener( 'click', function () {
				post( button, 'page', 'POST', { page_key: button.getAttribute( 'data-page-key' ) } );
			} );
		} );
	}
} )();
