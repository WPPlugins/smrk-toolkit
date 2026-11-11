import '../scss/reorder.scss';

( function ( $ ) {
	// ------------------------------------------------------------------
	// Animace přeřazení šipkami — FLIP (zaznamenat pozice, provést změnu v DOM,
	// odanimovat rozdíl) + krátký barevný záblesk na přesunuté položce.
	// ------------------------------------------------------------------

	function animateReorder( $items, mutate ) {
		var first = new Map();

		$items.each( function () {
			first.set( this, this.getBoundingClientRect() );
		} );

		mutate();

		first.forEach( function ( firstRect, el ) {
			var lastRect = el.getBoundingClientRect();
			var dx = firstRect.left - lastRect.left;
			var dy = firstRect.top - lastRect.top;

			if ( ! dx && ! dy ) {
				return;
			}

			el.style.transition = 'none';
			el.style.transform = 'translate(' + dx + 'px, ' + dy + 'px)';

			requestAnimationFrame( function () {
				el.style.transition = 'transform 220ms ease';
				el.style.transform = '';
				el.addEventListener( 'transitionend', function onEnd() {
					el.style.transition = '';
					el.removeEventListener( 'transitionend', onEnd );
				} );
			} );
		} );
	}

	function flashRow( $item ) {
		var $row = $item.children( '.smrk-reorder-row' );

		$row.addClass( 'is-flash' );
		setTimeout( function () {
			$row.removeClass( 'is-flash' );
		}, 500 );
	}

	// ------------------------------------------------------------------
	// Posty — plochý seznam (nativní menu_order)
	// ------------------------------------------------------------------

	function refreshPostArrows( $list ) {
		var $items = $list.children( 'li' );

		$items.each( function ( index ) {
			var $row = $( this ).children( '.smrk-reorder-row' );
			$row.find( '.smrk-move-up' ).prop( 'disabled', 0 === index );
			$row.find( '.smrk-move-down' ).prop( 'disabled', index === $items.length - 1 );
		} );
	}

	function persistPosts( config, $list ) {
		var order = $list
			.children( 'li' )
			.map( function () {
				return $( this ).data( 'id' );
			} )
			.get();

		var payload = {
			action: 'smrk_reorder_posts',
			nonce: config.nonce,
			post_type: $list.data( 'post-type' ) || config.postType,
			offset: $list.data( 'offset' ) || 0,
			order: order,
		};

		// Řazení uvnitř konkrétního termu (deep-link "Řazení příspěvků", nebo
		// vnořený seznam uvnitř accordionu na stránce Pořadí) — data-taxonomy/
		// data-term na konkrétním seznamu dovolí serveru sestavit správný meta
		// klíč (accordion má na stránce víc nezávislých seznamů najednou).
		var taxonomy = $list.data( 'taxonomy' ) || config.taxonomy;
		var term = $list.data( 'term' ) || config.term;

		if ( taxonomy && term ) {
			payload.taxonomy = taxonomy;
			payload.term = term;
		}

		$.post( config.ajaxUrl, payload );
	}

	function setupPostsList( $list, config ) {
		if ( $.fn.sortable ) {
			$list.sortable( {
				items: '> li',
				handle: '.smrk-reorder-handle',
				axis: 'y',
				cursor: 'move',
				opacity: 0.7,
				update: function () {
					refreshPostArrows( $list );
					persistPosts( config, $list );
				},
			} );
		}

		$list.on( 'click', '.smrk-move-up, .smrk-move-down', function () {
			var $btn = $( this );
			var $item = $btn.closest( 'li' );

			animateReorder( $list.children( 'li' ), function () {
				if ( $btn.hasClass( 'smrk-move-up' ) ) {
					var $prev = $item.prev( 'li' );
					if ( $prev.length ) {
						$item.insertBefore( $prev );
					}
				} else {
					var $next = $item.next( 'li' );
					if ( $next.length ) {
						$item.insertAfter( $next );
					}
				}
			} );

			flashRow( $item );
			refreshPostArrows( $list );
			persistPosts( config, $list );
		} );

		refreshPostArrows( $list );
	}

	// Stránka Pořadí může mít víc nezávislých seznamů najednou — buď jeden
	// (plochý seznam / jeden term), nebo víc (accordion se seznamem uvnitř
	// každé rozbalené kategorie).
	function initPosts( config ) {
		$( '.smrk-reorder-list' ).each( function () {
			setupPostsList( $( this ), config );
		} );
	}

	function initAccordion() {
		var $accordion = $( '#smrk-taxonomy-accordion' );

		if ( ! $accordion.length ) {
			return;
		}

		$accordion.on( 'click', '.smrk-accordion-term__toggle', function () {
			var $btn = $( this );
			var $body = $btn.closest( '.smrk-accordion-term' ).children( '.smrk-accordion-term__body' );

			$body.toggle();
			$btn.toggleClass( 'is-collapsed' );
			$btn.attr( 'aria-expanded', $btn.hasClass( 'is-collapsed' ) ? 'false' : 'true' );
		} );
	}

	// ------------------------------------------------------------------
	// Termy — vnořený strom (pořadí + re-parenting)
	// ------------------------------------------------------------------

	function serializeTree( $ul ) {
		var nodes = [];

		$ul.children( 'li' ).each( function () {
			var $li = $( this );
			var $childList = $li.children( '.smrk-term-children' );

			nodes.push( {
				id: $li.data( 'id' ),
				children: $childList.length ? serializeTree( $childList ) : [],
			} );
		} );

		return nodes;
	}

	function persistTerms( config, $root ) {
		$.post( config.ajaxUrl, {
			action: 'smrk_reorder_terms_tree',
			nonce: config.nonce,
			taxonomy: config.taxonomy,
			tree: serializeTree( $root.children( '.smrk-term-children' ) ),
		} );
	}

	function refreshTermArrows( $root ) {
		$root.find( '.smrk-term-children' ).each( function () {
			var $ul = $( this );
			var $items = $ul.children( 'li' );

			$items.each( function ( index ) {
				var $row = $( this ).children( '.smrk-reorder-row' );
				$row.find( '.smrk-move-up' ).prop( 'disabled', 0 === index );
				$row.find( '.smrk-move-down' ).prop( 'disabled', index === $items.length - 1 );
			} );
		} );
	}

	// Přetažením se může termu, který dřív žádné děti neměl, objevit první dítě
	// (nebo naopak o poslední dítě přijít) — podle toho doplní/odebere tlačítko
	// pro sbalení/rozbalení (viz vždy přítomný, ale případně prázdný .smrk-term-children).
	function refreshToggles( $root ) {
		$root.find( '.smrk-reorder-item' ).each( function () {
			var $item = $( this );
			var $row = $item.children( '.smrk-reorder-row' );
			var $children = $item.children( '.smrk-term-children' );
			var hasChildren = $children.children( 'li' ).length > 0;
			var $toggle = $row.children( '.smrk-toggle' );
			var $spacer = $row.children( '.smrk-toggle-spacer' );

			if ( hasChildren && ! $toggle.length ) {
				var $btn = $(
					'<button type="button" class="smrk-toggle" aria-expanded="true"><span class="dashicons dashicons-arrow-down-alt2"></span></button>'
				);

				if ( $spacer.length ) {
					$spacer.replaceWith( $btn );
				} else {
					$row.prepend( $btn );
				}
			} else if ( ! hasChildren && $toggle.length ) {
				$toggle.replaceWith( '<span class="smrk-toggle-spacer"></span>' );
			}
		} );
	}

	function makeSortable( $ul, config, $root ) {
		if ( ! $.fn.sortable ) {
			return;
		}

		$ul.sortable( {
			items: '> li',
			handle: '.smrk-reorder-handle',
			connectWith: '.smrk-term-children',
			cursor: 'move',
			opacity: 0.7,
			placeholder: 'smrk-term-placeholder',
			// Bez tohohle si jQuery UI pozici/rozměry connectWith kontejnerů
			// změří jen jednou na startu tažení — prázdný seznam, kterému teprve
			// za chvíli (v "start" callbacku) přidáme CSS třídu pro viditelnou
			// drop-zónu, by tak zůstal navždy se zapamatovanou nulovou velikostí.
			refreshPositions: true,
			start: function () {
				// CSS :empty tady nejde použít — PHP šablona nechává mezi <ul> a </ul>
				// bílé znaky (odsazení), takže i "prázdný" seznam má text node dítě.
				$root.find( '.smrk-term-children' ).each( function () {
					if ( 0 === $( this ).children( 'li' ).length ) {
						$( this ).addClass( 'smrk-empty-dropzone' );
					}
				} );
			},
			stop: function () {
				$root.find( '.smrk-empty-dropzone' ).removeClass( 'smrk-empty-dropzone' );
				refreshTermArrows( $root );
				refreshToggles( $root );
				persistTerms( config, $root );
			},
		} );
	}

	function initTerms( config ) {
		var $root = $( '#smrk-reorder-terms-tree' );

		if ( ! $root.length ) {
			return;
		}

		$root.find( '.smrk-term-children' ).each( function () {
			makeSortable( $( this ), config, $root );
		} );

		$root.on( 'click', '.smrk-move-up, .smrk-move-down', function () {
			var $btn = $( this );
			var $item = $btn.closest( 'li' );
			var $siblings = $item.parent().children( 'li' );

			animateReorder( $siblings, function () {
				if ( $btn.hasClass( 'smrk-move-up' ) ) {
					var $prev = $item.prev( 'li' );
					if ( $prev.length ) {
						$item.insertBefore( $prev );
					}
				} else {
					var $next = $item.next( 'li' );
					if ( $next.length ) {
						$item.insertAfter( $next );
					}
				}
			} );

			flashRow( $item );
			refreshTermArrows( $root );
			persistTerms( config, $root );
		} );

		$root.on( 'click', '.smrk-toggle', function () {
			var $btn = $( this );
			var $item = $btn.closest( 'li' );
			var $children = $item.children( '.smrk-term-children' );

			$children.toggle();
			$btn.toggleClass( 'is-collapsed' );
			$btn.attr( 'aria-expanded', $btn.hasClass( 'is-collapsed' ) ? 'false' : 'true' );
		} );

		refreshTermArrows( $root );
	}

	document.addEventListener( 'DOMContentLoaded', function () {
		var config = window.smrkReorder;

		if ( ! config || ! window.jQuery ) {
			return;
		}

		if ( 'post' === config.mode ) {
			initPosts( config );
			initAccordion();
		} else if ( 'term' === config.mode ) {
			initTerms( config );
		}
	} );
} )( window.jQuery );
