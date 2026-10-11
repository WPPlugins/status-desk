/* Status Desk admin page: color picker, icon picker, live badge preview, enhanced selects, help tips, unsaved-changes warning. */
( function ( $ ) {
	'use strict';

	var config = window.statusDeskAdmin || { maxNext: 5, maxNextText: '', placeholder: '' };

	function luminance( hex ) {
		var c = [ 0, 2, 4 ].map( function ( i ) {
			var v = parseInt( hex.slice( i, i + 2 ), 16 ) / 255;
			return v <= 0.03928 ? v / 12.92 : Math.pow( ( v + 0.055 ) / 1.055, 2.4 );
		} );
		return 0.2126 * c[ 0 ] + 0.7152 * c[ 1 ] + 0.0722 * c[ 2 ];
	}

	function contrast( color ) {
		var hex = String( color || '' ).replace( '#', '' );
		if ( 3 === hex.length ) {
			hex = hex[ 0 ] + hex[ 0 ] + hex[ 1 ] + hex[ 1 ] + hex[ 2 ] + hex[ 2 ];
		}
		if ( 6 !== hex.length ) {
			return '';
		}
		var l = luminance( hex );
		// Black or white, whichever has the higher WCAG contrast (always at least 4.5:1).
		return 1.05 / ( l + 0.05 ) >= ( l + 0.05 ) / 0.05 ? '#ffffff' : '#000000';
	}

	function updatePreview() {
		var $mark = $( '.sdesk-preview-wrap mark.order-status' );
		if ( ! $mark.length ) {
			return;
		}
		var label = String( $( '#sdesk-label' ).val() || '' ).trim() || $mark.data( 'fallback' ) || '';
		var color = $( '#sdesk-color' ).val();
		var icon = $( 'input[name="icon"]:checked' ).val();
		var $span = $mark.find( 'span' ).first().empty();
		if ( icon ) {
			$span.append( $( '<span class="dashicons" aria-hidden="true"></span>' ).addClass( 'dashicons-' + icon ) );
		}
		$span.append( document.createTextNode( label ) );
		$mark.css( { background: color || '', color: color ? contrast( color ) : '' } );
	}

	$( function () {
		var $mark = $( '.sdesk-preview-wrap mark.order-status' );
		$mark.data( 'fallback', $mark.text() );

		if ( $.fn.wpColorPicker ) {
			$( '.sdesk-color' ).wpColorPicker( {
				change: function ( event, ui ) {
					$( event.target ).val( ui.color.toString() );
					updatePreview();
				},
				clear: function () {
					setTimeout( updatePreview, 0 );
				}
			} );
		}
		$( '#sdesk-label' ).on( 'input', updatePreview );
		$( 'input[name="icon"]' ).on( 'change', updatePreview );
		updatePreview();

		if ( $.fn.selectWoo ) {
			$( '.sdesk-next-select' ).selectWoo( {
				width: 'resolve',
				placeholder: config.placeholder,
				maximumSelectionLength: parseInt( config.maxNext, 10 ) || 5,
				language: {
					maximumSelected: function () {
						return config.maxNextText;
					}
				}
			} );
		}

		if ( $.fn.tipTip ) {
			$( '.sdesk-wrap .woocommerce-help-tip' ).tipTip( {
				attribute: 'data-tip',
				fadeIn: 50,
				fadeOut: 50,
				delay: 200,
				keepAlive: true
			} );
			// Keyboard users: open the tip on focus, like on hover.
			$( '.sdesk-wrap' ).on( 'focus', '.woocommerce-help-tip', function () {
				$( this ).trigger( 'mouseover' );
			} ).on( 'blur', '.woocommerce-help-tip', function () {
				$( this ).trigger( 'mouseout' );
			} );
		}

		// "Customer can pay" has no effect while the status counts as paid.
		var $paid = $( '#sdesk-is_paid' );
		var $pay = $( '#sdesk-needs_payment' );
		function syncPayment() {
			var paid = $paid.is( ':checked' );
			$pay.prop( 'disabled', paid ).closest( '.sdesk-flag-row' ).toggleClass( 'is-disabled', paid );
			$pay.closest( 'label' ).attr( 'title', paid ? ( config.paidHint || '' ) : '' );
		}
		if ( $paid.length && $pay.length ) {
			$paid.on( 'change', syncPayment );
			syncPayment();
		}

		// Warn before leaving the status form with unsaved changes.
		var $form = $( '#sdesk-status-form' );
		if ( $form.length ) {
			var initial = null;
			setTimeout( function () {
				// After a validation error the restored values are not saved yet.
				initial = $( '.sdesk-field-error' ).length ? '' : $form.serialize();
			}, 0 );
			$form.on( 'submit', function () {
				initial = null;
			} );
			$( window ).on( 'beforeunload', function () {
				if ( null !== initial && $form.serialize() !== initial ) {
					return true;
				}
			} );
		}
	} );
}( jQuery ) );
