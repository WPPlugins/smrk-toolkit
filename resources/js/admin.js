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

	buttons.forEach( function ( btn ) {
		btn.addEventListener( 'click', function () {
			var tab = btn.getAttribute( 'data-tab' );

			buttons.forEach( function ( b ) {
				b.classList.toggle( 'is-active', b === btn );
			} );

			panels.forEach( function ( panel ) {
				panel.hidden = panel.getAttribute( 'data-tab' ) !== tab;
			} );
		} );
	} );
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
