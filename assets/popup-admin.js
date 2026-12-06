/* LorePort → Settings → Popup: choosing the popup's image from the Media Library. */
( function () {
	var choose = document.getElementById( 'loreport-popup-image-choose' );
	var clear = document.getElementById( 'loreport-popup-image-clear' );
	var input = document.getElementById( 'loreport-popup-image-id' );
	var preview = document.getElementById( 'loreport-popup-image-preview' );
	if ( ! choose || ! input || ! window.wp || ! window.wp.media ) {
		return;
	}
	var frame;

	function show( url ) {
		preview.innerHTML = '';
		if ( url ) {
			var img = document.createElement( 'img' );
			img.src = url;
			img.alt = '';
			preview.appendChild( img );
		}
		clear.hidden = ! url;
	}

	choose.addEventListener( 'click', function ( event ) {
		event.preventDefault();
		if ( ! frame ) {
			frame = window.wp.media( {
				title: choose.getAttribute( 'data-title' ),
				button: { text: choose.getAttribute( 'data-button' ) },
				library: { type: 'image' },
				multiple: false,
			} );
			frame.on( 'select', function () {
				var image = frame.state().get( 'selection' ).first().toJSON();
				var sizes = image.sizes || {};
				input.value = String( image.id );
				show( ( sizes.medium || sizes.thumbnail || image ).url );
			} );
		}
		frame.open();
	} );

	clear.addEventListener( 'click', function ( event ) {
		event.preventDefault();
		input.value = '0';
		show( '' );
	} );
}() );
