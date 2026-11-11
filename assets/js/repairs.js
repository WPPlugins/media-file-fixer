/**
 * Undoing a repair from the Repair History detail.
 *
 * Nothing is sent until "Preview Undo" has been used and the plan on screen has been confirmed.
 * The server decides whether undoing is still safe; a refusal (the content changed since the
 * repair) is shown as it comes back, and nothing on the site has been touched.
 *
 * @package MediaFileFixer
 */
( function () {
	'use strict';

	const { __ } = wp.i18n;
	const config = window.mediaFileFixerAdmin || {};

	wp.domReady( () => {
		const card = document.querySelector( '[data-mff-rollback]' );

		if ( ! card || ! config.restNamespace ) {
			return;
		}

		const id = Number( card.dataset.mffRollback );
		const planBox = card.querySelector( '[data-mff-rollback-plan]' );
		const previewButton = card.querySelector( '[data-mff-rollback-preview]' );
		const runButton = card.querySelector( '[data-mff-rollback-run]' );
		const cancelButton = card.querySelector( '[data-mff-rollback-cancel]' );

		if ( ! id || ! planBox || ! previewButton || ! runButton ) {
			return;
		}

		previewButton.addEventListener( 'click', async () => {
			if ( card.dataset.mffBusy === '1' ) {
				return;
			}

			card.dataset.mffBusy = '1';
			setBusy( previewButton, true );
			notice( __( 'Checking what undoing this would do…', 'media-file-fixer' ), 'info' );

			try {
				const response = await wp.apiFetch( {
					path: '/' + config.restNamespace + '/repairs/' + id + '/rollback',
					method: 'GET',
				} );

				renderPlan( response.plan );
			} catch ( error ) {
				const text = ( error && error.message ) || __( 'Undoing this repair could not be prepared.', 'media-file-fixer' );

				planBox.hidden = true;
				notice( text, 'error' );
			} finally {
				card.dataset.mffBusy = '0';
				setBusy( previewButton, false );
			}
		} );

		if ( cancelButton ) {
			cancelButton.addEventListener( 'click', () => {
				planBox.hidden = true;
				notice( '', '' );
				previewButton.focus();
			} );
		}

		runButton.addEventListener( 'click', async () => {
			if ( card.dataset.mffBusy === '1' ) {
				return;
			}

			card.dataset.mffBusy = '1';
			setBusy( runButton, true );
			notice( __( 'Putting the earlier version back…', 'media-file-fixer' ), 'info' );

			try {
				const response = await wp.apiFetch( {
					path: '/' + config.restNamespace + '/repairs/' + id + '/rollback',
					method: 'POST',
				} );

				planBox.hidden = true;
				notice( response.outcome.message, response.outcome.repaired ? 'info' : 'error' );
				wp.a11y.speak( response.outcome.message );
				applyRepair( response.repair );

				if ( response.outcome.repaired ) {
					previewButton.hidden = true;
				}
			} catch ( error ) {
				const text = ( error && error.message ) || __( 'This repair could not be undone.', 'media-file-fixer' );

				planBox.hidden = true;
				notice( text, 'error' );
				wp.a11y.speak( text );
				window.console.error( '[Media File Fixer] Rollback failed', error );
			} finally {
				card.dataset.mffBusy = '0';
				setBusy( runButton, false );
			}
		} );

		/**
		 * Shows the plan, or the reason undoing is not possible.
		 *
		 * @param {Object} plan Plan payload.
		 */
		function renderPlan( plan ) {
			if ( ! plan || ! plan.possible ) {
				planBox.hidden = true;
				notice( ( plan && plan.reason ) || __( 'This repair cannot be undone.', 'media-file-fixer' ), 'error' );
				return;
			}

			fillList( card.querySelector( '[data-mff-rollback-steps]' ), plan.steps );
			fillList( card.querySelector( '[data-mff-rollback-safeguards]' ), plan.safeguards );
			planBox.hidden = false;
			notice( '', '' );
			runButton.focus();
		}

		/**
		 * Updates the status badge after a rollback.
		 *
		 * @param {Object} repair Repair payload.
		 */
		function applyRepair( repair ) {
			const badge = document.querySelector( '[data-mff-repair-status]' );

			if ( ! badge || ! repair ) {
				return;
			}

			badge.textContent = repair.status;
			badge.className = 'mff-badge mff-badge--' + repair.tone;

			// Keep the facts listed above in step with the badge, so the page reads the same before
			// and after a reload.
			[ 'status', 'verification' ].forEach( ( key ) => {
				const cell = document.querySelector( '[data-mff-repair-meta="' + key + '"]' );

				if ( cell && repair[ key ] ) {
					cell.textContent = repair[ key ];
				}
			} );
		}

		/**
		 * Replaces the items of a list.
		 *
		 * @param {HTMLElement} list  List element.
		 * @param {Array}       items Lines.
		 */
		function fillList( list, items ) {
			if ( ! list ) {
				return;
			}

			list.textContent = '';

			( items || [] ).forEach( ( text ) => {
				const item = document.createElement( 'li' );

				item.textContent = text;
				list.appendChild( item );
			} );
		}

		/**
		 * Shows or clears the status line of the card.
		 *
		 * @param {string} text Message.
		 * @param {string} type 'error' or 'info'.
		 */
		function notice( text, type ) {
			const element = card.querySelector( '[data-mff-rollback-notice]' );

			if ( ! element ) {
				return;
			}

			element.textContent = text;
			element.hidden = ! text;
			element.classList.toggle( 'is-error', type === 'error' );
			element.classList.toggle( 'is-info', type !== 'error' );
		}

		/**
		 * Marks a button as busy.
		 *
		 * @param {HTMLElement} button Button.
		 * @param {boolean}     busy   Whether it is busy.
		 */
		function setBusy( button, busy ) {
			button.classList.toggle( 'is-busy', busy );

			if ( busy ) {
				button.setAttribute( 'aria-busy', 'true' );
			} else {
				button.removeAttribute( 'aria-busy' );
			}
		}
	} );
}() );
