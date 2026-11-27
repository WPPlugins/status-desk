( function () {
	'use strict';
	var data = window.statusDeskTurnOff;
	if ( ! data || 'function' !== typeof window.HTMLDialogElement ) {
		return;
	}
	var row = document.querySelector( 'tr[data-plugin="' + data.plugin + '"]' );
	var link = row ? row.querySelector( '.deactivate a' ) : null;
	if ( ! link ) {
		return;
	}

	function el( tag, attrs, text ) {
		var node = document.createElement( tag );
		Object.keys( attrs || {} ).forEach( function ( key ) {
			node.setAttribute( key, attrs[ key ] );
		} );
		if ( text ) {
			node.textContent = text;
		}
		return node;
	}

	var dialog = el( 'dialog', { id: 'status-desk-turn-off', 'class': 'sdesk-turn-off', 'aria-labelledby': 'status-desk-turn-off-title', 'aria-describedby': 'status-desk-turn-off-intro' } );
	dialog.appendChild( el( 'h2', { id: 'status-desk-turn-off-title' }, data.title ) );
	dialog.appendChild( el( 'p', { id: 'status-desk-turn-off-intro' }, data.intro ) );
	var list = el( 'ul', {} );
	data.lines.forEach( function ( line ) {
		list.appendChild( el( 'li', {}, line ) );
	} );
	dialog.appendChild( list );
	dialog.appendChild( el( 'p', {}, data.outro ) );
	var buttons = el( 'p', { 'class': 'sdesk-turn-off-buttons' } );
	var cancel = el( 'button', { type: 'button', 'class': 'button' }, data.cancel );
	var confirm = el( 'a', { href: link.getAttribute( 'href' ), 'class': 'button button-primary' }, data.confirm );
	buttons.appendChild( cancel );
	buttons.appendChild( document.createTextNode( ' ' ) );
	buttons.appendChild( confirm );
	dialog.appendChild( buttons );
	document.body.appendChild( dialog );

	var style = el( 'style', {} );
	style.textContent = '.sdesk-turn-off{box-sizing:border-box;max-width:520px;width:calc(100% - 32px);max-height:calc(100vh - 32px);overflow:auto;border:0;border-radius:4px;padding:16px 24px;box-shadow:0 3px 30px rgba(0,0,0,.2)}' +
		'.sdesk-turn-off::backdrop{background:rgba(0,0,0,.5)}.sdesk-turn-off h2{margin-top:8px}.sdesk-turn-off ul{list-style:disc;margin-left:20px}' +
		'.sdesk-turn-off-buttons{text-align:right;margin-bottom:8px}';
	document.head.appendChild( style );

	cancel.addEventListener( 'click', function () {
		dialog.close();
	} );
	confirm.addEventListener( 'click', function ( event ) {
		var survey = window.statusDeskFeedback;
		if ( survey && 'function' === typeof survey.open ) {
			event.preventDefault();
			dialog.close();
			survey.open( data.plugin, confirm.getAttribute( 'href' ), link );
		}
	} );
	dialog.addEventListener( 'close', function () {
		link.focus();
	} );
	link.addEventListener( 'click', function ( event ) {
		event.preventDefault();
		dialog.showModal();
		cancel.focus();
	} );
}() );
