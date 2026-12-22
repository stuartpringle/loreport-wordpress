/* The press kit's Copy buttons: bios copied as plain text. */
document.addEventListener( 'click', function ( e ) {
	var button = e.target.closest( '[data-loreport-copy]' );
	if ( ! button || ! navigator.clipboard ) {
		return;
	}
	var label = button.textContent;
	navigator.clipboard.writeText( button.getAttribute( 'data-loreport-copy' ) ).then( function () {
		button.textContent = button.getAttribute( 'data-loreport-copied' );
		setTimeout( function () { button.textContent = label; }, 1500 );
	} );
} );
