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
} )();
