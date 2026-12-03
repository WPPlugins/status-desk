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

	function hex6( color ) {
		var hex = String( color || '' ).replace( '#', '' );
		if ( 3 === hex.length ) {
			hex = hex[ 0 ] + hex[ 0 ] + hex[ 1 ] + hex[ 1 ] + hex[ 2 ] + hex[ 2 ];
		}
		return /^[0-9a-fA-F]{6}$/.test( hex ) ? hex.toLowerCase() : '';
	}

	function mix( hex, fn ) {
		return '#' + [ 0, 2, 4 ].map( function ( i ) {
			var v = Math.round( fn( parseInt( hex.slice( i, i + 2 ), 16 ) ) );
			return ( v < 16 ? '0' : '' ) + v.toString( 16 );
		} ).join( '' );
	}

	function ratio( a, b ) {
		var la = luminance( hex6( a ) );
		var lb = luminance( hex6( b ) );
		return ( Math.max( la, lb ) + 0.05 ) / ( Math.min( la, lb ) + 0.05 );
	}

	function soft( color ) {
		var hex = hex6( color );
		if ( ! hex ) {
			return null;
		}
		var bg = mix( hex, function ( c ) {
			return 255 - ( 255 - c ) * 0.16;
		} );
		var factor = 0.62;
		var shade = function ( f ) {
			return mix( hex, function ( c ) {
				return c * f;
			} );
		};
		var text = shade( factor );
		while ( ratio( text, bg ) < 4.5 && factor > 0.1 ) {
			factor -= 0.06;
			text = shade( factor );
		}
		return { bg: bg, text: text, icon: ratio( '#' + hex, bg ) >= 3 ? '#' + hex : text };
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
		var colors = soft( color );
		$mark.css( { background: colors ? colors.bg : '', color: colors ? colors.text : '' } );
		$mark.find( '.dashicons' ).css( 'color', colors ? colors.icon : '' );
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
			$( '.sdesk-multi-select' ).each( function () {
				$( this ).selectWoo( {
					width: 'resolve',
					placeholder: $( this ).data( 'placeholder' ) || ''
				} );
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
			$( '.sdesk-wrap' ).on( 'focus', '.woocommerce-help-tip', function () {
				$( this ).trigger( 'mouseover' );
			} ).on( 'blur', '.woocommerce-help-tip', function () {
				$( this ).trigger( 'mouseout' );
			} );
		}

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

		var $reorder = $( '.sdesk-reorder' );
		if ( $reorder.length ) {
			var live = $( '#sdesk-reorder-live' );
			var say = function ( text ) {
				live.text( '' );
				setTimeout( function () {
					live.text( text );
				}, 50 );
			};
			var fixTop = function ( $item ) {
				var $first = $reorder.children( 'li' ).first();
				if ( $first.hasClass( 'is-own' ) ) {
					$first.insertAfter( $reorder.children( 'li.is-core' ).first() );
					say( String( config.topLimit || '' ).replace( '%s', $first.data( 'label' ) ) );
					return true;
				}
				return false;
			};
			var announce = function ( $item ) {
				var $prev = $item.prev( 'li' );
				say( String( config.movedAfter || '' ).replace( '%1$s', $item.data( 'label' ) ).replace( '%2$s', $prev.data( 'label' ) || '' ) );
			};
			if ( $.fn.sortable ) {
				$reorder.sortable( {
					items: '> li',
					cancel: '.is-core, button',
					handle: '.sdesk-reorder-handle, mark',
					axis: 'y',
					placeholder: 'sdesk-reorder-placeholder',
					forcePlaceholderSize: true,
					update: function ( event, ui ) {
						if ( ! fixTop( ui.item ) ) {
							announce( ui.item );
						}
					}
				} );
			}
			$reorder.on( 'click', '.sdesk-move-up, .sdesk-move-down', function () {
				var $item = $( this ).closest( 'li' );
				var up = $( this ).hasClass( 'sdesk-move-up' );
				var $target = up ? $item.prev( 'li' ) : $item.next( 'li' );
				if ( ! $target.length ) {
					return;
				}
				if ( up ) {
					$item.insertBefore( $target );
				} else {
					$item.insertAfter( $target );
				}
				if ( ! fixTop( $item ) ) {
					announce( $item );
				}
				$( this ).trigger( 'focus' );
			} );
		}

		var $form = $( '#sdesk-status-form' );
		if ( $form.length ) {
			var initial = null;
			setTimeout( function () {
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
