/**
 * Issue actions: recheck, ignore, restore, and running a confirmed repair.
 *
 * Every action is one REST request on one issue. The row (or the detail view) is updated from the
 * response, so what you see afterwards is what the server stored. A repair only ever runs after the
 * plan on screen has been confirmed.
 *
 * @package MediaFileFixer
 */
( function () {
	'use strict';

	const { __ } = wp.i18n;
	const config = window.mediaFileFixerAdmin || {};

	wp.domReady( () => {
		const groups = Array.from( document.querySelectorAll( '[data-mff-issue]' ) );
		const repairCard = document.querySelector( '[data-mff-repair]' );

		if ( ( ! groups.length && ! repairCard ) || ! config.restNamespace ) {
			return;
		}

		groups.forEach( ( group ) => bindGroup( group ) );

		if ( repairCard ) {
			bindRepair( repairCard );
		}

		/**
		 * Wires the repair card: choose a repair, choose what it should use, see exactly what it would
		 * do, and only then confirm. Nothing is sent until "Preview Repair" is used.
		 *
		 * @param {HTMLElement} card Repair card.
		 */
		function bindRepair( card ) {
			const id = Number( card.dataset.mffRepair );
			const planBox = card.querySelector( '[data-mff-repair-plan]' );
			const previewButton = card.querySelector( '[data-mff-repair-preview]' );
			const runButton = card.querySelector( '[data-mff-repair-run]' );
			const cancelButton = card.querySelector( '[data-mff-repair-cancel]' );
			const pickButton = card.querySelector( '[data-mff-repair-pick]' );
			const chosen = card.querySelector( '[data-mff-repair-chosen]' );
			const urlField = card.querySelector( '[data-mff-repair-url]' );
			let attachment = 0;
			let source = '';

			if ( ! id || ! planBox || ! previewButton || ! runButton ) {
				return;
			}

			// Whether the person asked for every place to be repaired, not just one.
			const repairsEverywhere = () => {
				const scope = card.querySelector( '[data-mff-repair-scope]' );
				const all = card.querySelector( '[data-mff-repair-scope-all]' );

				return Boolean( scope && ! scope.hidden && all && all.checked );
			};

			// Only values that were really chosen are sent; empty ones are left out entirely.
			const params = () => {
				const selected = card.querySelector( 'input[name="mff-repair-action"]:checked' );
				const location = card.querySelector( '[data-mff-repair-location]' );
				const everywhere = repairsEverywhere();
				const chosen = {
					action: selected ? selected.value : '',
					// When every place is repaired the server picks the locations, so no single one is sent.
					reference_id: everywhere || ! location ? 0 : Number( location.value ) || 0,
					attachment_id: attachment,
					url: urlField ? urlField.value.trim() : '',
					source,
				};

				const sent = Object.fromEntries( Object.entries( chosen ).filter( ( [ , value ] ) => value !== '' && value !== 0 ) );

				if ( everywhere ) {
					sent.all_locations = true;
				}

				return sent;
			};

			// Choosing "one location only" reveals the picker; "all" hides it again.
			card.querySelectorAll( 'input[name="mff-repair-scope"]' ).forEach( ( input ) => {
				input.addEventListener( 'change', () => {
					const control = card.querySelector( '[data-mff-repair-location-control]' );
					const label = card.querySelector( '[data-mff-repair-location-label]' );
					const one = ! repairsEverywhere();

					if ( control ) {
						control.hidden = ! one;
					}

					if ( label ) {
						label.hidden = ! one;
					}

					planBox.hidden = true;
					repairNotice( card, '', '' );
				} );
			} );

			// Only the fields the chosen repair actually needs are shown: regenerating sizes works on the
			// file itself, so it never asks which place should change.
			const showInputs = () => {
				const selected = card.querySelector( 'input[name="mff-repair-action"]:checked' );
				const needs = selected ? selected.dataset.mffRepairNeeds : 'none';
				const needsLocation = selected ? selected.dataset.mffRepairNeedsLocation === '1' : false;

				card.querySelectorAll( '[data-mff-repair-input]' ).forEach( ( field ) => {
					field.hidden = field.dataset.mffRepairInput !== needs;
				} );
				card.querySelectorAll( '[data-mff-repair-location-field]' ).forEach( ( field ) => {
					field.hidden = ! needsLocation;
				} );
				planBox.hidden = true;
				repairNotice( card, '', '' );
			};

			card.querySelectorAll( 'input[name="mff-repair-action"]' ).forEach( ( input ) => {
				input.addEventListener( 'change', showInputs );
			} );
			showInputs();

			// Marks which suggestion (if any) is the current choice, so the person can see it.
			const markSuggestion = ( chosenButton ) => {
				card.querySelectorAll( '[data-mff-candidate-use]' ).forEach( ( button ) => {
					const selected = button === chosenButton;

					const item = button.closest( '[data-mff-candidate]' );

					button.setAttribute( 'aria-pressed', selected ? 'true' : 'false' );

					if ( item ) {
						item.classList.toggle( 'is-selected', selected );
					}
				} );
			};

			// A suggestion only fills in the choice. It goes to the same preview a hand-picked file goes
			// to, and nothing is changed until the repair is confirmed there.
			card.querySelectorAll( '[data-mff-candidate-use]' ).forEach( ( button ) => {
				button.addEventListener( 'click', () => {
					attachment = Number( button.dataset.mffAttachment ) || 0;
					source = 'suggestion';

					if ( chosen ) {
						chosen.textContent = button.dataset.mffFileName || '';
					}

					markSuggestion( button );
					planBox.hidden = true;
					previewButton.click();
				} );
			} );

			if ( pickButton && window.wp && window.wp.media ) {
				pickButton.addEventListener( 'click', () => {
					const frame = window.wp.media( {
						title: pickButton.dataset.mffMediaTitle,
						button: { text: pickButton.dataset.mffMediaButton },
						multiple: false,
					} );

					frame.on( 'select', () => {
						const selection = frame.state().get( 'selection' ).first();

						if ( ! selection ) {
							return;
						}

						attachment = Number( selection.get( 'id' ) ) || 0;
						source = selection.get( 'dateFormatted' ) ? 'library' : 'upload';
						markSuggestion( null );

						if ( chosen ) {
							chosen.textContent = selection.get( 'filename' ) || '';
						}

						planBox.hidden = true;
					} );

					frame.open();
				} );
			} else if ( pickButton ) {
				pickButton.disabled = true;
			}

			previewButton.addEventListener( 'click', async () => {
				if ( card.dataset.mffBusy === '1' ) {
					return;
				}

				card.dataset.mffBusy = '1';
				setBusy( previewButton, true );
				repairNotice( card, card.dataset.mffLoading || '', 'info' );

				try {
					const query = new URLSearchParams( params() ).toString();
					const response = await wp.apiFetch( {
						path: '/' + config.restNamespace + '/issues/' + id + '/repair' + ( query ? '?' + query : '' ),
						method: 'GET',
					} );

					renderPlan( card, planBox, response.plan );
				} catch ( error ) {
					const text = ( error && error.message ) || __( 'The repair could not be prepared.', 'media-file-fixer' );

					planBox.hidden = true;
					repairNotice( card, text, 'error' );
				} finally {
					card.dataset.mffBusy = '0';
					setBusy( previewButton, false );
				}
			} );

			if ( cancelButton ) {
				cancelButton.addEventListener( 'click', () => {
					planBox.hidden = true;
					repairNotice( card, '', '' );
					previewButton.focus();
				} );
			}

			runButton.addEventListener( 'click', async () => {
				if ( card.dataset.mffBusy === '1' ) {
					return;
				}

				card.dataset.mffBusy = '1';
				setBusy( runButton, true );
				repairNotice( card, __( 'Repairing…', 'media-file-fixer' ), 'info' );

				try {
					const response = await wp.apiFetch( {
						path: '/' + config.restNamespace + '/issues/' + id + '/repair',
						method: 'POST',
						data: params(),
					} );

					planBox.hidden = true;
					repairNotice( card, response.outcome.message, response.outcome.repaired ? 'info' : 'error' );
					wp.a11y.speak( response.outcome.message );
					applyIssue( response.issue );
					// The place just repaired is no longer a usage, so the chooser is rebuilt from what
					// the server says is left. Without this the next repair aims at an already-fixed spot.
					applyOptions( card, response.options );
					applyUsage( response.usage );
					renderHistory( response.history );
				} catch ( error ) {
					const text = ( error && error.message ) || __( 'The repair could not be completed.', 'media-file-fixer' );

					planBox.hidden = true;
					repairNotice( card, text, 'error' );
					wp.a11y.speak( text );
					window.console.error( '[Media File Fixer] Repair failed', error );
				} finally {
					card.dataset.mffBusy = '0';
					setBusy( runButton, false );
				}
			} );
		}

		/**
		 * Updates how many places still use the file, and says the list below is out of date.
		 *
		 * The "Used in" table was rendered before the repair, so rather than leave a repaired location
		 * silently listed as still using the file, the panel admits it needs reloading.
		 *
		 * @param {Object} usage Usage payload ({ total }).
		 */
		function applyUsage( usage ) {
			if ( ! usage || typeof usage.total !== 'number' ) {
				return;
			}

			document.querySelectorAll( '[data-mff-usage-count]' ).forEach( ( element ) => {
				element.textContent = String( usage.total );
			} );

			const tab = document.querySelector( '#mff-tab-usage' );

			if ( tab && usage.tab_label ) {
				tab.textContent = usage.tab_label;
			}

			const stale = document.querySelector( '[data-mff-usage-stale]' );

			if ( stale ) {
				stale.hidden = false;
			}
		}

		/**
		 * Rebuilds the repair chooser from what the server says is still repairable.
		 *
		 * A repair changes one usage location, so afterwards that location must disappear from the
		 * list and the count in the label must follow. When nothing is left to repair — the issue is
		 * resolved, or no repair applies any more — the controls are removed and only the result of
		 * the repair stays on screen.
		 *
		 * @param {HTMLElement} card    Repair card.
		 * @param {Object}      options Options payload (actions, locations).
		 */
		function applyOptions( card, options ) {
			if ( ! options ) {
				return;
			}

			const form = card.querySelector( '[data-mff-repair-form]' );
			const choices = card.querySelector( '[data-mff-repair-choices]' );
			const actions = Array.isArray( options.actions ) ? options.actions : [];

			if ( ! actions.length ) {
				if ( form ) {
					form.hidden = true;
				}

				if ( choices ) {
					choices.hidden = true;
				}

				return;
			}

			renderLocations( card, Array.isArray( options.locations ) ? options.locations : [] );
			renderScope( card, options.all );
		}

		/**
		 * Refreshes the Repair All Locations block from what is left.
		 *
		 * Once only one place still uses the file there is nothing to repair "all" of, so the choice
		 * disappears and the single-location picker takes over again.
		 *
		 * @param {HTMLElement} card Repair card.
		 * @param {Object}      all  The `all` part of the options payload.
		 */
		function renderScope( card, all ) {
			const scope = card.querySelector( '[data-mff-repair-scope]' );

			if ( ! scope || ! all ) {
				return;
			}

			const summary = card.querySelector( '[data-mff-repair-scope-summary]' );
			const allLabel = card.querySelector( '[data-mff-repair-scope-all-label]' );
			const control = card.querySelector( '[data-mff-repair-location-control]' );
			const label = card.querySelector( '[data-mff-repair-location-label]' );

			if ( summary ) {
				summary.textContent = all.summary || '';
			}

			if ( allLabel ) {
				allLabel.textContent = all.label || '';
			}

			scope.hidden = ! all.available;

			// With the choice gone, the one location that is left must be visible again.
			if ( ! all.available ) {
				if ( control ) {
					control.hidden = false;
				}

				if ( label ) {
					label.hidden = false;
				}
			}
		}

		/**
		 * Replaces the location chooser with the locations that are left.
		 *
		 * @param {HTMLElement} card      Repair card.
		 * @param {Array}       locations Remaining usage locations.
		 */
		function renderLocations( card, locations ) {
			const field = card.querySelector( '[data-mff-repair-location-field]' );
			const control = card.querySelector( '[data-mff-repair-location-control]' );
			const label = card.querySelector( '[data-mff-repair-location-label]' );

			if ( ! field || ! control ) {
				return;
			}

			if ( ! locations.length ) {
				field.remove();
				return;
			}

			if ( label ) {
				label.textContent =
					locations.length > 1
						? field.dataset.mffLocationLabel || label.textContent
						: field.dataset.mffLocationSingle || label.textContent;
			}

			control.textContent = '';

			if ( locations.length > 1 ) {
				const select = document.createElement( 'select' );

				select.className = 'mff-select';
				select.setAttribute( 'data-mff-repair-location', '' );
				select.setAttribute( 'aria-labelledby', 'mff-repair-location-label' );

				locations.forEach( ( location ) => {
					const option = document.createElement( 'option' );

					option.value = String( location.id );
					option.textContent = location.label;
					select.appendChild( option );
				} );

				control.appendChild( select );
				return;
			}

			const text = document.createElement( 'p' );
			const hidden = document.createElement( 'input' );

			text.className = 'mff-repair__location';
			text.textContent = locations[ 0 ].label;
			hidden.type = 'hidden';
			hidden.setAttribute( 'data-mff-repair-location', '' );
			hidden.value = String( locations[ 0 ].id );

			control.appendChild( text );
			control.appendChild( hidden );
		}

		/**
		 * Shows the plan, or the reason there is nothing to run.
		 *
		 * @param {HTMLElement} card    Repair card.
		 * @param {HTMLElement} planBox Plan container.
		 * @param {Object}      plan    Plan payload.
		 */
		function renderPlan( card, planBox, plan ) {
			if ( ! plan || ! plan.possible ) {
				planBox.hidden = true;
				repairNotice( card, ( plan && plan.reason ) || __( 'This repair cannot run yet.', 'media-file-fixer' ), 'error' );
				return;
			}

			fillList( card.querySelector( '[data-mff-repair-steps]' ), plan.steps );
			fillList( card.querySelector( '[data-mff-repair-safeguards]' ), plan.safeguards );
			planBox.hidden = false;
			repairNotice( card, '', '' );
			card.querySelector( '[data-mff-repair-run]' ).focus();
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
		 * Updates the status badge and the issue actions after a repair.
		 *
		 * @param {Object} issue Issue payload.
		 */
		function applyIssue( issue ) {
			const group = document.querySelector( '[data-mff-issue]' );

			if ( group && issue ) {
				apply( group, issue );
			}
		}

		/**
		 * Rewrites the repair history table from the response.
		 *
		 * @param {Array} rows History rows.
		 */
		function renderHistory( rows ) {
			const section = document.querySelector( '[data-mff-repair-history]' );
			const body = document.querySelector( '[data-mff-repair-history-rows]' );

			if ( ! section || ! body || ! Array.isArray( rows ) ) {
				return;
			}

			body.textContent = '';

			rows.forEach( ( row ) => {
				const tr = document.createElement( 'tr' );

				[
					[ __( 'When', 'media-file-fixer' ), row.date, 'mff-muted' ],
					[ __( 'Repair', 'media-file-fixer' ), row.action, '' ],
					[ __( 'Result', 'media-file-fixer' ), row.status, 'badge-' + row.tone ],
					[ __( 'Check', 'media-file-fixer' ), row.verification, 'mff-muted' ],
					[ __( 'By', 'media-file-fixer' ), row.user, 'mff-muted' ],
				].forEach( ( [ label, value, className ] ) => {
					const td = document.createElement( 'td' );

					td.setAttribute( 'data-label', label );

					if ( className.startsWith( 'badge-' ) ) {
						const badge = document.createElement( 'span' );

						badge.className = 'mff-badge mff-badge--' + className.slice( 6 );
						badge.textContent = value;
						td.appendChild( badge );
					} else {
						td.className = className;
						td.textContent = value;
					}

					tr.appendChild( td );
				} );

				body.appendChild( tr );
			} );

			section.hidden = rows.length === 0;
		}

		/**
		 * Message inside the repair card.
		 *
		 * @param {HTMLElement} card Repair card.
		 * @param {string}      text Message.
		 * @param {string}      type 'info' or 'error'.
		 */
		function repairNotice( card, text, type ) {
			const element = card.querySelector( '[data-mff-repair-notice]' );

			if ( ! element ) {
				return;
			}

			element.textContent = text;
			element.hidden = ! text;
			element.classList.toggle( 'is-error', type === 'error' );
			element.classList.toggle( 'is-info', type !== 'error' );
		}

		/**
		 * Wires the action buttons of one issue (a table row or the detail header).
		 *
		 * @param {HTMLElement} group Element holding the buttons.
		 */
		function bindGroup( group ) {
			const id = Number( group.dataset.mffIssue );
			const buttons = Array.from( group.querySelectorAll( '[data-mff-issue-action]' ) );

			if ( ! id || ! buttons.length ) {
				return;
			}

			buttons.forEach( ( button ) => {
				button.addEventListener( 'click', async () => {
					const action = button.dataset.mffIssueAction;

					if ( group.dataset.mffBusy === '1' ) {
						return;
					}

					group.dataset.mffBusy = '1';
					setBusy( button, true );
					notice( group, '', '' );

					try {
						const response = await wp.apiFetch( {
							path: '/' + config.restNamespace + '/issues/' + id + '/' + action,
							method: 'POST',
						} );

						apply( group, response.issue );
						notice( group, message( action, response.issue ), 'info' );
						wp.a11y.speak( message( action, response.issue ) );
					} catch ( error ) {
						const text = ( error && error.message ) || __( 'The issue could not be updated.', 'media-file-fixer' );

						notice( group, text, 'error' );
						wp.a11y.speak( text );
						window.console.error( '[Media File Fixer] Issue action failed', error );
					} finally {
						group.dataset.mffBusy = '0';
						setBusy( button, false );
					}
				} );
			} );
		}

		/**
		 * Updates the status badge and which buttons apply.
		 *
		 * @param {HTMLElement} group Element holding the buttons.
		 * @param {Object}      issue Issue payload from the REST response.
		 */
		function apply( group, issue ) {
			if ( ! issue || ! issue.status ) {
				return;
			}

			const scope = group.closest( 'tr' ) || group.closest( '.mff-issue-hero' ) || group;
			const badge = scope.querySelector( '[data-mff-issue-status]' );

			if ( badge ) {
				badge.textContent = issue.status.label;
				badge.className = 'mff-badge mff-badge--' + issue.status.tone;
			}

			Object.keys( issue.actions || {} ).forEach( ( action ) => {
				const button = group.querySelector( '[data-mff-issue-action="' + action + '"]' );

				if ( button ) {
					button.hidden = ! issue.actions[ action ];
				}
			} );

			if ( scope.tagName === 'TR' ) {
				// The row may no longer belong to the list being shown; it stays visible but marked.
				scope.classList.add( 'is-changed' );
			}
		}

		/**
		 * Result message for an action.
		 *
		 * @param {string} action Action name.
		 * @param {Object} issue  Issue payload.
		 * @return {string} Message.
		 */
		function message( action, issue ) {
			const status = ( issue && issue.status && issue.status.key ) || '';

			if ( action === 'recheck' ) {
				if ( status === 'resolved' ) {
					return __( 'Rechecked: this problem is gone. The issue is now resolved.', 'media-file-fixer' );
				}

				if ( issue && issue.not_checked ) {
					return __( 'Not checked: no request was sent to the website hosting this file. Turn on “Check external media URLs” in Settings to check it.', 'media-file-fixer' );
				}

				return __( 'Rechecked: the problem is still there.', 'media-file-fixer' );
			}

			if ( action === 'ignore' ) {
				return __( 'Ignored. It stays out of the open list while the problem is there.', 'media-file-fixer' );
			}

			return __( 'Restored to the open list.', 'media-file-fixer' );
		}

		/**
		 * Shows or clears a message next to the buttons.
		 *
		 * @param {HTMLElement} group Element holding the buttons.
		 * @param {string}      text  Message ('' hides it).
		 * @param {string}      type  'info' or 'error'.
		 */
		function notice( group, text, type ) {
			const scope = group.closest( 'tr' ) || group.closest( '.mff-issue-hero' ) || group;
			let element = scope.querySelector( '[data-mff-issue-notice]' );

			if ( ! element && text ) {
				element = document.createElement( 'p' );
				element.className = 'mff-inline-notice';
				element.setAttribute( 'data-mff-issue-notice', '' );
				element.setAttribute( 'role', 'status' );
				group.appendChild( element );
			}

			if ( ! element ) {
				return;
			}

			element.textContent = text;
			element.hidden = ! text;
			element.classList.toggle( 'is-error', type === 'error' );
			element.classList.toggle( 'is-info', type !== 'error' );
		}

		/**
		 * Marks a button busy without losing keyboard focus.
		 *
		 * @param {HTMLElement} button Button.
		 * @param {boolean}     busy   Whether the request is running.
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
