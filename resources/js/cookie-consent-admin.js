import '../scss/cookie-consent-admin.scss';

// Přepínání záložek (Vzhled/GTM/Texty i jazykové taby uvnitř Textů) řeší sdílený
// admin.js (.smrk-tab-bar[data-tab-group] + .smrk-tab-panel) — tady zůstává jen
// specifická admin JS pro tuhle stránku (color picker, výběr Stránky pro odkazy,
// generátor stránek Podmínky/Zásady).
( function ( $ ) {
	$( function () {
		$( '.smrk-cc-color-field' ).wpColorPicker();

		document.querySelectorAll( '.smrk-cc-page-picker' ).forEach( function ( select ) {
			select.addEventListener( 'change', function () {
				if ( ! select.value ) {
					return;
				}

				var target = document.getElementById( select.getAttribute( 'data-target' ) );

				if ( target ) {
					target.value = select.value;
				}
			} );
		} );

		initSubmitButtonToggle();
		initPageGenerator();
	} );
} )( jQuery );

/**
 * "Uložit nastavení" dole patří k formuláři Vzhled/GTM/Texty — na Generátoru stránek
 * (vlastní AJAX ukládání, viz initPageGenerator()) by jen matlo a při kliknutí smazalo
 * rozpracovaná pole, která se do hlavního formuláře vůbec neposílají (nemají name).
 * Na Dokumentaci (data-tab="ostatni") nejsou žádná pole k uložení vůbec.
 */
function initSubmitButtonToggle() {
	var tabButtons  = document.querySelectorAll( '.smrk-tab-bar[data-tab-group="cc-main"] .smrk-tab' );
	var submitRow   = document.getElementById( 'smrk-cc-submit-row' );
	var noSubmitTabs = [ 'generator', 'ostatni' ];

	if ( ! tabButtons.length || ! submitRow ) {
		return;
	}

	function sync() {
		var activeTab = document.querySelector( '.smrk-tab-bar[data-tab-group="cc-main"] .smrk-tab.is-active' );
		submitRow.hidden = !! activeTab && -1 !== noSubmitTabs.indexOf( activeTab.getAttribute( 'data-tab' ) );
	}

	tabButtons.forEach( function ( btn ) {
		// setTimeout 0: počkat, až sdílený admin.js nejdřív sám přepne is-active/hidden.
		btn.addEventListener( 'click', function () {
			setTimeout( sync, 0 );
		} );
	} );

	sync();
}

/**
 * Nejjednodušší možná šablonovací syntaxe (bez knihovny): {{#KLIC}}...{{/KLIC}}
 * zobrazí blok jen když je vars[KLIC] pravdivé, {{KLIC}} je prostá náhrada (i celým
 * kusem HTML — viz FORMULARE_SEKCE/UCET_SEKCE, které si skládá JS samo).
 */
function renderTemplate( tpl, vars ) {
	tpl = tpl.replace( /{{#(\w+)}}([\s\S]*?){{\/\1}}/g, function ( match, key, inner ) {
		return vars[ key ] ? inner : '';
	} );

	return tpl.replace( /{{(\w+)}}/g, function ( match, key ) {
		return null != vars[ key ] ? vars[ key ] : '';
	} );
}

// Ruční skládání z YYYY-MM-DD (hodnota <input type="date">) místo new Date().toLocale*()
// — ta by kolem půlnoci mohla datum posunout o den podle časové zóny prohlížeče.
function formatCzechDate( isoDate ) {
	var parts = isoDate.split( '-' );

	if ( 3 !== parts.length ) {
		return isoDate;
	}

	return parseInt( parts[ 2 ], 10 ) + '. ' + parseInt( parts[ 1 ], 10 ) + '. ' + parts[ 0 ];
}

/**
 * Zkopíruje jako skutečné rich-text HTML (Clipboard API's ClipboardItem), aby se
 * po vložení do bloku editoru vytvořily reálné heading/list bloky, ne text s
 * viditelnými <h2> tagy. Fallback na obyčejný text, když ClipboardItem není k dispozici.
 */
async function copyRichText( html, plain ) {
	try {
		if ( window.ClipboardItem ) {
			await navigator.clipboard.write( [
				new ClipboardItem( {
					'text/html': new Blob( [ html ], { type: 'text/html' } ),
					'text/plain': new Blob( [ plain ], { type: 'text/plain' } ),
				} ),
			] );

			return true;
		}
	} catch ( e ) {
		// spadnout na plain text fallback níž
	}

	try {
		await navigator.clipboard.writeText( plain );

		return true;
	} catch ( e ) {
		return false;
	}
}

function createFieldRow( placeholder, value ) {
	var row = document.createElement( 'div' );
	row.className = 'smrk-cc-generator-formfield-row';

	var input = document.createElement( 'input' );
	input.type = 'text';
	input.className = 'regular-text';
	input.placeholder = placeholder;
	input.value = value || '';

	var btn = document.createElement( 'button' );
	btn.type = 'button';
	btn.className = 'button-link-delete';
	btn.setAttribute( 'data-action', 'remove-field' );
	btn.innerHTML = '&times;';

	row.appendChild( input );
	row.appendChild( btn );

	return row;
}

function createFormBlock() {
	var block = document.createElement( 'div' );
	block.className = 'smrk-cc-generator-form-block';
	block.innerHTML = '<div class="smrk-cc-generator-form-block__header">'
		+ '<input type="text" class="regular-text" data-cc-form-name placeholder="Název formuláře, např. Kontaktní formulář">'
		+ '<button type="button" class="button-link-delete" data-action="remove-form">Odebrat formulář</button>'
		+ '</div>'
		+ '<p class="description">Jaká pole tenhle formulář sbírá?</p>'
		+ '<div class="smrk-cc-generator-formfields-list"></div>'
		+ '<button type="button" class="button" data-action="add-field" data-placeholder="Název pole">+ Přidat pole</button>';

	block.querySelector( '.smrk-cc-generator-formfields-list' ).appendChild( createFieldRow( 'např. Jméno', '' ) );

	return block;
}

/**
 * Formuláře (jméno + jejich pole) se skládají celé v JS — šablona sama neumí smyčku
 * přes pole záznamů, jen prostou náhradu/podmínku (viz renderTemplate výše). Web může
 * mít víc formulářů (kontaktní, poptávkový...), každý s jinými poli.
 */
function collectForms( card ) {
	var forms = [];

	card.querySelectorAll( '.smrk-cc-generator-form-block' ).forEach( function ( block ) {
		var nameInput = block.querySelector( '[data-cc-form-name]' );
		var name       = nameInput ? nameInput.value.trim() : '';
		var fields     = [];

		block.querySelectorAll( '.smrk-cc-generator-formfield-row input' ).forEach( function ( input ) {
			if ( input.value.trim() ) {
				fields.push( input.value.trim() );
			}
		} );

		if ( name && fields.length ) {
			forms.push( { name: name, fields: fields } );
		}
	} );

	return forms;
}

function buildFormsSectionHtml( forms ) {
	var items = forms.map( function ( form ) {
		return '<li><strong>' + form.name + '</strong> — ' + form.fields.join( ', ' ) + '</li>';
	} ).join( '' );

	return '<h4>Formuláře na webu</h4>'
		+ '<p>Pokud nás kontaktujete prostřednictvím některého z formulářů na webu, zpracováváme následující údaje:</p>'
		+ '<ul>' + items + '</ul>'
		+ '<p>Účelem je vyřízení vašeho dotazu či poptávky. Právním základem je náš oprávněný zájem na vyřízení požadavku, případně jednání o uzavření smlouvy. Údaje uchováváme po dobu nezbytnou k vyřízení požadavku a přiměřenou dobu poté, nejdéle však 2 roky.</p>';
}

function buildAccountSectionHtml() {
	return '<h4>Uživatelský účet</h4>'
		+ '<p>Web nabízí sekci dostupnou po přihlášení. Pro její zpřístupnění zpracováváme přihlašovací údaje (e-mail, heslo v zašifrované podobě) a údaje o vaší aktivitě v rámci účtu.</p>'
		+ '<p>Účelem je poskytnutí přístupu k této sekci a zajištění jejího fungování. Právním základem je plnění smlouvy (registrace/vytvoření účtu). Údaje uchováváme po dobu trvání účtu a přiměřenou dobu poté, nejdéle však 2 roky od poslední aktivity.</p>';
}

function initPageGenerator() {
	var data = window.smrkCcPageGenerator;

	if ( ! data ) {
		return;
	}

	var panel = document.querySelector( '.smrk-tab-panel[data-tab="generator"]' );

	if ( ! panel ) {
		return;
	}

	// Enter v libovolném textovém poli generátoru (i dynamicky přidaném) nesmí odeslat
	// obalující formulář nastavení modulu.
	panel.addEventListener( 'keydown', function ( e ) {
		if ( 'Enter' !== e.key ) {
			return;
		}

		var target = e.target;

		if ( target && 'INPUT' === target.tagName && [ 'text', 'email', 'date' ].indexOf( target.type ) !== -1 ) {
			e.preventDefault();
		}
	} );

	var sharedFields = panel.querySelectorAll( '[data-cc-shared-field]' );

	function sharedVars() {
		var vars = {};

		sharedFields.forEach( function ( field ) {
			var key = field.getAttribute( 'data-cc-shared-field' );

			if ( 'datum' === key ) {
				return;
			}

			vars[ key.toUpperCase() ] = field.value.trim();
		} );

		var datumField        = panel.querySelector( '[data-cc-shared-field="datum"]' );
		vars.DATUM_UCINNOSTI = datumField && datumField.value ? formatCzechDate( datumField.value ) : '';

		return vars;
	}

	/**
	 * Ukládá se server-side (ne jen do prohlížeče), ať jde stránku kdykoliv v budoucnu
	 * i z jiného počítače snadno přegenerovat — viz ajax_save_generator_data(). Volá se
	 * před samotným Vygenerovat/Vytvořit stránku, ne za běhu psaní (žádný debounce navíc).
	 */
	async function saveGeneratorData() {
		var privacyCard    = panel.querySelector( '.smrk-cc-generator-card[data-doc="privacy-policy"]' );
		var forms          = privacyCard ? collectForms( privacyCard ) : [];
		var accountToggleEl = privacyCard ? privacyCard.querySelector( '[data-cc-account-toggle]' ) : null;

		var body = new URLSearchParams();
		body.append( 'action', 'smrk_cc_save_generator_data' );
		body.append( 'nonce', data.nonce );

		sharedFields.forEach( function ( field ) {
			body.append( 'company[' + field.getAttribute( 'data-cc-shared-field' ) + ']', field.value );
		} );

		forms.forEach( function ( form, index ) {
			body.append( 'forms[' + index + '][name]', form.name );
			form.fields.forEach( function ( fieldName, fieldIndex ) {
				body.append( 'forms[' + index + '][fields][' + fieldIndex + ']', fieldName );
			} );
		} );

		if ( accountToggleEl && accountToggleEl.checked ) {
			body.append( 'account_section', '1' );
		}

		try {
			await fetch( data.ajaxUrl, {
				method: 'POST',
				headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
				body: body,
			} );
		} catch ( e ) {
			// Tichý fail — generování/vytvoření stránky proběhne i tak, jen se neuloží pro příště.
		}
	}

	panel.querySelectorAll( '.smrk-cc-generator-card' ).forEach( function ( card ) {
		var docKey        = card.getAttribute( 'data-doc' );
		var template      = data.templates[ docKey ] || '';
		var preview       = card.querySelector( '.smrk-cc-generator-preview' );
		var generateBtn   = card.querySelector( '[data-action="generate"]' );
		var copyBtn       = card.querySelector( '[data-action="copy"]' );
		var copyStatus    = card.querySelector( '.smrk-cc-generator-copy-status' );
		var pageBtn       = card.querySelector( '[data-action="create-page"]' );
		var formsToggle   = card.querySelector( '[data-cc-forms-toggle]' );
		var formsWrap     = card.querySelector( '.smrk-cc-generator-formfields' );
		var formsList     = card.querySelector( '.smrk-cc-generator-forms-list' );
		var accountToggle = card.querySelector( '[data-cc-account-toggle]' );

		if ( formsToggle && formsWrap ) {
			formsToggle.addEventListener( 'change', function () {
				formsWrap.hidden = ! formsToggle.checked;
			} );
		}

		if ( formsWrap && formsList ) {
			formsWrap.addEventListener( 'click', function ( e ) {
				if ( e.target.closest( '[data-action="add-form"]' ) ) {
					formsList.appendChild( createFormBlock() );

					return;
				}

				var removeForm = e.target.closest( '[data-action="remove-form"]' );

				if ( removeForm ) {
					removeForm.closest( '.smrk-cc-generator-form-block' ).remove();

					return;
				}

				var addField = e.target.closest( '[data-action="add-field"]' );

				if ( addField ) {
					addField.closest( '.smrk-cc-generator-form-block' )
						.querySelector( '.smrk-cc-generator-formfields-list' )
						.appendChild( createFieldRow( addField.getAttribute( 'data-placeholder' ), '' ) );

					return;
				}

				var removeField = e.target.closest( '[data-action="remove-field"]' );

				if ( removeField ) {
					removeField.closest( '.smrk-cc-generator-formfield-row' ).remove();
				}
			} );
		}

		if ( generateBtn ) {
			generateBtn.addEventListener( 'click', async function () {
				generateBtn.disabled = true;
				await saveGeneratorData();
				generateBtn.disabled = false;

				var vars = sharedVars();
				vars.ANALYTICS       = data.categories.analytics;
				vars.MARKETING       = data.categories.marketing;
				vars.ODKAZ_PODMINKY  = data.links.terms_url || '#';
				vars.ODKAZ_ZASADY    = data.links.privacy_url || '#';

				if ( formsToggle ) {
					var forms = collectForms( card );
					vars.FORMULARE_SEKCE = ( formsToggle.checked && forms.length ) ? buildFormsSectionHtml( forms ) : '';
				}

				if ( accountToggle ) {
					vars.UCET_SEKCE = accountToggle.checked ? buildAccountSectionHtml() : '';
				}

				preview.innerHTML  = renderTemplate( template, vars );
				preview.hidden     = false;
				copyBtn.hidden     = false;
				copyStatus.hidden  = true;
			} );
		}

		if ( copyBtn ) {
			copyBtn.addEventListener( 'click', async function () {
				var ok = await copyRichText( preview.innerHTML, preview.innerText );
				copyStatus.textContent = ok ? copyStatus.getAttribute( 'data-success' ) : copyStatus.getAttribute( 'data-error' );
				copyStatus.hidden = false;

				setTimeout( function () {
					copyStatus.hidden = true;
				}, 3000 );
			} );
		}

		if ( pageBtn ) {
			pageBtn.addEventListener( 'click', async function () {
				pageBtn.disabled = true;

				await saveGeneratorData();

				try {
					var response = await fetch( data.ajaxUrl, {
						method: 'POST',
						headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
						body: new URLSearchParams( {
							action: 'smrk_cc_generate_page',
							nonce: data.nonce,
							doc: docKey,
							title: data.titles[ docKey ],
						} ),
					} );

					var json = await response.json();

					if ( json.success && json.data && json.data.edit_url ) {
						var stateWrap = card.querySelector( '.smrk-cc-generator-page-state' );
						stateWrap.innerHTML = '';

						var text = document.createElement( 'span' );
						text.className = 'smrk-cc-generator-page-exists';
						text.textContent = 'Stránka již existuje. ';

						var link = document.createElement( 'a' );
						link.href = json.data.edit_url;
						link.target = '_blank';
						link.rel = 'noopener';
						link.textContent = 'Upravit';

						text.appendChild( link );
						stateWrap.appendChild( text );

						window.open( json.data.edit_url, '_blank' );
					} else {
						window.alert( ( json.data && json.data.message ) || 'Nepodařilo se vytvořit stránku.' );
						pageBtn.disabled = false;
					}
				} catch ( e ) {
					window.alert( 'Nepodařilo se vytvořit stránku.' );
					pageBtn.disabled = false;
				}
			} );
		}
	} );
}
