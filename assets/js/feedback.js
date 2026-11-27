( function () {
	'use strict';
	var data = window['statusDeskFeedback'];
	if ( ! data || 'function' !== typeof window.HTMLDialogElement ) {
		return;
	}
	var css = data.css;
	var text = data.text;
	var icons = {
		clock: '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
		cross: '<circle cx="12" cy="12" r="9"/><path d="M9 9l6 6M15 9l-6 6"/>',
		alert: '<path d="M12 3l9 16H3z"/><path d="M12 10v4M12 17v.5"/>',
		plus: '<path d="M12 5v14M5 12h14"/>',
		gear: '<circle cx="12" cy="12" r="3"/><path d="M12 2v3M12 19v3M2 12h3M19 12h3M5 5l2 2M17 17l2 2M5 19l2-2M17 7l2-2"/>',
		swap: '<path d="M4 7h11M4 7l3-3M4 7l3 3M20 17H9M20 17l-3-3M20 17l-3 3"/>',
		tag: '<path d="M3 12l9-9h9v9l-9 9z"/><circle cx="16" cy="8" r="1.5"/>',
		check: '<path d="M5 12l5 5 9-10"/>',
		chat: '<path d="M4 5h16v11H8l-4 4z"/>'
	};

	function el( tag, cls, content ) {
		var node = document.createElement( tag );
		if ( cls ) {
			node.className = cls;
		}
		if ( content ) {
			node.textContent = content;
		}
		return node;
	}

	function icon( name ) {
		var svg = document.createElementNS( 'http://www.w3.org/2000/svg', 'svg' );
		svg.setAttribute( 'viewBox', '0 0 24 24' );
		svg.setAttribute( 'aria-hidden', 'true' );
		svg.setAttribute( 'focusable', 'false' );
		svg.innerHTML = icons[ name ] || '';
		return svg;
	}

	var current = null;
	var reason = null;
	var href = '';
	var opener = null;

	var dialog = el( 'dialog', css );
	dialog.setAttribute( 'aria-labelledby', css + '-title' );
	var body = el( 'div', css + '-body' );
	var title = el( 'h2', '', text.title );
	title.id = css + '-title';
	var intro = el( 'p', css + '-intro' );
	var heart = el( 'span', css + '-heart' );
	heart.setAttribute( 'aria-hidden', 'true' );
	var introText = el( 'span' );
	intro.appendChild( introText );
	intro.appendChild( document.createTextNode( ' ' ) );
	intro.appendChild( heart );
	var tiles = el( 'div', css + '-tiles' );
	var more = el( 'div', css + '-more' );
	var field = el( 'textarea' );
	field.rows = 2;
	field.maxLength = 1000;
	var help = el( 'p', css + '-help' );
	var helpLink = el( 'a', '', text.helpGo );
	helpLink.target = '_blank';
	helpLink.rel = 'noopener';
	helpLink.appendChild( el( 'span', 'screen-reader-text', ' ' + text.newTab ) );
	help.appendChild( document.createTextNode( text.help + ' ' ) );
	help.appendChild( helpLink );
	var reply = el( 'label', css + '-reply' );
	var replyBox = el( 'input' );
	replyBox.type = 'checkbox';
	reply.appendChild( replyBox );
	reply.appendChild( document.createTextNode( ' ' + text.reply ) );
	more.appendChild( field );
	more.appendChild( help );
	if ( text.reply ) {
		more.appendChild( reply );
	}
	var note = el( 'p', css + '-note', text.sends + ' ' );
	var privacy = el( 'a', '', text.privacy );
	privacy.href = data.privacy;
	privacy.target = '_blank';
	privacy.rel = 'noopener';
	privacy.appendChild( el( 'span', 'screen-reader-text', ' ' + text.newTab ) );
	note.appendChild( privacy );
	body.appendChild( title );
	body.appendChild( intro );
	body.appendChild( tiles );
	body.appendChild( more );
	body.appendChild( note );

	var foot = el( 'div', css + '-foot' );
	var skip = el( 'button', css + '-skip', text.skip );
	skip.type = 'button';
	var space = el( 'span', css + '-space' );
	var cancel = el( 'button', 'button', text.cancel );
	cancel.type = 'button';
	var go = el( 'button', 'button button-primary', text.send );
	go.type = 'button';
	foot.appendChild( skip );
	foot.appendChild( space );
	foot.appendChild( cancel );
	foot.appendChild( go );
	dialog.appendChild( body );
	dialog.appendChild( foot );
	document.body.appendChild( dialog );

	function sends() {
		return reason && false !== reason.send;
	}

	function update() {
		var list = tiles.querySelectorAll( 'button' );
		Array.prototype.forEach.call( list, function ( button ) {
			var on = reason && button.getAttribute( 'data-key' ) === reason.key;
			button.classList.toggle( 'is-selected', !! on );
			button.setAttribute( 'aria-pressed', on ? 'true' : 'false' );
		} );
		go.disabled = ! reason;
		go.textContent = sends() || ! reason ? text.send : text.off;
		more.style.display = sends() ? '' : 'none';
		field.style.display = reason && reason.field ? '' : 'none';
		field.placeholder = reason && reason.field ? reason.field : '';
		field.setAttribute( 'aria-label', reason && reason.field ? reason.field : '' );
		help.style.display = reason && reason.help ? '' : 'none';
		note.style.display = reason && ! sends() ? 'none' : '';
	}

	function build() {
		tiles.innerHTML = '';
		data.reasons.forEach( function ( item ) {
			if ( item.pro && 'pro' !== current.kind ) {
				return;
			}
			var button = el( 'button', css + '-tile' + ( item.wide ? ' is-wide' : '' ) );
			button.type = 'button';
			button.setAttribute( 'data-key', item.key );
			button.setAttribute( 'aria-pressed', 'false' );
			button.appendChild( icon( item.icon ) );
			button.appendChild( el( 'span', '', item.text ) );
			button.addEventListener( 'click', function () {
				reason = item;
				update();
				if ( item.field ) {
					field.focus();
				}
			} );
			tiles.appendChild( button );
		} );
	}

	function leave() {
		window.location.href = href;
	}

	function open( plugin, url, from ) {
		current = null;
		data.plugins.forEach( function ( row ) {
			if ( row.plugin === plugin ) {
				current = row;
			}
		} );
		if ( ! current ) {
			window.location.href = url;
			return;
		}
		href = url;
		opener = from || null;
		reason = null;
		field.value = '';
		replyBox.checked = false;
		introText.textContent = current.intro;
		helpLink.href = current.support;
		skip.disabled = false;
		cancel.disabled = false;
		build();
		update();
		dialog.showModal();
		var first = tiles.querySelector( 'button' );
		if ( first ) {
			first.focus();
		}
	}

	data.open = open;

	skip.addEventListener( 'click', leave );
	cancel.addEventListener( 'click', function () {
		dialog.close();
	} );
	dialog.addEventListener( 'close', function () {
		if ( opener ) {
			opener.focus();
		}
	} );
	go.addEventListener( 'click', function () {
		if ( ! reason ) {
			return;
		}
		if ( ! sends() || ! window.fetch ) {
			leave();
			return;
		}
		go.disabled = true;
		skip.disabled = true;
		cancel.disabled = true;
		go.textContent = text.sending;
		var form = new window.URLSearchParams();
		form.append( 'action', 'status_desk_feedback' );
		form.append( '_wpnonce', data.nonce );
		form.append( 'plugin', current.plugin );
		form.append( 'reason', reason.key );
		form.append( 'details', reason.field ? field.value : '' );
		form.append( 'reply', text.reply && replyBox.checked ? '1' : '0' );
		window.setTimeout( leave, 8000 );
		window.fetch( data.url, { method: 'POST', credentials: 'same-origin', body: form } ).then( leave, leave );
	} );

	data.plugins.forEach( function ( row ) {
		if ( row.chained ) {
			return;
		}
		var tr = document.querySelector( 'tr[data-plugin="' + row.plugin + '"]' );
		var link = tr ? tr.querySelector( '.deactivate a' ) : null;
		if ( ! link ) {
			return;
		}
		link.addEventListener( 'click', function ( event ) {
			event.preventDefault();
			open( row.plugin, link.getAttribute( 'href' ), link );
		} );
	} );
}() );
