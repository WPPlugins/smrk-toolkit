import '../scss/breadcrumbs-admin.scss';

// Přepínání záložek (Domů/Oddělovač/CPT/Nastavení/Dokumentace) řeší sdílený admin.js
// (.smrk-tab-bar[data-tab-group] + .smrk-tab-panel) — tady zůstává jen specifická
// admin JS: přepínání Text/Vlastní HTML polí a živý náhled trasy per CPT.
// Bez DOMContentLoaded wrapperu — enqueue je ve footeru (viz Vite::enqueue), DOM
// je v tu chvíli už hotový (stejná konvence jako admin.js/cookie-consent-admin.js).
initModeToggles();
initCptPreview();

function initModeToggles() {
	document.querySelectorAll( '[data-bc-mode-toggle]' ).forEach( function ( radio ) {
		radio.addEventListener( 'change', function () {
			var group = radio.getAttribute( 'data-bc-mode-toggle' );

			document.querySelectorAll( '[data-bc-mode-field^="' + group + '-"]' ).forEach( function ( field ) {
				var isMatch = field.getAttribute( 'data-bc-mode-field' ) === group + '-' + radio.value;
				field.hidden = ! isMatch;
			} );
		} );
	} );
}

/**
 * Náhled je záměrně nezávislý na skutečném obsahu Domů/Oddělovač (jiný tab, může
 * mít neuložené HTML apod.) — jen orientační, textový: pevné "Domů" (pokud je
 * zapnuté) a pevný oddělovač ">", ať je náhled vždy čitelný a předvídatelný.
 */
function initCptPreview() {
	var rows = document.querySelectorAll( '.smrk-bc-cpt-row' );

	if ( ! rows.length ) {
		return;
	}

	var homeEnabled = document.getElementById( 'smrk_bc_home_enabled' );
	var SEPARATOR    = '>';

	function updateRow( row ) {
		var taxSelect  = row.querySelector( '[data-bc-taxonomy]' );
		var pageSelect = row.querySelector( '[data-bc-archive-page]' );
		var previewEl  = row.querySelector( '.smrk-bc-preview-text' );

		if ( ! previewEl ) {
			return;
		}

		var parts = [];

		if ( homeEnabled && homeEnabled.checked ) {
			parts.push( 'Domů' );
		}

		var archiveLabel = '';

		if ( pageSelect ) {
			if ( 'none' === pageSelect.value ) {
				archiveLabel = '';
			} else if ( pageSelect.value ) {
				archiveLabel = pageSelect.options[ pageSelect.selectedIndex ].text;
			} else {
				archiveLabel = pageSelect.getAttribute( 'data-fallback-label' ) || '';
			}
		}

		if ( archiveLabel ) {
			parts.push( archiveLabel );
		}

		if ( taxSelect && taxSelect.value ) {
			var example = taxSelect.options[ taxSelect.selectedIndex ].getAttribute( 'data-example' );

			if ( example ) {
				parts.push( example );
			}
		}

		parts.push( row.getAttribute( 'data-example-title' ) );

		previewEl.textContent = parts.join( ' ' + SEPARATOR + ' ' );
	}

	function updateAll() {
		rows.forEach( updateRow );
	}

	if ( homeEnabled ) {
		homeEnabled.addEventListener( 'change', updateAll );
	}

	rows.forEach( function ( row ) {
		row.querySelectorAll( 'select' ).forEach( function ( select ) {
			select.addEventListener( 'change', function () {
				updateRow( row );
			} );
		} );
	} );

	updateAll();
}
