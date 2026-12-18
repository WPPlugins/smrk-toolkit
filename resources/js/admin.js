import '../scss/admin.scss';

// Sdílený admin bundle SMRK. Moduly si sem postupně přidávají vlastní vstupní body,
// např.: import './reorder.js';

// Řádek "CPT/taxonomie" na settings stránkách (Řazení, SEO, ...) — zaškrtnutím
// hlavního checkboxu se odkryje/skryje blok pokročilých voleb pro daný řádek.
document.querySelectorAll( '.smrk-reorder-config-row__toggle' ).forEach( function ( toggle ) {
	toggle.addEventListener( 'change', function () {
		var options = toggle.closest( '.smrk-reorder-config-row' ).querySelector( '.smrk-reorder-config-row__options' );
		if ( options ) {
			options.hidden = ! toggle.checked;
		}
	} );
} );

// "Viditelnost v menu" checkbox je zdvojený (dlaždice v tabu Moduly + řádek
// v tabu Oprávnění) se stejným name="smrk_menu_visible[]" — bez synchronizace
// by se needitovaný duplikát z druhé záložky odeslal se svým původním stavem
// a přepsal by změnu provedenou v té druhé. Přepnutí jednoho proto zrcadlí
// stav do všech ostatních se stejnou value.
document.querySelectorAll( 'input[name="smrk_menu_visible[]"]' ).forEach( function ( checkbox ) {
	checkbox.addEventListener( 'change', function () {
		document.querySelectorAll( 'input[name="smrk_menu_visible[]"][value="' + checkbox.value + '"]' ).forEach( function ( other ) {
			other.checked = checkbox.checked;
		} );
	} );
} );

// Obecné přepínání záložek na settings stránkách — <div class="smrk-tab-bar"
// data-tab-group="x"><button class="smrk-tab" data-tab="a">...</button>...</div>
// + sourozenecké panely <div class="smrk-tab-panel" data-tab-group="x" data-tab="a">.
// Panely zůstávají uvnitř společného <form>, takže jejich pole se odešlou i skrytá
// (jeden Uložit pod všemi taby). Jedna stránka může mít víc nezávislých skupin.
document.querySelectorAll( '.smrk-tab-bar[data-tab-group]' ).forEach( function ( bar ) {
	var group   = bar.getAttribute( 'data-tab-group' );
	var buttons = bar.querySelectorAll( '.smrk-tab[data-tab]' );
	var panels  = document.querySelectorAll( '.smrk-tab-panel[data-tab-group="' + group + '"]' );

	// Volitelně <input type="hidden" data-smrk-active-tab="x"> — odešle aktivní záložku,
	// server po uložení přesměruje s #x-<tab> a stejná záložka se znovu otevře.
	var activeInputs = document.querySelectorAll( 'input[data-smrk-active-tab="' + group + '"]' );

	buttons.forEach( function ( btn ) {
		btn.addEventListener( 'click', function () {
			var tab = btn.getAttribute( 'data-tab' );

			buttons.forEach( function ( b ) {
				b.classList.toggle( 'is-active', b === btn );
			} );

			panels.forEach( function ( panel ) {
				panel.hidden = panel.getAttribute( 'data-tab' ) !== tab;
			} );

			activeInputs.forEach( function ( input ) {
				input.value = group + '-' + tab;
			} );
		} );
	} );

	if ( window.location.hash.indexOf( '#' + group + '-' ) === 0 ) {
		var initial = bar.querySelector( '.smrk-tab[data-tab="' + CSS.escape( window.location.hash.slice( group.length + 2 ) ) + '"]' );

		if ( initial ) {
			initial.click();
		}
	}
} );

// Potvrzení před nevratnou akcí (smazání, obnova zálohy…) — odkaz/tlačítko
// s data-smrk-confirm="Text otázky", místo inline onclick v šabloně.
// U <form> se ptá při odeslání (místo inline onsubmit).
document.querySelectorAll( '[data-smrk-confirm]' ).forEach( function ( el ) {
	el.addEventListener( 'FORM' === el.tagName ? 'submit' : 'click', function ( event ) {
		if ( ! window.confirm( el.getAttribute( 'data-smrk-confirm' ) ) ) {
			event.preventDefault();
		}
	} );
} );

// <select data-smrk-autosubmit> odešle svůj formulář hned po změně hodnoty.
document.querySelectorAll( 'select[data-smrk-autosubmit]' ).forEach( function ( select ) {
	select.addEventListener( 'change', function () {
		if ( select.form ) {
			select.form.submit();
		}
	} );
} );

// Zkopírování / stažení obsahu <textarea> (např. drop-in advanced-cache.php v Cache Lite):
// <button data-smrk-copy="id-textarey"> a <button data-smrk-download="id-textarey" data-smrk-filename="soubor.php">.
document.querySelectorAll( '[data-smrk-copy]' ).forEach( function ( button ) {
	button.addEventListener( 'click', async function () {
		var source = document.getElementById( button.getAttribute( 'data-smrk-copy' ) );

		if ( ! source ) {
			return;
		}

		try {
			await navigator.clipboard.writeText( source.value );
		} catch ( err ) {
			source.select();
			document.execCommand( 'copy' );
		}

		if ( button.hasAttribute( 'data-smrk-copied-label' ) ) {
			var original = button.textContent;
			button.textContent = button.getAttribute( 'data-smrk-copied-label' );

			setTimeout( function () {
				button.textContent = original;
			}, 2000 );
		}
	} );
} );

document.querySelectorAll( '[data-smrk-download]' ).forEach( function ( button ) {
	button.addEventListener( 'click', function () {
		var source = document.getElementById( button.getAttribute( 'data-smrk-download' ) );

		if ( ! source ) {
			return;
		}

		var url  = URL.createObjectURL( new Blob( [ source.value ], { type: 'text/plain' } ) );
		var link = document.createElement( 'a' );

		link.href     = url;
		link.download = button.getAttribute( 'data-smrk-filename' ) || 'download.txt';
		document.body.appendChild( link );
		link.click();
		link.remove();
		URL.revokeObjectURL( url );
	} );
} );
