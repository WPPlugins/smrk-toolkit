import '../scss/media-folders.scss';

// Panel se složkami pro Media Library — na hlavní stránce Médií vykreslený
// jako samostatný panel VEDLE wp.media Backbone gridu (#wp-media-grid), ne
// jako Backbone region uvnitř něj — subclassovat wp.media.view.MediaFrame.
// Manage je křehké a láme se mezi verzemi WP. WP core jádro
// (wp-admin/js/media.js) po vytvoření frame samo vystřelí custom event
// 'wp-media-grid-ready' na #wp-media-grid s frame instancí jako argumentem,
// to je jediný hook, který tenhle případ potřebuje.
//
// V libovolném wp.media MODALU (ACF pole, náhledový obrázek, tlačítko
// "Přidat médium", widgety, customizer...) žádný takový vlastní event
// k dispozici není — viz initModalSupport() níže, kde se místo toho obaluje
// tovární funkce wp.media() a panel se vkládá přímo do sdíleného
// AttachmentsBrowser view (stejná třída jako na hlavní stránce Médií).
//
// Filtrování v obou případech jede přes stejný mechanismus: vlastní prop na
// Backbone kolekci (viz applyFilter níže).
( function ( $ ) {
	var state = {
		folders: [],
		counts: {},
		uncategorized: 0,
		allCount: 0,
		active: '', // '' = Vše, 'uncategorized', nebo ID složky (string)
		frame: null,
		attachmentFolder: {}, // attachmentId -> folderId, přepisuje stav "zamrzlý" v compat.meta HTML (viz populateDetailSelect)
	};

	$( function () {
		var data = window.smrkMediaFolders;

		if ( ! data ) {
			return;
		}

		state.folders       = data.folders || [];
		state.counts        = data.counts || {};
		state.uncategorized = data.uncategorized || 0;
		state.allCount      = data.allCount || 0;

		var $grid = $( '#wp-media-grid' );

		if ( $grid.length ) {
			$grid.on( 'wp-media-grid-ready', function ( event, frame ) {
				state.frame = frame;
				mountSidebar( $grid, true );
			} );

			// Pojistka — pokud by 'wp-media-grid-ready' z nějakého důvodu už
			// proběhlo dřív, než se tenhle listener stihl připojit (pořadí
			// enqueue skriptů), frame už může být hotový.
			if ( window.wp && window.wp.media && window.wp.media.frames && window.wp.media.frames.browse ) {
				state.frame = window.wp.media.frames.browse;
				mountSidebar( $grid, true );
			}
		}

		initModalSupport();

		// Select složky v "Detailu souboru" (media_meta filtr, viz PHP) —
		// delegovaně na document, protože se vykresluje i mimo #wp-media-grid
		// (např. v modalu "Přidat médium" uvnitř editoru příspěvků).
		$( document ).on( 'change', '.smrk-mf-detail-select', function () {
			var attachmentId = parseInt( $( this ).data( 'attachment-id' ), 10 );
			var folderId      = parseInt( $( this ).val(), 10 );

			state.attachmentFolder[ attachmentId ] = folderId;

			if ( folderId ) {
				assignAttachments( [ attachmentId ], folderId );
			} else {
				ajax( 'smrk_mf_unassign', { attachment_ids: [ attachmentId ] } ).done( function ( response ) {
					if ( response && response.success ) {
						state.counts = response.data.counts;
						if ( $( '.smrk-mf-sidebar' ).length ) {
							renderList();
						}
					}
				} );
			}
		} );

		observeDetailSelects();
	} );

	function i18n( key ) {
		var strings = ( window.smrkMediaFolders && window.smrkMediaFolders.i18n ) || {};

		return strings[ key ] || key;
	}

	/**
	 * @param {jQuery} $grid
	 * @param {boolean} withGridLayout obalit #wp-media-grid do flex layoutu (jen jednou)
	 */
	function mountSidebar( $grid, withGridLayout ) {
		if ( $( '.smrk-mf-sidebar' ).length ) {
			renderList();
			return;
		}

		if ( withGridLayout ) {
			$grid.wrap( '<div class="smrk-mf-layout"></div>' );
		}

		var $sidebar = buildSidebarWrap();

		$grid.closest( '.smrk-mf-layout' ).prepend( $sidebar.closest( '.smrk-mf-wrap' ) );

		finishMount( $sidebar );
	}

	/**
	 * Panel složek uvnitř wp.media modalu (ACF pole, výběr náhledového
	 * obrázku, tlačítko "Přidat médium" v editoru, widgety, customizer...) —
	 * viz initModalSupport() níže, kde se frame instance získává. Vkládá se
	 * jako první potomek `.attachments-browser` (stejný Backbone view, jaký
	 * používá i hlavní stránka Médií), NIC z existujícího obsahu se nepřesouvá
	 * ani neobaluje — jen čistě CSS posun přes .smrk-mf-has-sidebar (viz scss).
	 *
	 * @param {Backbone.View} content aktuálně aktivní content region view (AttachmentsBrowser)
	 */
	function mountModalSidebar( content ) {
		if ( $( '.smrk-mf-sidebar' ).length ) {
			renderList();
			return;
		}

		var $sidebar = buildSidebarWrap();

		content.$el.addClass( 'smrk-mf-has-sidebar' ).prepend( $sidebar.closest( '.smrk-mf-wrap' ) );

		finishMount( $sidebar );
	}

	/**
	 * Některé vstupní body do stejného 'browse' content view (typicky ACF
	 * pole s JIŽ vybraným obrázkem — klik na náhled otevře frame rovnou na
	 * detailu TOHOTO souboru) mají grid `.attachments` schovaný přes
	 * display:none a místo něj zabírá celou šířku formulář detailu — v tu
	 * chvíli nedává procházení/filtrování podle složky smysl (nic se
	 * neprochází), panel proto na tu dobu schováme. Sleduje se přes
	 * MutationObserver, ne jednorázově při mountu, protože ke stejné
	 * změně může dojít i POZDĚJI v rámci stejné otevřené session (výběr
	 * jiného souboru, návrat zpět na "Knihovna médií" apod.).
	 */
	function watchGridVisibility( view ) {
		var root = view.$el[ 0 ];

		if ( ! root || root.smrkMfObserved ) {
			return;
		}

		root.smrkMfObserved = true;

		var sync = function () {
			var grid = view.$el.find( '.attachments' )[ 0 ];
			var visible = ! grid || 'none' !== getComputedStyle( grid ).display;

			$( '.smrk-mf-wrap' ).toggle( visible );
		};

		sync();

		var observer = new MutationObserver( sync );
		observer.observe( root, { attributes: true, attributeFilter: [ 'style', 'class' ], childList: true, subtree: true } );
	}

	function buildSidebarWrap() {
		var $wrap = $( '<div class="smrk-mf-wrap"></div>' );
		$wrap.append( $( '<h2 class="smrk-mf-title"></h2>' ).text( i18n( 'title' ) ) );

		var $sidebar = $( '<div class="smrk-mf-sidebar"></div>' );
		$wrap.append( $sidebar );

		return $sidebar;
	}

	function finishMount( $sidebar ) {
		// bindListEvents je delegované na $sidebar, který tu vznikl JEDNOU a dál se
		// jen maže/plní (viz renderList) — musí se navázat jen tady, jinak by se při
		// každém renderList() hromadily další a další handlery na tomtéž elementu
		// (klik na "přejmenovat" pak vyvolal window.prompt() vícekrát za sebou).
		bindListEvents( $sidebar );

		renderList();
		observeAttachments();
		preventUploaderHijack();
	}

	/**
	 * Modal (na rozdíl od hlavní stránky Médií) nevystřeluje žádný vlastní
	 * 'ready' event, který by šel poslouchat zvenčí — proto obalíme přímo
	 * tovární funkci wp.media() a na KAŽDÉ vytvořené frame instanci (bez
	 * ohledu na to, kdo ji vytvořil — ACF, jádro u náhledového obrázku,
	 * widgety, customizer...) navážeme na její 'content:render:browse' event.
	 * Ten je součástí stabilního, dlouhodobě neměnného Backbone rozhraní
	 * (wp.media.controller.Region), na rozdíl od subclassování celého frame —
	 * viz komentář nahoře souboru, proč se mu hlavní stránka Médií vyhýbá.
	 */
	function initModalSupport() {
		if ( ! window.wp || ! wp.media || 'function' !== typeof wp.media || wp.media.smrkMfWrapped ) {
			return;
		}

		var mediaFactory = wp.media;

		wp.media = function () {
			var frame = mediaFactory.apply( this, arguments );

			if ( frame && 'function' === typeof frame.on ) {
				// Backbone Region.render() vystřelí 'content:render:<mode>' se
				// SAMOTNÝM view jako argumentem (na frame.content.get() se
				// spoléhat nejde — v tuhle chvíli ještě vrací starou/prázdnou
				// hodnotu), ALE view samotné je v tenhle moment ještě odpojené
				// od live DOM (WP ho připojí až těsně POTÉ, mimo tenhle event,
				// ověřeno přes $.contains(document, view.$el[0])). setTimeout(0)
				// proto počká na konec aktuálního tick, kdy už je view
				// prokazatelně v DOM — jinak by se vložený panel ztratil.
				frame.on( 'content:render:browse', function ( view ) {
					if ( ! view || ! view.$el || ! view.$el.hasClass( 'attachments-browser' ) ) {
						return;
					}

					state.frame = frame;

					setTimeout( function () {
						mountModalSidebar( view );
						watchGridVisibility( view );
					}, 0 );
				} );
			}

			return frame;
		};

		$.extend( wp.media, mediaFactory );
		wp.media.smrkMfWrapped = true;
	}

	function renderList() {
		var $sidebar = $( '.smrk-mf-sidebar' );

		if ( ! $sidebar.length ) {
			return;
		}

		$sidebar.empty();

		var $list = $( '<ul class="smrk-mf-list"></ul>' );

		$list.append( buildRow( '', i18n( 'all' ), state.allCount, 'dashicons-admin-home' ) );
		$list.append( buildRow( 'uncategorized', i18n( 'uncategorized' ), state.uncategorized, 'dashicons-category' ) );

		// Vždy řazeno podle abecedy — server už tak vrací, ale pro jistotu i tady.
		var sorted = state.folders.slice().sort( function ( a, b ) {
			return a.name.localeCompare( b.name, undefined, { sensitivity: 'base' } );
		} );

		sorted.forEach( function ( folder ) {
			$list.append( buildRow( String( folder.id ), folder.name, state.counts[ folder.id ] || 0, 'dashicons-category', folder.id ) );
		} );

		$sidebar.append( $list );

		var $newFolderBtn = $( '<button type="button" class="button smrk-mf-new"></button>' ).text( i18n( 'newFolder' ) );
		$sidebar.append( $newFolderBtn );

		$newFolderBtn.on( 'click', function () {
			createFolder();
		} );

		makeFoldersDroppable( $sidebar );
	}

	function buildRow( value, label, count, icon, folderId ) {
		var $li = $( '<li class="smrk-mf-row"></li>' ).attr( 'data-value', value );

		if ( folderId ) {
			$li.attr( 'data-folder-id', folderId );
		}

		var $link = $( '<a href="#" class="smrk-mf-row__link"></a>' ).toggleClass( 'is-active', state.active === value );

		$link.append( $( '<span class="dashicons ' + icon + ' smrk-mf-row__icon" aria-hidden="true"></span>' ) );
		$link.append( $( '<span class="smrk-mf-row__label"></span>' ).text( label ) );
		$link.append( $( '<span class="smrk-mf-row__count"></span>' ).text( count ) );

		$li.append( $link );

		if ( folderId ) {
			var $actions = $( '<span class="smrk-mf-row__actions"></span>' );

			$actions.append(
				$( '<button type="button" class="smrk-mf-row__action" data-action="rename" title="' + i18n( 'rename' ) + '">&#9998;</button>' )
			);
			$actions.append(
				$( '<button type="button" class="smrk-mf-row__action" data-action="delete" title="' + i18n( 'delete' ) + '">&times;</button>' )
			);

			$li.append( $actions );
		}

		return $li;
	}

	function bindListEvents( $sidebar ) {
		$sidebar.on( 'click', '.smrk-mf-row__link', function ( e ) {
			e.preventDefault();
			var value = $( this ).closest( '.smrk-mf-row' ).attr( 'data-value' );
			selectFolder( value );
		} );

		$sidebar.on( 'click', '[data-action="rename"]', function ( e ) {
			e.preventDefault();
			e.stopPropagation();
			renameFolder( parseInt( $( this ).closest( '.smrk-mf-row' ).attr( 'data-folder-id' ), 10 ) );
		} );

		$sidebar.on( 'click', '[data-action="delete"]', function ( e ) {
			e.preventDefault();
			e.stopPropagation();
			deleteFolder( parseInt( $( this ).closest( '.smrk-mf-row' ).attr( 'data-folder-id' ), 10 ) );
		} );
	}

	function selectFolder( value ) {
		state.active = value;
		$( '.smrk-mf-row__link' ).removeClass( 'is-active' );
		$( '.smrk-mf-row[data-value="' + value + '"] > .smrk-mf-row__link' ).addClass( 'is-active' );

		applyFilter( value );
	}

	/**
	 * Filtrování gridu — přes prop 'include' (wp.media ho mapuje na
	 * 'post__in', viz wp-includes/js/media-models.js Query.propmap).
	 * NUTNĚ ne přes vlastní prop jméno: wp_ajax_query_attachments()
	 * (wp-admin/includes/ajax-actions.php) prožene $_REQUEST['query'] přes
	 * pevný whitelist klíčů ještě PŘED zavoláním filtru
	 * ajax_query_attachments_args, takže cizí klíč by server nikdy neviděl
	 * — 'post__in' na tom whitelistu je, proto funguje.
	 * wp.media.model.Query má na 'change' props automatický refetch (viz
	 * _changeQuery/_requery v media-models.js), takže stačí props.set().
	 */
	function applyFilter( value ) {
		if ( ! state.frame || ! state.frame.state ) {
			return;
		}

		var library = state.frame.state().get( 'library' );

		if ( ! library || ! library.props ) {
			return;
		}

		if ( ! value ) {
			library.props.set( { include: null } );
			return;
		}

		ajax( 'smrk_mf_get_ids', { folder: value } ).done( function ( response ) {
			if ( ! response || ! response.success ) {
				return;
			}

			var ids = response.data.ids;
			library.props.set( { include: ids.length ? ids : [ 0 ] } );
		} );
	}

	function ajax( action, extra ) {
		var payload = $.extend( { action: action, nonce: window.smrkMediaFolders.nonce }, extra || {} );

		return $.post( window.smrkMediaFolders.ajaxUrl, payload );
	}

	function refreshListData( done ) {
		ajax( 'smrk_mf_get_tree' ).done( function ( response ) {
			if ( response && response.success ) {
				state.folders       = response.data.folders;
				state.counts        = response.data.counts;
				state.uncategorized = response.data.uncategorized;
				state.allCount      = response.data.allCount;
			}

			renderList();
			refreshDetailSelects();

			if ( 'function' === typeof done ) {
				done();
			}
		} );
	}

	/**
	 * Select v "Detailu souboru" (media_meta filtr) je vykreslený server-side
	 * jen jednou, když WP poprvé natáhne data přílohy do Backbone modelu
	 * (Attachments.all je globální cache, model se znovu nefetchuje jen proto,
	 * že se znovu zobrazí) — bez zásahu by tak po vytvoření/přejmenování/
	 * smazání složky zůstal s starým seznamem, dokud by se stránka nenačetla
	 * znovu. Přestavíme ho z aktuálního state.folders a případně přepíšeme
	 * vybranou hodnotu z state.attachmentFolder (pokud jsme ji od načtení
	 * změnili tady v JS, ať zůstane konzistentní i po opětovném zobrazení).
	 */
	function populateDetailSelect( $select ) {
		var attachmentId = parseInt( $select.data( 'attachment-id' ), 10 );
		var current       = state.attachmentFolder.hasOwnProperty( attachmentId )
			? String( state.attachmentFolder[ attachmentId ] )
			: String( $select.val() );

		$select.empty();
		$select.append( $( '<option value="0"></option>' ).text( '— ' + i18n( 'uncategorized' ) + ' —' ) );

		state.folders.forEach( function ( folder ) {
			$select.append( $( '<option></option>' ).attr( 'value', folder.id ).text( folder.name ) );
		} );

		if ( ! $select.find( 'option[value="' + current + '"]' ).length ) {
			current = '0';
		}

		$select.val( current );
	}

	function refreshDetailSelects() {
		$( '.smrk-mf-detail-select' ).each( function () {
			populateDetailSelect( $( this ) );
		} );
	}

	/**
	 * WP vykreslí select znovu (se starými daty) pokaždé, když se otevře
	 * detail jiné přílohy — sleduj proto DOM průběžně, ne jen v okamžiku
	 * změny složek. Scope je celý document.body, protože se select může
	 * objevit i mimo #wp-media-grid (modal "Přidat médium" v editoru).
	 */
	function observeDetailSelects() {
		if ( ! window.MutationObserver ) {
			return;
		}

		var observer = new MutationObserver( function ( mutations ) {
			mutations.forEach( function ( mutation ) {
				Array.prototype.forEach.call( mutation.addedNodes, function ( node ) {
					if ( node.nodeType !== 1 ) {
						return;
					}

					if ( node.classList && node.classList.contains( 'smrk-mf-detail-select' ) ) {
						populateDetailSelect( $( node ) );
					}

					if ( node.querySelectorAll ) {
						$( node.querySelectorAll( '.smrk-mf-detail-select' ) ).each( function () {
							populateDetailSelect( $( this ) );
						} );
					}
				} );
			} );
		} );

		observer.observe( document.body, { childList: true, subtree: true } );
	}

	function createFolder() {
		var name = window.prompt( i18n( 'newFolderPrompt' ) );

		if ( ! name ) {
			return;
		}

		ajax( 'smrk_mf_create_folder', { name: name } ).done( function ( response ) {
			if ( response && response.success ) {
				refreshListData();
			} else {
				window.alert( ( response && response.data && response.data.message ) || 'Error' );
			}
		} );
	}

	function renameFolder( id ) {
		var folder = state.folders.filter( function ( f ) {
			return f.id === id;
		} )[ 0 ];

		var name = window.prompt( i18n( 'renamePrompt' ), folder ? folder.name : '' );

		if ( ! name ) {
			return;
		}

		ajax( 'smrk_mf_rename_folder', { id: id, name: name } ).done( function ( response ) {
			if ( response && response.success ) {
				refreshListData();
			}
		} );
	}

	function deleteFolder( id ) {
		if ( ! window.confirm( i18n( 'deleteConfirm' ) ) ) {
			return;
		}

		ajax( 'smrk_mf_delete_folder', { id: id } ).done( function ( response ) {
			if ( response && response.success ) {
				if ( state.active === String( id ) ) {
					state.active = '';
					applyFilter( '' );
				}

				refreshListData();
			}
		} );
	}

	function assignAttachments( attachmentIds, folderId ) {
		ajax( 'smrk_mf_assign', { attachment_ids: attachmentIds, folder_id: folderId } ).done( function ( response ) {
			if ( response && response.success ) {
				attachmentIds.forEach( function ( id ) {
					state.attachmentFolder[ id ] = folderId;
				} );

				state.counts = response.data.counts;
				renderList();
				refreshDetailSelects();
			}
		} );
	}

	// ------------------------------------------------------------------
	// Drag & drop přetažení náhledů příloh (vykreslovaných Backbonem, tedy
	// dynamicky a opakovaně) na položku v panelu. Nativní HTML5 DnD +
	// MutationObserver na kontejner náhledů, ať funguje i po scrollu/refetchi.
	// ------------------------------------------------------------------

	function observeAttachments() {
		var container = document.querySelector( '.attachments' );

		if ( ! container || ! window.MutationObserver ) {
			return;
		}

		function bindNode( node ) {
			if ( ! node.classList || ! node.classList.contains( 'attachment' ) ) {
				return;
			}

			node.setAttribute( 'draggable', 'true' );
			node.addEventListener( 'dragstart', onAttachmentDragStart );
			node.addEventListener( 'dragend', onAttachmentDragEnd );
		}

		Array.prototype.forEach.call( container.querySelectorAll( '.attachment' ), bindNode );

		var observer = new MutationObserver( function ( mutations ) {
			mutations.forEach( function ( mutation ) {
				Array.prototype.forEach.call( mutation.addedNodes, function ( node ) {
					if ( node.nodeType === 1 ) {
						bindNode( node );
					}
				} );
			} );
		} );

		observer.observe( container, { childList: true, subtree: true } );
	}

	/**
	 * WP core wp.Uploader (plupload) sleduje nativní dragenter/dragover na
	 * document.body a při JAKÉMKOLIV native drag přes stránku zobrazí overlay
	 * "přetáhni sem soubory pro nahrání" (viz wp-includes/js/media-views.js,
	 * UploaderWindow.show/hide na dropzone:enter/leave) — to platí i pro NÁŠ
	 * drag existující přílohy na složku, overlay by nám tak blokoval drop cíl.
	 * Řešení: po dobu vlastního tažení přidat na <body> třídu, která overlay
	 * přes CSS schová (viz media-folders.scss) — samotné nahrávání souborů
	 * ze systému tím není nijak ovlivněné, jen se po dobu přetažení existující
	 * přílohy nezobrazí zbytečný overlay.
	 */
	function preventUploaderHijack() {
		document.addEventListener( 'dragend', function () {
			document.body.classList.remove( 'smrk-mf-dragging' );
		} );
	}

	function onAttachmentDragStart( e ) {
		var id = this.getAttribute( 'data-id' );

		if ( ! id ) {
			return;
		}

		document.body.classList.add( 'smrk-mf-dragging' );

		// Podpora přetažení celého vícenásobného výběru, pokud je aktivní
		// (frame.state().get('selection')), jinak jen tenhle jeden náhled.
		var ids = [ id ];

		if ( state.frame && state.frame.state ) {
			var selection = state.frame.state().get( 'selection' );

			if ( selection && selection.length > 1 && selection.get( id ) ) {
				ids = selection.map( function ( model ) {
					return String( model.get( 'id' ) );
				} );
			}
		}

		e.dataTransfer.setData( 'text/smrk-attachment-ids', JSON.stringify( ids ) );
		e.dataTransfer.effectAllowed = 'move';
	}

	function onAttachmentDragEnd() {
		document.body.classList.remove( 'smrk-mf-dragging' );
	}

	function makeFoldersDroppable( $sidebar ) {
		$sidebar.find( '.smrk-mf-row[data-folder-id]' ).each( function () {
			var el = this;

			el.addEventListener( 'dragover', function ( e ) {
				if ( Array.prototype.indexOf.call( e.dataTransfer.types, 'text/smrk-attachment-ids' ) !== -1 ) {
					e.preventDefault();
					el.classList.add( 'is-drop-target' );
				}
			} );

			el.addEventListener( 'dragleave', function () {
				el.classList.remove( 'is-drop-target' );
			} );

			el.addEventListener( 'drop', function ( e ) {
				el.classList.remove( 'is-drop-target' );

				var raw = e.dataTransfer.getData( 'text/smrk-attachment-ids' );

				if ( ! raw ) {
					return;
				}

				e.preventDefault();

				var ids      = JSON.parse( raw ).map( function ( v ) {
					return parseInt( v, 10 );
				} );
				var folderId = parseInt( $( el ).attr( 'data-folder-id' ), 10 );

				assignAttachments( ids, folderId );
			} );
		} );
	}
} )( jQuery );
