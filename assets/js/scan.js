/**
 * Media File Fixer — scan screen.
 *
 * Drives a scan through `media-file-fixer/v1/scans` (cookie auth + nonce via apiFetch):
 * start → repeated short "run" requests while the page is open → pause / resume / cancel / restart.
 * All state is persisted on the server, so a reload (or another tab) picks up exactly where the scan
 * is; concurrent "run" requests are safe (the server answers `busy` to all but one).
 *
 * The markup for every state is rendered by templates/admin/screens/scan.php; this script only
 * switches states and fills in live values. Announcements are limited to state and stage changes.
 */
( function ( wp, config ) {
	'use strict';

	const { __, sprintf } = wp.i18n;

	const ACTIVE = [ 'pending', 'running', 'paused', 'finalizing' ];
	const PROCESSING = [ 'running', 'finalizing' ];
	const MAX_RETRIES = 5;

	/**
	 * Formats a number for the page language.
	 *
	 * @param {number} value Number.
	 * @return {string} Formatted number.
	 */
	const formatNumber = ( () => {
		let formatter;

		try {
			formatter = new Intl.NumberFormat( document.documentElement.lang || undefined );
		} catch ( error ) {
			formatter = new Intl.NumberFormat();
		}

		return ( value ) => formatter.format( Number( value ) || 0 );
	} )();

	/**
	 * Human duration, matching ScanScreen::duration().
	 *
	 * @param {?number} seconds Seconds.
	 * @return {string} Duration.
	 */
	function formatDuration( seconds ) {
		if ( seconds === null || seconds === undefined ) {
			return '—';
		}

		const total = Math.max( 0, Math.floor( seconds ) );

		if ( total < 1 ) {
			return __( '< 1 s', 'media-file-fixer' );
		}

		if ( total < 60 ) {
			/* translators: %s: Number of seconds. */
			return sprintf( __( '%s s', 'media-file-fixer' ), formatNumber( total ) );
		}

		if ( total < 3600 ) {
			/* translators: 1: Minutes, 2: Seconds. */
			return sprintf( __( '%1$s min %2$s s', 'media-file-fixer' ), formatNumber( Math.floor( total / 60 ) ), formatNumber( total % 60 ) );
		}

		/* translators: 1: Hours, 2: Minutes. */
		return sprintf( __( '%1$s h %2$s min', 'media-file-fixer' ), formatNumber( Math.floor( total / 3600 ) ), formatNumber( Math.floor( ( total % 3600 ) / 60 ) ) );
	}

	/**
	 * Stage progress text, matching ScanScreen::stage_progress().
	 *
	 * @param {Object} stage Stage payload.
	 * @return {string} Text.
	 */
	function stageProgress( stage ) {
		if ( stage.total === null || stage.total === undefined ) {
			return {
				done: __( 'Done', 'media-file-fixer' ),
				active: __( 'In progress', 'media-file-fixer' ),
				pending: __( 'Pending', 'media-file-fixer' ),
				stopped: __( 'Stopped', 'media-file-fixer' ),
			}[ stage.state ] || '';
		}

		if ( stage.state === 'pending' && ! stage.processed ) {
			return __( 'Pending', 'media-file-fixer' );
		}

		/* translators: 1: Items processed, 2: Total items. */
		return sprintf( __( '%1$s / %2$s', 'media-file-fixer' ), formatNumber( stage.processed ), formatNumber( stage.total ) );
	}

	function phaseOf( scan ) {
		if ( ! scan ) {
			return 'none';
		}

		return ACTIVE.includes( scan.status ) ? 'active' : 'finished';
	}

	function createController( root ) {
		const app = root.closest( '.mff-app' );
		const state = {
			scan: null,
			generation: 0,
			timer: null,
			inFlight: false,
			rerun: false,
			failures: 0,
			busyAction: false,
			showStart: false,
		};

		const q = ( selector ) => root.querySelector( selector );
		const qa = ( selector ) => Array.from( root.querySelectorAll( selector ) );

		function api( path, method, data ) {
			return wp.apiFetch( {
				path: '/' + config.restNamespace + '/scans' + path,
				method,
				data,
			} );
		}

		function setText( field, value ) {
			qa( '[data-mff-field="' + field + '"]' ).forEach( ( element ) => {
				element.textContent = value;
			} );
		}

		function showNotice( message, type, retry ) {
			const notice = q( '[data-mff-scan-notice]' );
			const text = q( '[data-mff-scan-notice-text]' );

			text.textContent = message;
			text.classList.toggle( 'is-error', type === 'error' );
			text.classList.toggle( 'is-info', type !== 'error' );
			q( '[data-mff-scan-action="retry"]' ).hidden = ! retry;
			notice.hidden = false;
		}

		function hideNotice() {
			q( '[data-mff-scan-notice]' ).hidden = true;
		}

		function renderStages( stages ) {
			const list = q( '[data-mff-stages]' );
			const template = q( '[data-mff-stage-template]' );
			const existing = new Map( Array.from( list.children ).map( ( item ) => [ item.dataset.key, item ] ) );

			stages.forEach( ( stage, index ) => {
				let item = existing.get( stage.key );

				if ( ! item ) {
					item = template.content.firstElementChild.cloneNode( true );
					item.dataset.key = stage.key;
				}

				item.dataset.state = stage.state;
				item.querySelector( '[data-mff-stage-label]' ).textContent = stage.label;
				item.querySelector( '[data-mff-stage-progress]' ).textContent = stageProgress( stage );

				if ( list.children[ index ] !== item ) {
					list.insertBefore( item, list.children[ index ] || null );
				}

				existing.delete( stage.key );
			} );

			existing.forEach( ( item ) => item.remove() );
		}

		function renderErrors( scan ) {
			const details = q( '[data-mff-errors]' );
			const list = q( '[data-mff-error-samples]' );

			details.hidden = ! scan.counters.errors;
			list.replaceChildren(
				...scan.error_samples.map( ( sample ) => {
					const item = document.createElement( 'li' );
					const object = document.createElement( 'strong' );

					object.textContent = sample.object;
					item.append( object, ' — ' + sample.label );

					return item;
				} )
			);
		}

		/**
		 * Renders a scan payload (or no scan) into the page.
		 *
		 * @param {?Object} scan    Scan payload from the REST API.
		 * @param {Object}  options { busy }.
		 */
		function render( scan, options = {} ) {
			const previous = state.scan;
			const phase = phaseOf( scan );
			const status = scan ? scan.status : 'none';
			const focused = document.activeElement;

			state.scan = scan;
			root.dataset.phase = phase;
			root.dataset.status = status;

			if ( phase !== phaseOf( previous ) ) {
				state.showStart = false;
			}

			qa( '[data-mff-panel]' ).forEach( ( panel ) => {
				const revealed = state.showStart && ( panel.dataset.mffPanelReveal || '' ).split( ' ' ).includes( phase );

				panel.hidden = ! revealed && ! panel.dataset.mffPanel.split( ' ' ).includes( phase );
			} );
			qa( '[data-mff-show-start]' ).forEach( ( button ) => {
				button.hidden = state.showStart || phase !== 'finished';
			} );
			qa( '[data-mff-status-when]' ).forEach( ( element ) => {
				element.hidden = ! element.dataset.mffStatusWhen.split( ' ' ).includes( status );
			} );
			qa( '[data-mff-phase-when]' ).forEach( ( element ) => {
				element.hidden = ! element.dataset.mffPhaseWhen.split( ' ' ).includes( phase );
			} );

			const title = app && app.querySelector( '.mff-page-header .mff-title' );
			const subtitle = app && app.querySelector( '.mff-page-header .mff-subtitle' );

			if ( title ) {
				title.textContent = phase === 'active' ? root.dataset.titleActive : root.dataset.titleIdle;
			}
			if ( subtitle ) {
				subtitle.textContent = phase === 'active' ? root.dataset.subtitleActive : root.dataset.subtitleIdle;
			}

			if ( scan ) {
				const counters = scan.counters;
				const bar = q( '[data-mff-progressbar]' );
				const hasPercent = scan.percent !== null && scan.percent !== undefined;

				setText( 'status_label', scan.status_label );
				setText( 'stage_label', scan.stage_label );
				setText( 'percent_text', hasPercent ? formatNumber( scan.percent ) + '%' : '' );
				setText( 'items_processed', formatNumber( counters.items_processed ) );
				setText( 'items_total', formatNumber( counters.items_total ) );
				setText( 'references_found', formatNumber( counters.references_found ) );
				setText( 'resources_found', formatNumber( counters.resources_found ) );
				setText( 'issues_found', formatNumber( counters.issues_found ) );

				qa( '[data-mff-health]' ).forEach( ( element ) => {
					element.textContent = formatNumber( ( scan.health || {} )[ element.dataset.mffHealth ] );
				} );
				q( '[data-mff-issues-link]' ).hidden = ! counters.issues_found;
				q( '[data-mff-no-issues]' ).hidden = status !== 'completed' || counters.issues_found > 0;
				q( '[data-mff-external-off]' ).hidden = ! scan.validation || Boolean( scan.validation.external );
				setText( 'errors', formatNumber( counters.errors ) );
				setText( 'duration', formatDuration( scan.duration ) );
				setText( 'last_error', scan.last_error || '' );

				bar.classList.toggle( 'is-indeterminate', ! hasPercent );
				q( '[data-mff-progress-bar]' ).style.width = ( hasPercent ? scan.percent : 0 ) + '%';

				if ( hasPercent ) {
					bar.setAttribute( 'aria-valuenow', String( scan.percent ) );
					bar.setAttribute( 'aria-valuetext', scan.percent + '% — ' + scan.stage_label );
				} else {
					bar.removeAttribute( 'aria-valuenow' );
					bar.setAttribute( 'aria-valuetext', scan.stage_label );
				}

				q( '[data-mff-status-badge]' ).classList.toggle( 'mff-badge--warning', status === 'paused' );
				q( '[data-mff-status-badge]' ).classList.toggle( 'mff-badge--info', status !== 'paused' );
				q( '.mff-scan-result' ).dataset.status = status;

				[ 'pause', 'resume', 'cancel', 'restart' ].forEach( ( action ) => {
					q( '[data-mff-scan-action="' + action + '"]' ).hidden = ! scan.actions[ action ];
				} );

				// After a completed scan the results are the next step, so "Scan Again" steps back; a
				// scan that stopped early keeps it as the prominent action (mirrors ScanScreen).
				const restart = q( '[data-mff-scan-action="restart"]' );
				restart.classList.toggle( 'mff-btn--secondary', status === 'completed' );
				restart.classList.toggle( 'mff-btn--primary', status !== 'completed' );

				renderStages( scan.stages );
				renderErrors( scan );
				selectSources( scan.sources );
			}

			q( '[data-mff-busy-note]' ).hidden = ! options.busy;

			announce( previous, scan );
			restoreFocus( focused, phase );
		}

		function selectSources( sources ) {
			if ( ! sources || phaseOf( state.scan ) === 'active' ) {
				return;
			}

			const types = sources.post_types || [];
			const wanted = {
				posts: types.includes( 'post' ),
				pages: types.includes( 'page' ),
				media_library: Boolean( sources.media_library ),
			};

			qa( '[data-mff-sources] input[type="checkbox"]' ).forEach( ( input ) => {
				if ( Object.prototype.hasOwnProperty.call( wanted, input.value ) && ! input.dataset.mffTouched ) {
					input.checked = wanted[ input.value ];
				}
			} );
		}

		function announce( previous, scan ) {
			if ( ! scan || ! previous || previous.id !== scan.id ) {
				return;
			}

			if ( previous.status !== scan.status ) {
				const messages = {
					running: previous.status === 'paused' ? __( 'Scan resumed.', 'media-file-fixer' ) : '',
					finalizing: scan.stage_label,
					paused: __( 'Scan paused.', 'media-file-fixer' ),
					cancelled: __( 'Scan cancelled.', 'media-file-fixer' ),
					failed: __( 'Scan failed.', 'media-file-fixer' ),
					completed: sprintf(
						/* translators: %s: Number of media references found. */
						__( 'Scan complete. %s references found.', 'media-file-fixer' ),
						formatNumber( scan.counters.references_found )
					),
				};

				if ( messages[ scan.status ] ) {
					wp.a11y.speak( messages[ scan.status ] );
				}

				return;
			}

			if ( PROCESSING.includes( scan.status ) && previous.stage_label !== scan.stage_label ) {
				wp.a11y.speak( scan.stage_label );
			}
		}

		/**
		 * Keeps keyboard focus meaningful when the element that had it disappears.
		 *
		 * @param {Element} focused Element focused before rendering.
		 * @param {string}  phase   Current phase.
		 */
		function restoreFocus( focused, phase ) {
			if ( ! focused || ! root.contains( focused ) || focused.offsetParent !== null ) {
				return;
			}

			const replacements = {
				pause: '[data-mff-scan-action="resume"]',
				resume: '[data-mff-scan-action="pause"]',
			};
			const action = focused.dataset && focused.dataset.mffScanAction;
			const sibling = replacements[ action ] && q( replacements[ action ] );

			if ( sibling && ! sibling.hidden ) {
				sibling.focus();
				return;
			}

			const heading = q( '[data-mff-focus="' + phase + '"]' ) || q( '[data-mff-focus="none"]' );

			if ( heading ) {
				heading.focus();
			}
		}

		function stopLoop() {
			window.clearTimeout( state.timer );
			state.timer = null;
		}

		function schedule( delay ) {
			stopLoop();

			// Preview payloads (development demo fixtures) are displayed only, never driven.
			if ( state.scan && PROCESSING.includes( state.scan.status ) && ! state.scan.preview ) {
				state.timer = window.setTimeout( tick, delay );
			}
		}

		async function tick() {
			if ( ! state.scan || ! PROCESSING.includes( state.scan.status ) ) {
				return;
			}

			if ( state.inFlight ) {
				state.rerun = true;
				return;
			}

			const generation = state.generation;
			const before = state.scan;

			state.inFlight = true;

			try {
				const response = await api( '/' + before.id + '/run', 'POST' );

				if ( generation !== state.generation ) {
					return;
				}

				state.failures = 0;
				hideNotice();
				render( response.scan, { busy: response.busy } );

				const progressed = response.scan.counters.items_processed !== before.counters.items_processed || response.scan.stage !== before.stage;
				let delay = 1500;

				if ( response.busy ) {
					delay = 2500;
				} else if ( progressed ) {
					delay = 150;
				}

				schedule( delay );
			} catch ( error ) {
				if ( generation === state.generation ) {
					handleLoopError( error );
				}
			} finally {
				state.inFlight = false;

				if ( state.rerun ) {
					state.rerun = false;
					schedule( 0 );
				}
			}
		}

		function statusOf( error ) {
			return ( error && error.data && error.data.status ) || 0;
		}

		function handleLoopError( error ) {
			const status = statusOf( error );

			// Session expired, permission lost, or the scan disappeared: retrying cannot help.
			if ( status === 401 || status === 403 || status === 404 || ( error && error.code === 'rest_cookie_invalid_nonce' ) ) {
				stopLoop();
				showNotice( ( error && error.message ) || __( 'The scan could not be updated. Please reload the page.', 'media-file-fixer' ), 'error', false );
				window.console.error( '[Media File Fixer] Scan request refused', error );
				return;
			}

			state.failures++;

			if ( state.failures <= MAX_RETRIES ) {
				showNotice( __( 'Connection problem. Retrying…', 'media-file-fixer' ), 'info', false );
				state.timer = window.setTimeout( tick, Math.min( 30000, 2000 * Math.pow( 2, state.failures - 1 ) ) );
				return;
			}

			showNotice( __( 'The scan could not be reached. Your progress is saved on the server.', 'media-file-fixer' ), 'error', true );
			window.console.error( '[Media File Fixer] Scan requests keep failing', error );
		}

		function setButtonBusy( button, busy ) {
			if ( ! button ) {
				return;
			}

			// aria-disabled (not `disabled`) keeps keyboard focus on the button; perform() ignores repeat clicks.
			button.classList.toggle( 'is-busy', busy );

			if ( busy ) {
				button.setAttribute( 'aria-busy', 'true' );
				button.setAttribute( 'aria-disabled', 'true' );
			} else {
				button.removeAttribute( 'aria-busy' );
				button.removeAttribute( 'aria-disabled' );
			}
		}

		/**
		 * Re-reads a paused scan once.
		 *
		 * Pausing stops the run loop, but the batch that was already running finishes and saves its
		 * progress, so the numbers on screen would otherwise stay behind what the server stored.
		 *
		 * @param {number} scanId Scan ID.
		 */
		function refreshPaused( scanId ) {
			const generation = state.generation;

			window.setTimeout( async () => {
				if ( generation !== state.generation || ! state.scan || state.scan.status !== 'paused' ) {
					return;
				}

				try {
					const response = await api( '/' + scanId, 'GET' );

					if ( generation === state.generation && response.scan && response.scan.status === 'paused' ) {
						render( response.scan );
					}
				} catch ( error ) {
					// The scan is paused and the numbers already shown stay valid; the next action refreshes them.
					window.console.debug( '[Media File Fixer] Could not refresh the paused scan', error );
				}
			}, 2000 );
		}

		async function perform( action, button, data ) {
			if ( state.busyAction ) {
				return;
			}

			state.busyAction = true;
			state.generation++;
			stopLoop();
			hideNotice();
			setButtonBusy( button, true );

			const wasPhase = phaseOf( state.scan );

			try {
				const path = action === 'start' ? '' : '/' + state.scan.id + '/' + action;
				const response = await api( path, 'POST', data );
				const isNew = action === 'start' || action === 'restart';

				if ( isNew ) {
					state.scan = null;
					wp.a11y.speak( __( 'Scan started.', 'media-file-fixer' ) );
				}

				render( response.scan, { busy: response.busy } );

				if ( isNew || wasPhase !== phaseOf( response.scan ) ) {
					const heading = q( '[data-mff-focus="' + phaseOf( response.scan ) + '"]' );

					if ( heading ) {
						heading.focus();
					}
				}

				state.failures = 0;
				schedule( 0 );

				if ( action === 'pause' && response.scan && response.scan.status === 'paused' ) {
					refreshPaused( response.scan.id );
				}
			} catch ( error ) {
				handleActionError( error );
			} finally {
				state.busyAction = false;
				setButtonBusy( button, false );
			}
		}

		function handleActionError( error ) {
			const code = error && error.code;

			if ( code === 'media_file_fixer_scan_finalizing' && error.data && error.data.scan ) {
				render( error.data.scan );
				showNotice( error.message, 'info', false );
				schedule( 0 );
				return;
			}

			if ( code === 'media_file_fixer_scan_active' && error.data && error.data.scan ) {
				render( error.data.scan );
				showNotice( error.message, 'info', false );
				q( '[data-mff-focus="active"]' ).focus();
				schedule( 0 );
				return;
			}

			showNotice( ( error && error.message ) || __( 'That did not work. Please try again.', 'media-file-fixer' ), 'error', false );
			window.console.error( '[Media File Fixer] Scan action failed', error );

			// The scan may have changed elsewhere (another tab, background task): show its real state.
			if ( state.scan ) {
				api( '/' + state.scan.id, 'GET' )
					.then( ( response ) => {
						render( response.scan );
						schedule( 0 );
					} )
					.catch( () => {} );
			}
		}

		function selectedSources() {
			return qa( '[data-mff-sources] input[type="checkbox"]:checked' ).map( ( input ) => input.value );
		}

		function bind() {
			const form = q( '[data-mff-scan-form]' );

			form.addEventListener( 'submit', ( event ) => {
				event.preventDefault();

				const sources = selectedSources();

				if ( ! sources.length ) {
					showNotice( root.dataset.selectSource, 'error', false );
					qa( '[data-mff-sources] input[type="checkbox"]' )[ 0 ].focus();
					return;
				}

				perform( 'start', q( '[data-mff-scan-start]' ), { sources } );
			} );

			qa( '[data-mff-sources] input[type="checkbox"]' ).forEach( ( input ) => {
				input.addEventListener( 'change', () => {
					input.dataset.mffTouched = '1';
				} );
			} );

			qa( '[data-mff-show-start]' ).forEach( ( button ) => {
				button.addEventListener( 'click', () => {
					state.showStart = true;
					render( state.scan );

					const heading = q( '[data-mff-focus="none"]' );

					if ( heading ) {
						heading.focus();
					}
				} );
			} );

			qa( '[data-mff-scan-action]' ).forEach( ( button ) => {
				button.addEventListener( 'click', () => {
					const action = button.dataset.mffScanAction;

					if ( action === 'retry' ) {
						state.failures = 0;
						hideNotice();
						schedule( 0 );
						return;
					}

					if ( ! state.scan || state.scan.preview ) {
						return;
					}

					if ( action === 'cancel' && ! window.confirm( root.dataset.confirmCancel ) ) {
						return;
					}

					perform( action, button );
				} );
			} );
		}

		function init() {
			let scan = null;

			try {
				scan = root.dataset.scan ? JSON.parse( root.dataset.scan ) : null;
			} catch ( error ) {
				window.console.error( '[Media File Fixer] Invalid scan state', error );
			}

			bind();
			render( scan );
			schedule( 0 );
		}

		return { init };
	}

	wp.domReady( () => {
		const root = document.querySelector( '.mff-app [data-mff-scan]' );

		if ( root && config && config.restNamespace ) {
			createController( root ).init();
		}
	} );
} )( window.wp, window.mediaFileFixerAdmin );
