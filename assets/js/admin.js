/**
 * Media File Fixer — shared admin app behaviour.
 *
 * - Accessible tabs ([data-mff-tabs]) with arrow-key navigation.
 * - Copy-to-clipboard buttons ([data-mff-copy="input-id"]).
 * - Auto-submitting filter selects ([data-mff-autosubmit]).
 * - Keeps the active sub-navigation item visible when the nav row scrolls horizontally.
 *
 * Exposes a small namespace on window.mediaFileFixerAdmin for other plugin scripts.
 */
( function ( wp, config ) {
	'use strict';

	const { __ } = wp.i18n;

	/**
	 * Activates a tab and shows its panel.
	 *
	 * @param {HTMLElement} tab        Tab to activate.
	 * @param {boolean}     moveFocus  Whether to focus the tab.
	 */
	function activateTab( tab, moveFocus ) {
		const tablist = tab.closest( '[role="tablist"]' );

		if ( ! tablist ) {
			return;
		}

		tablist.querySelectorAll( '[role="tab"]' ).forEach( ( candidate ) => {
			const selected = candidate === tab;
			const panel = document.getElementById( candidate.getAttribute( 'aria-controls' ) );

			candidate.setAttribute( 'aria-selected', selected ? 'true' : 'false' );
			candidate.tabIndex = selected ? 0 : -1;

			if ( panel ) {
				panel.hidden = ! selected;
			}
		} );

		if ( moveFocus ) {
			tab.focus();
		}
	}

	function initTabs() {
		document.querySelectorAll( '.mff-app [data-mff-tabs]' ).forEach( ( container ) => {
			const tabs = Array.from( container.querySelectorAll( '[role="tab"]' ) );

			tabs.forEach( ( tab ) => {
				tab.addEventListener( 'click', () => activateTab( tab, false ) );

				tab.addEventListener( 'keydown', ( event ) => {
					const index = tabs.indexOf( tab );
					const isRtl = document.documentElement.dir === 'rtl';
					let next = null;

					switch ( event.key ) {
						case 'ArrowRight':
							next = tabs[ ( index + ( isRtl ? -1 : 1 ) + tabs.length ) % tabs.length ];
							break;
						case 'ArrowLeft':
							next = tabs[ ( index + ( isRtl ? 1 : -1 ) + tabs.length ) % tabs.length ];
							break;
						case 'Home':
							next = tabs[ 0 ];
							break;
						case 'End':
							next = tabs[ tabs.length - 1 ];
							break;
					}

					if ( next ) {
						event.preventDefault();
						activateTab( next, true );
					}
				} );
			} );
		} );

		// Buttons elsewhere on the page that open a specific tab.
		document.querySelectorAll( '.mff-app [data-mff-tab-target]' ).forEach( ( trigger ) => {
			trigger.addEventListener( 'click', () => {
				const tab = document.getElementById( trigger.getAttribute( 'data-mff-tab-target' ) );

				if ( tab ) {
					activateTab( tab, true );
					tab.scrollIntoView( { behavior: 'smooth', block: 'nearest' } );
				}
			} );
		} );
	}

	/**
	 * Copies text, falling back to a selection-based copy on insecure (http) origins.
	 *
	 * @param {HTMLInputElement} input Field holding the text.
	 * @return {Promise<void>} Resolves when copied.
	 */
	function copyText( input ) {
		if ( window.navigator.clipboard && window.isSecureContext ) {
			return window.navigator.clipboard.writeText( input.value );
		}

		return new Promise( ( resolve, reject ) => {
			input.select();
			const copied = document.execCommand( 'copy' );
			input.setSelectionRange( 0, 0 );

			if ( copied ) {
				resolve();
			} else {
				reject( new Error( 'execCommand copy failed' ) );
			}
		} );
	}

	function initCopyButtons() {
		document.querySelectorAll( '.mff-app [data-mff-copy]' ).forEach( ( button ) => {
			button.addEventListener( 'click', () => {
				const input = document.getElementById( button.getAttribute( 'data-mff-copy' ) );

				if ( ! input ) {
					return;
				}

				copyText( input )
					.then( () => {
						button.classList.add( 'is-copied' );
						wp.a11y.speak( __( 'Copied to clipboard.', 'media-file-fixer' ) );
						window.setTimeout( () => button.classList.remove( 'is-copied' ), 2000 );
					} )
					.catch( () => {
						input.select();
						wp.a11y.speak( __( 'Copy failed. The text is selected so you can copy it manually.', 'media-file-fixer' ) );
					} );
			} );
		} );
	}

	function initAutoSubmit() {
		document.querySelectorAll( '.mff-app [data-mff-autosubmit]' ).forEach( ( control ) => {
			control.addEventListener( 'change', () => control.form?.requestSubmit?.() );
		} );
	}

	function revealActiveNavItem() {
		const nav = document.querySelector( '.mff-app .mff-appnav' );
		const active = nav && nav.querySelector( '.is-active' );

		if ( ! active || nav.scrollWidth <= nav.clientWidth ) {
			return;
		}

		// Scroll only the nav row (never the page) so the current section is visible.
		const offset = active.offsetLeft - ( nav.clientWidth - active.offsetWidth ) / 2;
		nav.scrollLeft = Math.max( 0, offset );
	}

	window.mediaFileFixerAdmin = Object.assign( config || {}, { activateTab } );

	wp.domReady( () => {
		initTabs();
		initCopyButtons();
		initAutoSubmit();
		revealActiveNavItem();
	} );
} )( window.wp, window.mediaFileFixerAdmin );
