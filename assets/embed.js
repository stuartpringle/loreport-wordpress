/* LorePort's own pages in a frame.
   Each time the page loads, WordPress asks LorePort for a one-use sign-in link
   (admin-ajax.php → POST /embed-sessions) and opens it in the frame. The frame
   says which page it's on, so this page's address follows (and a reload
   returns to the same place). */
( function () {
	var box = document.querySelector( '[data-loreport-embed]' );
	if ( ! box ) {
		return;
	}
	var frame = box.querySelector( 'iframe' );
	var loading = box.querySelector( '.loreport-frame__loading' );
	var error = box.querySelector( '.loreport-frame__error' );
	var origin = box.getAttribute( 'data-origin' );
	var text = { open: 'Open in LorePort', failed: 'LorePort couldn\'t be opened.', unreachable: 'LorePort couldn\'t be reached. Please try again in a moment.' };
	try {
		text = JSON.parse( box.getAttribute( 'data-text' ) || 'null' ) || text;
	} catch ( e ) {}

	// Only LorePort's own https pages go in the frame or a link (never another site, or a javascript: address).
	function ours( address ) {
		try {
			var url = new URL( address );
			return url.origin === new URL( origin ).origin && ( url.protocol === 'https:' || url.protocol === 'http:' );
		} catch ( e ) {
			return false;
		}
	}
	// The LorePort sections this frame keeps in step with (from LorePort's menu).
	var sections = [];
	try {
		sections = JSON.parse( box.getAttribute( 'data-sections' ) || '[]' );
	} catch ( e ) {}
	var inside = new RegExp( '^/(' + sections.map( function ( s ) {
		return s.replace( /[^a-z0-9_-]/g, '' );
	} ).join( '|' ) + ')(/|$|\\?)' );

	function fit() {
		var top = frame.getBoundingClientRect().top + window.scrollY;
		frame.style.height = Math.max( 480, window.innerHeight - top - 24 ) + 'px';
	}

	function fail( message, openUrl ) {
		loading.hidden = true;
		error.hidden = false;
		error.querySelector( 'p' ).textContent = message;
		if ( openUrl && ours( openUrl ) ) {
			var link = document.createElement( 'a' );
			link.href = openUrl;
			link.target = '_blank';
			link.rel = 'noopener';
			link.className = 'button';
			link.style.marginLeft = '8px';
			link.textContent = text.open;
			error.querySelector( 'p' ).appendChild( link );
		}
	}

	var signedInAt = 0;

	// Asks WordPress for a fresh one-use sign-in link and opens it in the frame.
	function open( path ) {
		var body = new FormData();
		body.append( 'action', 'loreport_embed_link' );
		body.append( '_ajax_nonce', box.getAttribute( 'data-nonce' ) );
		body.append( 'path', path );
		signedInAt = Date.now();

		fetch( box.getAttribute( 'data-ajax' ), { method: 'POST', body: body, credentials: 'same-origin' } )
			.then( function ( response ) {
				return response.json();
			} )
			.then( function ( result ) {
				if ( ! result.success ) {
					frame.hidden = true;
					fail( ( result.data && result.data.message ) || text.failed, result.data && result.data.open );
					return;
				}
				if ( ! ours( result.data.url ) ) {
					fail( text.failed );
					return;
				}
				frame.hidden = false;
				fit();
				frame.src = result.data.url;
			} )
			.catch( function () {
				fail( text.unreachable );
			} );
	}

	frame.addEventListener( 'load', function () {
		loading.hidden = true;
	} );
	open( box.getAttribute( 'data-path' ) );

	window.addEventListener( 'resize', fit );

	// The frame tells us which LorePort page it's on.
	window.addEventListener( 'message', function ( event ) {
		var data = event.data;
		if ( event.origin !== origin || event.source !== frame.contentWindow || ! data || data.source !== 'loreport' ) {
			return;
		}
		// The frame's session ended (a long idle spell, or the key changed): sign in
		// again at the same page. Automatically at most once a minute, so a browser
		// that blocks the frame's cookie gets LorePort's "Open LorePort" page, not a
		// loop; a click on the frame's Refresh button (manual) always goes through.
		if ( data.type === 'expired' ) {
			if ( data.manual === true || Date.now() - signedInAt > 60000 ) {
				var url = new URL( window.location.href );
				var path = typeof data.path === 'string' && inside.test( data.path ) ? data.path : ( url.searchParams.get( 'path' ) || box.getAttribute( 'data-path' ) );
				open( path );
			}
			return;
		}
		if ( data.type !== 'navigate' ) {
			return;
		}
		if ( typeof data.path !== 'string' || ! inside.test( data.path ) ) {
			return;
		}
		var url = new URL( window.location.href );
		url.searchParams.set( 'path', data.path );
		window.history.replaceState( null, '', url.toString() );
		if ( typeof data.title === 'string' && data.title ) {
			document.title = data.title.replace( / - LorePort$/, '' ) + ' ‹ LorePort';
		}
	} );
}() );
