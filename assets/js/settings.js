/**
 * Media File Fixer — settings screen.
 *
 * - Section navigation (General / Advanced) with hash support.
 * - Saves through the REST endpoint `media-file-fixer/v1/settings` (cookie auth + nonce via apiFetch).
 */
( function ( wp, config ) {
	'use strict';

	const { __ } = wp.i18n;

	function initSections( form ) {
		const links = Array.from( form.querySelectorAll( '[data-mff-section-link]' ) );
		const panels = Array.from( form.querySelectorAll( '[data-mff-section]' ) );

		if ( links.length < 2 ) {
			return;
		}

		function show( id, updateHash ) {
			const target = panels.find( ( panel ) => panel.id === id ) ? id : panels[ 0 ].id;

			panels.forEach( ( panel ) => panel.classList.toggle( 'is-hidden', panel.id !== target ) );
			links.forEach( ( link ) => {
				const active = link.getAttribute( 'data-mff-section-link' ) === target;
				link.classList.toggle( 'is-active', active );

				if ( active ) {
					link.setAttribute( 'aria-current', 'true' );
				} else {
					link.removeAttribute( 'aria-current' );
				}
			} );

			if ( updateHash ) {
				window.history.replaceState( null, '', '#' + target );
			}
		}

		links.forEach( ( link ) => {
			link.addEventListener( 'click', ( event ) => {
				event.preventDefault();
				show( link.getAttribute( 'data-mff-section-link' ), true );
			} );
		} );

		show( window.location.hash.replace( '#', '' ), false );
	}

	function setStatus( element, type, message ) {
		element.hidden = false;
		element.classList.toggle( 'is-success', type === 'success' );
		element.classList.toggle( 'is-error', type === 'error' );
		element.textContent = message;
	}

	function initSave( form ) {
		const button = form.querySelector( '[data-mff-settings-save]' );
		const status = form.querySelector( '[data-mff-settings-status]' );

		form.addEventListener( 'submit', ( event ) => {
			event.preventDefault();

			if ( button.disabled ) {
				return;
			}

			const data = {};

			form.querySelectorAll( 'input[type="checkbox"][name]:not(:disabled)' ).forEach( ( input ) => {
				data[ input.name ] = input.checked;
			} );

			button.disabled = true;
			button.classList.add( 'is-busy' );
			button.setAttribute( 'aria-busy', 'true' );
			status.hidden = true;

			wp.apiFetch( {
				path: '/' + config.restNamespace + '/settings',
				method: 'POST',
				data,
			} )
				.then( ( saved ) => {
					Object.keys( saved || {} ).forEach( ( key ) => {
						const input = form.querySelector( 'input[type="checkbox"][name="' + key + '"]' );

						if ( input ) {
							input.checked = Boolean( saved[ key ] );
						}
					} );

					setStatus( status, 'success', __( 'Settings saved.', 'media-file-fixer' ) );
				} )
				.catch( ( error ) => {
					const message = error && error.message ? error.message : __( 'Settings could not be saved. Please try again.', 'media-file-fixer' );

					setStatus( status, 'error', message );
					// Keep technical detail available for troubleshooting without exposing it in the UI.
					window.console.error( '[Media File Fixer] Settings save failed', error );
				} )
				.finally( () => {
					button.disabled = false;
					button.classList.remove( 'is-busy' );
					button.removeAttribute( 'aria-busy' );
				} );
		} );
	}

	/**
	 * "Delete analytics data": one confirmed request to the plugin's own REST route, which sends the
	 * deletion request to Media File Fixer.
	 *
	 * @param {HTMLElement} form Settings form.
	 */
	function initAnalyticsDelete( form ) {
		const button = form.querySelector( '[data-mff-analytics-delete]' );
		const box = form.querySelector( '[data-mff-analytics]' );

		if ( ! button || ! box ) {
			return;
		}

		const status = box.querySelector( '[data-mff-analytics-status]' );
		const state = box.querySelector( '[data-mff-analytics-state]' );

		button.addEventListener( 'click', () => {
			// eslint-disable-next-line no-alert -- A deletion deserves an explicit confirmation.
			if ( button.disabled || ! window.confirm( __( 'Delete the installation analytics already sent from this site? This sends one deletion request to Media File Fixer.', 'media-file-fixer' ) ) ) {
				return;
			}

			button.disabled = true;
			button.setAttribute( 'aria-busy', 'true' );
			status.hidden = true;

			wp.apiFetch( { path: '/' + config.restNamespace + '/analytics/delete', method: 'POST' } )
				.then( ( answer ) => {
					setStatus( status, 'success', answer && answer.message ? answer.message : __( 'Deleted.', 'media-file-fixer' ) );
					if ( state ) {
						state.textContent = __( 'No installation analytics from this site are on record.', 'media-file-fixer' );
					}
					button.hidden = true;
				} )
				.catch( ( error ) => {
					setStatus( status, 'error', error && error.message ? error.message : __( 'The deletion request could not be sent. Please try again.', 'media-file-fixer' ) );
					button.disabled = false;
				} )
				.finally( () => button.removeAttribute( 'aria-busy' ) );
		} );
	}

	wp.domReady( () => {
		const form = document.querySelector( '.mff-app [data-mff-settings-form]' );

		if ( form && config && config.restNamespace ) {
			initSections( form );
			initSave( form );
			initAnalyticsDelete( form );
		}
	} );
} )( window.wp, window.mediaFileFixerAdmin );
