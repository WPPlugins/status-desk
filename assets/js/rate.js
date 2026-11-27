( function () {
	'use strict';
	var data = window['statusDeskRate'];
	if ( ! data ) {
		return;
	}
	var box = document.querySelector( '.' + data.box );
	if ( ! box ) {
		return;
	}

	function save( url ) {
		return window.fetch( url + '&via=fetch', { credentials: 'same-origin' } );
	}

	function remove() {
		if ( box.parentNode ) {
			box.parentNode.removeChild( box );
		}
	}

	box.addEventListener( 'click', function ( event ) {
		var target = event.target;
		if ( ! target || ! target.closest ) {
			return;
		}
		if ( target.closest( '.notice-dismiss' ) ) {
			if ( window.fetch ) {
				save( box.getAttribute( 'data-later' ) );
			}
			return;
		}
		if ( target.closest( '.sdesk-rate-go' ) ) {
			window.setTimeout( remove, 300 );
			return;
		}
		var link = target.closest( '.sdesk-rate-link' );
		if ( ! link || ! window.fetch ) {
			return;
		}
		event.preventDefault();
		save( link.getAttribute( 'href' ) ).then( remove, function () {
			window.location.href = link.getAttribute( 'href' );
		} );
	} );
}() );
