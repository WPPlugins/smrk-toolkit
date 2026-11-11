import '../scss/seo-meta-box.scss';

( function () {
	function attachCounter( field ) {
		var max = parseInt( field.getAttribute( 'data-smrk-limit' ), 10 );

		if ( ! max ) {
			return;
		}

		var counter = document.createElement( 'div' );
		counter.className = 'smrk-seo-counter';
		field.insertAdjacentElement( 'afterend', counter );

		function update() {
			var len = field.value.length;
			counter.textContent = len + ' / ' + max;
			counter.classList.toggle( 'is-over', len > max );
			counter.classList.toggle( 'is-near', len <= max && len > max * 0.9 );
		}

		field.addEventListener( 'input', update );
		update();
	}

	// Kopíruje SeoModule::replace_title_tokens() na straně klienta pro živý náhled.
	function resolveTitleTemplate( template, config ) {
		var normalized = template.replace( /\{\{\s*([a-z0-9_.]+)\s*\}\}/gi, '{{$1}}' );

		return normalized
			.split( '{{title}}' ).join( config.defaultTitle )
			.split( '{{site.title}}' ).join( config.siteTitle )
			.split( '{{site.description}}' ).join( config.siteDescription )
			.split( '{{sep}}' ).join( config.sep )
			.trim();
	}

	function initTitlePreview() {
		var field   = document.getElementById( 'smrk_seo_title' );
		var preview = document.getElementById( 'smrk-seo-title-preview' );
		var config  = window.smrkSeoTitlePreview;

		if ( ! field || ! preview || ! config ) {
			return;
		}

		function update() {
			var template = field.value || field.getAttribute( 'placeholder' ) || '';
			preview.textContent = resolveTitleTemplate( template, config );
		}

		field.addEventListener( 'input', update );
		update();
	}

	function initOgToggle() {
		var checkbox = document.getElementById( 'smrk_seo_og_custom' );
		var fields   = document.getElementById( 'smrk-seo-og-fields' );

		if ( ! checkbox || ! fields ) {
			return;
		}

		checkbox.addEventListener( 'change', function () {
			fields.hidden = ! checkbox.checked;
		} );
	}

	document.addEventListener( 'DOMContentLoaded', function () {
		// Bez omezení na .smrk-seo-meta-box — stejné počítadlo se používá i pro
		// pole v globálním nastavení modulu (výchozí meta popis).
		document.querySelectorAll( '[data-smrk-limit]' ).forEach( attachCounter );
		initTitlePreview();
		initOgToggle();
	} );
} )();
