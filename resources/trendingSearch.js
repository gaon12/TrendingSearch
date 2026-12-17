( function () {
	'use strict';

	const defaultSelector = 'input[name="search"], input.mw-searchInput';
	const skinOptions = mw.config.get( 'wgTrendingSearchSkinOptions', {} );
	const customSelector = skinOptions.inputSelector;
	const api = new mw.Rest();
	const fallbackApi = new mw.Api();
	const panel = document.createElement( 'section' );
	const heading = document.createElement( 'h2' );
	const list = document.createElement( 'ol' );
	const hint = document.createElement( 'span' );
	const announcement = document.createElement( 'span' );
	let activeInput = null;
	let selectedIndex = -1;
	let composing = false;
	let dismissed = false;
	let terms = [];
	let renderedTerms = null;
	let refreshAt = 0;
	let pending = false;
	let timer;

	panel.className = 'ext-trendingsearch';
	if ( Number.isInteger( skinOptions.panelZIndex ) ) {
		panel.style.zIndex = String( skinOptions.panelZIndex );
	}
	if ( skinOptions.colorScheme ) {
		panel.dataset.colorScheme = skinOptions.colorScheme;
	}
	panel.hidden = true;
	heading.id = 'ext-trendingsearch-heading';
	heading.textContent = mw.msg( 'trendingsearch-heading' );
	hint.id = 'ext-trendingsearch-hint';
	hint.hidden = true;
	hint.textContent = mw.msg( 'trendingsearch-keyboard-hint' );
	announcement.className = 'ext-trendingsearch-announcement';
	announcement.setAttribute( 'aria-live', 'polite' );
	list.setAttribute( 'role', 'list' );
	panel.setAttribute( 'aria-labelledby', heading.id );
	panel.append( heading, list, hint, announcement );
	document.body.append( panel );

	function getSearchInput( element ) {
		if ( !( element instanceof HTMLInputElement ) || !element.form || element.disabled ||
			element.readOnly || ( element.type !== 'search' && element.type !== 'text' )
		) {
			return null;
		}
		if ( element.matches( defaultSelector ) ) {
			return element;
		}
		try {
			return customSelector && element.matches( customSelector ) ? element : null;
		} catch ( error ) {
			// A malformed site setting must leave the normal search field usable.
			return null;
		}
	}

	function setHint( input, visible ) {
		const descriptions = ( input.getAttribute( 'aria-describedby' ) || '' )
			.split( /\s+/ ).filter( ( id ) => id && id !== hint.id );
		if ( visible ) {
			descriptions.push( hint.id );
		}
		if ( descriptions.length ) {
			input.setAttribute( 'aria-describedby', descriptions.join( ' ' ) );
		} else {
			input.removeAttribute( 'aria-describedby' );
		}
	}

	function hide() {
		window.clearTimeout( timer );
		if ( !panel.hidden ) {
			highlight( -1 );
			panel.hidden = true;
			setHint( activeInput, false );
		}
	}

	function position() {
		if ( panel.hidden ) {
			return;
		}
		const bounds = activeInput.getBoundingClientRect();
		const viewport = window.visualViewport;
		const leftEdge = ( viewport ? viewport.offsetLeft : 0 ) + 8;
		const topEdge = ( viewport ? viewport.offsetTop : 0 ) + 8;
		const rightEdge = leftEdge + ( viewport ? viewport.width : document.documentElement.clientWidth ) - 16;
		const bottomEdge = topEdge + ( viewport ? viewport.height : window.innerHeight ) - 16;
		const width = Math.min( Math.max( bounds.width, 200 ), Math.max( 1, rightEdge - leftEdge ) );
		const rtl = getComputedStyle( activeInput ).direction === 'rtl';
		const edge = rtl ? bounds.right - width : bounds.left;
		const below = bottomEdge - bounds.bottom - 4;
		const above = bounds.top - topEdge - 4;
		panel.dir = rtl ? 'rtl' : 'ltr';
		panel.style.width = width + 'px';
		const contentHeight = panel.offsetHeight + list.scrollHeight - list.offsetHeight;
		const placeAbove = contentHeight > below && above > below;
		panel.style.left = Math.max( leftEdge, Math.min( edge, rightEdge - width ) ) + 'px';
		panel.style.maxHeight = Math.max( 0, placeAbove ? above : below ) + 'px';
		panel.style.top = ( placeAbove ? bounds.top - 4 : bounds.bottom + 4 ) + 'px';
		panel.classList.toggle( 'ext-trendingsearch-above', placeAbove );
	}

	function highlight( index ) {
		const previous = list.children[ selectedIndex ]?.firstElementChild;
		if ( previous ) {
			previous.removeAttribute( 'aria-current' );
		}
		selectedIndex = index;
		const button = list.children[ selectedIndex ]?.firstElementChild;
		announcement.textContent = renderedTerms?.[ index ] ?? '';
		if ( button ) {
			button.setAttribute( 'aria-current', 'true' );
			button.scrollIntoView( { block: 'nearest' } );
		}
	}

	function show() {
		if ( !terms.length ) {
			hide();
			return;
		}
		if ( renderedTerms !== terms ) {
			list.replaceChildren();
			for ( const [ index, term ] of terms.entries() ) {
				const item = document.createElement( 'li' );
				const button = document.createElement( 'button' );
				const rank = document.createElement( 'span' );
				rank.className = 'ext-trendingsearch-rank';
				rank.setAttribute( 'aria-hidden', 'true' );
				rank.textContent = ( index + 1 ) + '.';
				button.type = 'button';
				button.tabIndex = -1;
				button.append( rank, term );
				// Keep focus in skins that collapse the search box on blur.
				button.addEventListener( 'mousedown', ( event ) => event.preventDefault() );
				button.addEventListener( 'click', () => selectTerm( term ) );
				item.append( button );
				list.append( item );
			}
			renderedTerms = terms;
		}
		panel.hidden = false;
		setHint( activeInput, true );
		position();
	}

	function update() {
		if ( !activeInput || dismissed || composing || activeInput.value || selectedIndex >= 0 ||
			document.activeElement !== activeInput
		) {
			return;
		}
		if ( Date.now() < refreshAt ) {
			show();
			window.clearTimeout( timer );
			timer = window.setTimeout( update, Math.max( 1, refreshAt - Date.now() ) );
		} else if ( !pending ) {
			pending = true;
			api.get( '/trendingsearch/v1/ranking' ).catch( () => {
				return fallbackApi.get( { action: 'trendingsearch', formatversion: 2 } );
			} ).then( ( response ) => {
				const ranking = response.trendingsearch;
				if ( !Array.isArray( ranking?.terms ) || !Number.isFinite( ranking.refreshIn ) ) {
					throw new Error( 'Invalid trending search ranking' );
				}
				heading.textContent = mw.msg( ranking.source === 'views' ?
					'trendingsearch-popular-pages' :
					'trendingsearch-heading' );
				terms = ranking.terms;
				refreshAt = Date.now() + Math.max( 1, ranking.refreshIn ) * 1000;
			} ).catch( () => {
				terms = [];
				refreshAt = Date.now() + 5000;
			} ).always( () => {
				pending = false;
				update();
			} );
		}
	}

	function activate( input ) {
		if ( input !== activeInput ) {
			hide();
			activeInput = input;
			composing = false;
			dismissed = false;
		}
		update();
	}

	function dismiss( returnFocus ) {
		dismissed = true;
		if ( returnFocus && activeInput && activeInput.isConnected ) {
			activeInput.focus( { preventScroll: true } );
		}
		hide();
	}

	function selectTerm( term ) {
		const input = activeInput;
		if ( !input || !input.isConnected || !input.form ) {
			dismiss( false );
			return;
		}
		const form = input.form;
		dismiss( true );
		input.value = term;
		input.dispatchEvent( new Event( 'input', { bubbles: true } ) );
		form.requestSubmit();
	}

	document.addEventListener( 'focusin', ( event ) => {
		if ( !panel.contains( event.target ) ) {
			activate( getSearchInput( event.target ) );
		}
	} );
	document.addEventListener( 'focusout', () => {
		queueMicrotask( () => {
			if ( document.activeElement !== activeInput && !panel.contains( document.activeElement ) ) {
				activate( getSearchInput( document.activeElement ) );
			}
		} );
	} );
	document.addEventListener( 'pointerdown', ( event ) => {
		if ( activeInput && event.target === activeInput ) {
			dismissed = false;
			update();
		} else if ( !panel.contains( event.target ) ) {
			dismiss( false );
		}
	} );
	document.addEventListener( 'click', ( event ) => {
		const input = getSearchInput( event.target );
		if ( input && input === document.activeElement ) {
			dismissed = false;
			activate( input );
		}
	}, true );
	document.addEventListener( 'compositionstart', ( event ) => {
		if ( event.target === activeInput ) {
			composing = true;
			hide();
		}
	} );
	document.addEventListener( 'compositionend', ( event ) => {
		if ( event.target === activeInput ) {
			composing = false;
			update();
		}
	} );
	document.addEventListener( 'input', ( event ) => {
		if ( event.target === activeInput ) {
			dismissed = false;
			if ( composing || event.isComposing || activeInput.value ) {
				hide();
			} else {
				update();
			}
		}
	}, true );
	document.addEventListener( 'keydown', ( event ) => {
		if ( panel.hidden || event.isComposing ||
			( event.target !== activeInput && !panel.contains( event.target ) )
		) {
			return;
		}
		if ( event.key === 'Escape' ) {
			event.preventDefault();
			event.stopPropagation();
			dismiss( true );
		} else if ( event.key === 'Enter' && selectedIndex >= 0 ) {
			event.preventDefault();
			event.stopPropagation();
			selectTerm( renderedTerms[ selectedIndex ] );
		} else if ( event.key === 'ArrowDown' || event.key === 'ArrowUp' ) {
			event.preventDefault();
			event.stopPropagation();
			if ( event.key === 'ArrowDown' ) {
				highlight( Math.min( selectedIndex + 1, renderedTerms.length - 1 ) );
			} else if ( selectedIndex < 0 ) {
				highlight( renderedTerms.length - 1 );
			} else {
				highlight( selectedIndex - 1 );
				update();
			}
		}
	}, true );

	window.addEventListener( 'resize', position );
	window.addEventListener( 'scroll', position, true );
	if ( window.visualViewport ) {
		window.visualViewport.addEventListener( 'resize', position );
		window.visualViewport.addEventListener( 'scroll', position );
	}
	activate( getSearchInput( document.activeElement ) );
}() );
