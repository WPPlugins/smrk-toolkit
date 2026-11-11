import '../scss/seo-settings.scss';

( function () {
	document.addEventListener( 'DOMContentLoaded', function () {
		var button       = document.getElementById( 'smrk-seo-og-image-button' );
		var removeButton = document.getElementById( 'smrk-seo-og-image-remove' );
		var input        = document.getElementById( 'smrk-seo-og-image-id' );
		var preview      = document.getElementById( 'smrk-seo-og-image-preview' );

		if ( ! button || ! window.wp || ! window.wp.media ) {
			return;
		}

		var frame;

		button.addEventListener( 'click', function ( e ) {
			e.preventDefault();

			if ( frame ) {
				frame.open();
				return;
			}

			frame = window.wp.media( {
				title: button.getAttribute( 'data-title' ),
				button: { text: button.getAttribute( 'data-button-text' ) },
				multiple: false,
				library: { type: 'image' },
			} );

			frame.on( 'select', function () {
				var attachment = frame.state().get( 'selection' ).first().toJSON();
				var previewUrl = ( attachment.sizes && attachment.sizes.medium ) ? attachment.sizes.medium.url : attachment.url;

				input.value = attachment.id;
				preview.src = previewUrl;
				preview.hidden = false;
				removeButton.hidden = false;
			} );

			frame.open();
		} );

		if ( removeButton ) {
			removeButton.addEventListener( 'click', function ( e ) {
				e.preventDefault();
				input.value = '';
				preview.hidden = true;
				removeButton.hidden = true;
			} );
		}

		document.querySelectorAll( '[data-copy-target]' ).forEach( function ( copyButton ) {
			copyButton.addEventListener( 'click', async function () {
				var target = document.getElementById( copyButton.getAttribute( 'data-copy-target' ) );

				if ( ! target ) {
					return;
				}

				try {
					await navigator.clipboard.writeText( target.value );
				} catch ( err ) {
					target.select();
					document.execCommand( 'copy' );
				}

				var original = copyButton.getAttribute( 'data-copy-label' );
				copyButton.textContent = copyButton.getAttribute( 'data-copied-label' );

				setTimeout( function () {
					copyButton.textContent = original;
				}, 2000 );
			} );
		} );
	} );
} )();
