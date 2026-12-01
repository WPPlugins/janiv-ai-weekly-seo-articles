/* Weekly Articles admin: show/hide key, tidy pasted keys, copy buttons, confirm disconnect, busy buttons. */
( function () {
	'use strict';
	var t = window.weeklyArticlesL10n || {};

	document.querySelectorAll( '.wka-toggle' ).forEach( function ( btn ) {
		btn.addEventListener( 'click', function () {
			var input = document.getElementById( btn.getAttribute( 'data-target' ) );
			if ( ! input ) {
				return;
			}
			var show = input.type === 'password';
			input.type = show ? 'text' : 'password';
			btn.textContent = show ? t.hide : t.show;
		} );
	} );

	var key = document.getElementById( 'wka-key' );
	if ( key ) {
		// Key passed as #key=... by the connection page: fill the field, then remove it from the address bar.
		var m = /[#&]key=([A-Za-z0-9_]{12,64})/.exec( window.location.hash || '' );
		if ( m ) {
			key.value = m[ 1 ];
			if ( window.history && window.history.replaceState ) {
				window.history.replaceState( null, '', window.location.pathname + window.location.search );
			}
		}
		key.addEventListener( 'paste', function () {
			setTimeout( function () {
				key.value = key.value.replace( /[^a-zA-Z0-9_]/g, '' );
			}, 0 );
		} );
		if ( ! key.value ) {
			key.focus();
		}
	}

	document.querySelectorAll( '.wka-copy' ).forEach( function ( btn ) {
		btn.addEventListener( 'click', function () {
			var v = btn.getAttribute( 'data-copy' ) || '';
			var done = function () {
				btn.textContent = t.copied;
			};
			if ( navigator.clipboard ) {
				navigator.clipboard.writeText( v ).then( done, function () {} );
			}
		} );
	} );

	document.querySelectorAll( '.wka form' ).forEach( function ( form ) {
		form.addEventListener( 'submit', function ( e ) {
			if ( form.hasAttribute( 'data-confirm' ) && ! window.confirm( t.confirmDisconnect ) ) {
				e.preventDefault();
				return;
			}
			var b = form.querySelector( 'button[type=submit]' );
			if ( b && form.hasAttribute( 'data-guard' ) ) {
				b.disabled = true;
				b.textContent = t.working;
			}
		} );
	} );
} )();
