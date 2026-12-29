/**
 * Media File Fixer — optional deactivation feedback.
 *
 * Progressive enhancement over WordPress's own Deactivate link for this plugin only. If anything here
 * fails, the link behaves exactly as it always did. Nothing is sent unless a reason is chosen AND the
 * consent box is ticked; then one request goes to this site's admin-ajax (capability and nonce checked
 * there), bounded by a timeout, and the original link is followed whatever the outcome.
 */
( function () {
	'use strict';

	var root = document.getElementById( 'mff-feedback' );

	if ( ! root ) {
		return;
	}

	var plugin = root.getAttribute( 'data-plugin' );
	var max = parseInt( root.getAttribute( 'data-max' ), 10 ) || 1000;
	// Longer than the server's own 5-second limit (FeedbackClient::TIMEOUT), so the browser never
	// abandons a relay the server would still complete; deactivation then proceeds whatever happens.
	var TIMEOUT = 7000;
	var form = root.querySelector( 'form' );
	var dialog = root.querySelector( '[role="dialog"]' );
	var other = root.querySelector( '#mff-feedback-other' );
	var details = root.querySelector( '#mff-feedback-details' );
	var error = root.querySelector( '#mff-feedback-details-error' );
	var count = root.querySelector( '[data-mff-feedback-count]' );
	var consent = root.querySelector( '#mff-feedback-consent' );
	var status = root.querySelector( '[role="status"]' );
	var buttons = root.querySelectorAll( '.mff-feedback__actions button, .mff-feedback__close' );
	var link = null;
	var busy = false;

	function rows() {
		var list = [];
		document.querySelectorAll( 'tr[data-plugin]' ).forEach( function ( row ) {
			if ( row.getAttribute( 'data-plugin' ) === plugin ) {
				list.push( row );
			}
		} );
		return list;
	}

	function reason() {
		var checked = form.querySelector( 'input[name="mff_feedback_reason"]:checked' );
		return checked ? checked.value : '';
	}

	function token() {
		var bytes = new Uint8Array( 16 );
		window.crypto.getRandomValues( bytes );
		return Array.prototype.map.call( bytes, function ( b ) {
			return ( '0' + b.toString( 16 ) ).slice( -2 );
		} ).join( '' );
	}

	function setError( message ) {
		error.textContent = message;
		error.hidden = ! message;
		details.setAttribute( 'aria-invalid', message ? 'true' : 'false' );
		other.classList.toggle( 'is-invalid', !! message );
	}

	function updateCount() {
		count.textContent = details.value.length + ' / ' + max;
	}

	function syncOther() {
		var isOther = 'other' === reason();
		other.hidden = ! isOther;
		details.required = isOther && consent.checked;
		if ( ! isOther || ! consent.checked ) {
			setError( '' );
		}
	}

	function focusables() {
		return Array.prototype.filter.call(
			dialog.querySelectorAll( 'a[href], button:not([disabled]), input:not([disabled]), textarea:not([disabled])' ),
			function ( el ) {
				return null !== el.offsetParent;
			}
		);
	}

	function open( anchor ) {
		link = anchor;
		form.reset();
		form.setAttribute( 'data-submission', token() );
		busy = false;
		status.textContent = '';
		buttons.forEach( function ( b ) {
			b.disabled = false;
		} );
		syncOther();
		updateCount();
		root.hidden = false;
		document.body.classList.add( 'mff-feedback-open' );
		dialog.querySelector( '#mff-feedback-title' ).setAttribute( 'tabindex', '-1' );
		dialog.querySelector( '#mff-feedback-title' ).focus();
	}

	function close() {
		if ( busy ) {
			return;
		}
		root.hidden = true;
		document.body.classList.remove( 'mff-feedback-open' );
		if ( link ) {
			link.focus();
		}
	}

	function deactivate() {
		window.location.href = link.href;
	}

	function send( payload ) {
		var body = new window.URLSearchParams();
		Object.keys( payload ).forEach( function ( key ) {
			body.append( key, payload[ key ] );
		} );

		var controller = 'AbortController' in window ? new window.AbortController() : null;
		var timer = window.setTimeout( function () {
			if ( controller ) {
				controller.abort();
			}
		}, TIMEOUT );

		return window.fetch( root.getAttribute( 'data-ajax-url' ), {
			method: 'POST',
			credentials: 'same-origin',
			body: body,
			signal: controller ? controller.signal : undefined,
		} ).catch( function () {
			// Feedback is never a condition of deactivating.
		} ).then( function () {
			window.clearTimeout( timer );
		} );
	}

	function submit( event ) {
		event.preventDefault();

		if ( busy || ! link ) {
			return;
		}

		var chosen = reason();

		// Scenarios A and D: no reason, or no consent — deactivate and send nothing.
		if ( ! chosen || ! consent.checked ) {
			busy = true;
			deactivate();
			return;
		}

		var payload = {
			action: root.getAttribute( 'data-action' ),
			nonce: root.getAttribute( 'data-nonce' ),
			reason: chosen,
			consent: '1',
			submission: form.getAttribute( 'data-submission' ),
		};

		if ( 'other' === chosen ) {
			var text = details.value.trim();
			if ( ! text ) {
				setError( root.getAttribute( 'data-msg-empty' ) );
				details.focus();
				return;
			}
			if ( text.length > max ) {
				setError( root.getAttribute( 'data-msg-long' ) );
				details.focus();
				return;
			}
			payload.details = text;
		}

		busy = true;
		buttons.forEach( function ( b ) {
			b.disabled = true;
		} );
		status.textContent = root.getAttribute( 'data-msg-busy' );

		send( payload ).then( deactivate, deactivate );
	}

	function onKeydown( event ) {
		if ( root.hidden ) {
			return;
		}
		if ( 'Escape' === event.key ) {
			event.preventDefault();
			close();
			return;
		}
		if ( 'Tab' !== event.key ) {
			return;
		}
		var items = focusables();
		if ( ! items.length ) {
			return;
		}
		var first = items[ 0 ];
		var last = items[ items.length - 1 ];
		if ( event.shiftKey && ( document.activeElement === first || ! dialog.contains( document.activeElement ) || document.activeElement.id === 'mff-feedback-title' ) ) {
			event.preventDefault();
			last.focus();
		} else if ( ! event.shiftKey && document.activeElement === last ) {
			event.preventDefault();
			first.focus();
		}
	}

	function wire( row ) {
		var anchor = row.querySelector( '.deactivate a[href]' );
		if ( ! anchor || anchor.getAttribute( 'data-mff-feedback' ) ) {
			return;
		}
		anchor.setAttribute( 'data-mff-feedback', '1' );
		anchor.addEventListener( 'click', function ( event ) {
			if ( event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey ) {
				return;
			}
			try {
				open( anchor );
				event.preventDefault();
			} catch ( e ) {
				// The modal could not open: WordPress's own link carries on.
				root.hidden = true;
				document.body.classList.remove( 'mff-feedback-open' );
			}
		} );
	}

	form.addEventListener( 'change', function ( event ) {
		if ( 'mff_feedback_reason' === event.target.name || event.target === consent ) {
			syncOther();
		}
	} );
	details.addEventListener( 'input', function () {
		updateCount();
		if ( details.value.trim() ) {
			setError( '' );
		}
	} );
	form.addEventListener( 'submit', submit );
	root.querySelectorAll( '[data-mff-feedback-cancel]' ).forEach( function ( el ) {
		el.addEventListener( 'click', close );
	} );
	document.addEventListener( 'keydown', onKeydown );
	rows().forEach( wire );
}() );
