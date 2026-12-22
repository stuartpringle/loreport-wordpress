/* The "LorePort books" block in the editor. Plain JavaScript, no build step.
   The books are drawn by PHP (LorePort_Books_Display), shown here as a preview. */
( function ( wp ) {
	var el = wp.element.createElement;
	var useState = wp.element.useState;
	var useEffect = wp.element.useEffect;
	var __ = wp.i18n.__;
	var InspectorControls = wp.blockEditor.InspectorControls;
	var useBlockProps = wp.blockEditor.useBlockProps;
	var PanelBody = wp.components.PanelBody;
	var SelectControl = wp.components.SelectControl;
	var RangeControl = wp.components.RangeControl;
	var ToggleControl = wp.components.ToggleControl;
	var TextControl = wp.components.TextControl;
	var ServerSideRender = wp.serverSideRender;

	function useOptions() {
		var state = useState( null );
		useEffect( function () {
			wp.apiFetch( { path: '/loreport/v1/books-options' } )
				.then( function ( options ) { state[ 1 ]( options ); } )
				.catch( function () { state[ 1 ]( { books: [], series: [] } ); } );
		}, [] );
		return state[ 0 ] || { books: [], series: [] };
	}

	function choices( items, first ) {
		return [ { label: first, value: '' } ].concat( items.map( function ( item ) { return { label: item.name, value: item.id }; } ) );
	}

	wp.blocks.registerBlockType( 'loreport/books', {
		edit: function ( props ) {
			var a = props.attributes;
			var set = props.setAttributes;
			var options = useOptions();

			return el( 'div', useBlockProps(),
				el( InspectorControls, null,
					el( PanelBody, { title: __( 'Books', 'loreport' ) },
						el( SelectControl, { label: __( 'Show', 'loreport' ), value: a.show, options: [
							{ label: __( 'Books', 'loreport' ), value: 'books' },
							{ label: __( 'One series', 'loreport' ), value: 'series' },
							{ label: __( 'One book', 'loreport' ), value: 'book' },
							{ label: __( 'The featured book', 'loreport' ), value: 'featured' },
							{ label: __( "A book's page (praise, signup, sample, series)", 'loreport' ), value: 'page' },
							{ label: __( 'Writing progress', 'loreport' ), value: 'progress' },
							{ label: __( 'Press kit (bios, photos, books, contact)', 'loreport' ), value: 'presskit' },
						], onChange: function ( v ) { set( { show: v } ); } } ),
						a.show === 'books' && el( SelectControl, { label: __( 'Which books', 'loreport' ), value: a.seriesId, options: choices( options.series, __( 'All books', 'loreport' ) ), onChange: function ( v ) { set( { seriesId: v } ); } } ),
						a.show === 'books' && el( SelectControl, { label: __( 'Layout', 'loreport' ), value: a.layout, options: [
							{ label: __( 'Grid of covers', 'loreport' ), value: 'grid' },
							{ label: __( 'List with details and buy buttons', 'loreport' ), value: 'list' },
						], onChange: function ( v ) { set( { layout: v } ); } } ),
						a.show === 'books' && el( RangeControl, { label: __( 'How many (0 for all)', 'loreport' ), value: a.limit, min: 0, max: 24, onChange: function ( v ) { set( { limit: v || 0 } ); } } ),
						a.show === 'series' && el( SelectControl, { label: __( 'Series', 'loreport' ), value: a.seriesId, options: choices( options.series, __( 'Choose a series', 'loreport' ) ), onChange: function ( v ) { set( { seriesId: v } ); } } ),
						( a.show === 'book' || a.show === 'page' || a.show === 'progress' ) && el( SelectControl, { label: __( 'Book', 'loreport' ), value: a.bookId, options: choices( options.books, a.show === 'page' ? __( 'The book in the address (?book=slug)', 'loreport' ) : ( a.show === 'progress' ? __( 'Every book you share progress for', 'loreport' ) : __( 'Choose a book', 'loreport' ) ) ), onChange: function ( v ) { set( { bookId: v } ); } } ),
						a.show === 'progress' && el( ToggleControl, { label: __( 'Show the word count', 'loreport' ), help: __( 'Such as "55,800 of 90,000 words". Readers always see the percent or stage.', 'loreport' ), checked: a.words, onChange: function ( v ) { set( { words: v } ); } } ),
						a.show === 'progress' && el( ToggleControl, { label: __( 'Show writing events', 'loreport' ), help: __( 'Such as your 50K November bar, from a month before it starts until a month after it ends, when you share it in LorePort.', 'loreport' ), checked: a.events, onChange: function ( v ) { set( { events: v } ); } } ),
						a.show === 'presskit' && el( ToggleControl, { label: __( 'Show the books', 'loreport' ), checked: a.buttons, onChange: function ( v ) { set( { buttons: v } ); } } ),
						a.show === 'presskit' && el( ToggleControl, { label: __( 'Download buttons', 'loreport' ), help: __( 'A zip of the photos, covers and bios, and the one-page sheet, from LorePort. Shown while the press kit is public in LorePort.', 'loreport' ), checked: a.downloads, onChange: function ( v ) { set( { downloads: v } ); } } ),
						a.show === 'books' && a.layout === 'grid' && el( ToggleControl, { label: __( 'Buy buttons under each cover', 'loreport' ), checked: a.buttons, onChange: function ( v ) { set( { buttons: v } ); } } ),
						( a.show === 'books' || a.show === 'page' || a.show === 'progress' ) && el( TextControl, { label: __( 'Books link to', 'loreport' ), help: __( 'Empty for no link, "loreport" for the book\'s LorePort page, or an address on this site with {slug} in it, such as /book/?book={slug}.', 'loreport' ), value: a.link === 'none' ? '' : a.link, onChange: function ( v ) { set( { link: v || 'none' } ); } } )
					)
				),
				el( 'div', { style: { pointerEvents: 'none' } },
					el( ServerSideRender, { block: 'loreport/books', attributes: a } )
				)
			);
		},
		save: function () { return null; },
	} );
} )( window.wp );
