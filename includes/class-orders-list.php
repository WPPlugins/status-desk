<?php

namespace StatusDesk;

defined( 'ABSPATH' ) || exit;

class Orders_List {
	const ACTION_PREFIX = 'sdesk-';

	const CORE_COLORS = array(
		'processing' => '#5b841b',
		'completed'  => '#2e4453',
		'on-hold'    => '#94660c',
		'pending'    => '#646970',
		'cancelled'  => '#646970',
		'refunded'   => '#646970',
		'failed'     => '#b32d2e',
	);

	const BUTTON_CSS = 'td.wc_actions a.button.wc-action-button[class*="wc-action-button-sdesk-"],td.wc_actions a.button.wc-action-button-complete,td.wc_actions a.button.wc-action-button-processing{width:auto!important;height:30px!important;line-height:28px!important;min-height:30px;text-indent:0!important;padding:0 12px 0 10px!important;margin:2px 0 2px 6px;display:inline-flex!important;align-items:center;gap:6px;border-radius:15px;font-size:12.5px;font-weight:500;background:#fff;border:1px solid var(--sdesk-c);color:#1d2327;box-shadow:none;overflow:visible;white-space:nowrap;vertical-align:middle}td.wc_actions a.button.wc-action-button[class*="wc-action-button-sdesk-"]::after,td.wc_actions a.button.wc-action-button-complete::after,td.wc_actions a.button.wc-action-button-processing::after{position:static!important;margin:0!important;width:16px!important;height:16px!important;line-height:16px!important;top:auto;left:auto;font-size:15px;color:var(--sdesk-c);order:-1;text-indent:0}td.wc_actions a.button.wc-action-button[class*="wc-action-button-sdesk-"]:hover,td.wc_actions a.button.wc-action-button-complete:hover,td.wc_actions a.button.wc-action-button-processing:hover,td.wc_actions a.button.wc-action-button[class*="wc-action-button-sdesk-"]:focus,td.wc_actions a.button.wc-action-button-complete:focus,td.wc_actions a.button.wc-action-button-processing:focus{background:var(--sdesk-t);color:#1d2327;border-color:var(--sdesk-c)}td.wc_actions a.button.wc-action-button[class*="wc-action-button-sdesk-"]:focus,td.wc_actions a.button.wc-action-button-complete:focus,td.wc_actions a.button.wc-action-button-processing:focus{box-shadow:0 0 0 1px var(--sdesk-c);outline:2px solid transparent}td.wc_actions a.button.wc-action-button-complete{--sdesk-c:#2e4453;--sdesk-t:#e5e9ec}td.wc_actions a.button.wc-action-button-processing{--sdesk-c:#5b841b;--sdesk-t:#ebf0e3}.wp-list-table .column-wc_actions{width:auto;min-width:8em}';

	public function init() {
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_styles' ) );
		add_filter( 'bulk_actions-edit-shop_order', array( $this, 'add_bulk_actions' ), 20 );
		add_filter( 'bulk_actions-woocommerce_page_wc-orders', array( $this, 'add_bulk_actions' ), 20 );
		add_filter( 'woocommerce_admin_order_actions', array( $this, 'add_order_actions' ), 20, 2 );
		add_filter( 'woocommerce_admin_order_preview_actions', array( $this, 'add_preview_actions' ), 20, 2 );
		add_action( 'admin_notices', array( $this, 'maybe_actions_column_notice' ) );
		add_action( 'admin_post_status_desk_show_actions', array( $this, 'handle_show_actions' ) );
		add_action( 'admin_post_status_desk_dismiss_actions_notice', array( $this, 'handle_dismiss_notice' ) );
	}

	public static function list_screen_ids() {
		return array( 'woocommerce_page_wc-orders', 'edit-shop_order' );
	}

	public static function has_buttons() {
		return ! empty( self::statuses_with_buttons() );
	}

	public static function statuses_with_buttons() {
		$all = array();
		foreach ( array_merge( array_keys( Settings::statuses() ), Settings::workflow_core_slugs() ) as $slug ) {
			$next = Settings::next_statuses_for( $slug );
			if ( ! empty( $next ) ) {
				$all[ $slug ] = $next;
			}
		}
		return $all;
	}

	public static function actions_column_hidden() {
		$screen_id = Settings::hpos_enabled() ? 'woocommerce_page_wc-orders' : 'edit-shop_order';
		$hidden    = get_user_option( 'manage' . $screen_id . 'columnshidden' );
		if ( ! is_array( $hidden ) ) {
			return true;
		}
		return in_array( 'wc_actions', $hidden, true );
	}

	public static function show_actions_url( $return_url ) {
		return wp_nonce_url(
			add_query_arg(
				array(
					'action'   => 'status_desk_show_actions',
					'redirect' => rawurlencode( $return_url ),
				),
				admin_url( 'admin-post.php' )
			),
			'status_desk_show_actions'
		);
	}

	public function maybe_actions_column_notice() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || ! in_array( $screen->id, self::list_screen_ids(), true ) || ! current_user_can( 'edit_shop_orders' ) ) {
			return;
		}
		if ( in_array( Admin::query( 'action' ), array( 'edit', 'new' ), true ) ) {
			return;
		}
		if ( ! self::has_buttons() || ! self::actions_column_hidden() || get_user_meta( get_current_user_id(), 'status_desk_actions_notice_dismissed', true ) ) {
			return;
		}

		$here    = Settings::hpos_enabled() ? admin_url( 'admin.php?page=wc-orders' ) : admin_url( 'edit.php?post_type=shop_order' );
		$dismiss = wp_nonce_url( add_query_arg( array( 'action' => 'status_desk_dismiss_actions_notice' ), admin_url( 'admin-post.php' ) ), 'status_desk_dismiss_actions_notice' );

		echo '<div class="notice notice-info"><p>';
		echo esc_html__( 'Status Desk: your next-status buttons are in the Actions column, which is hidden.', 'status-desk' ) . ' ';
		echo '<a class="button button-small" href="' . esc_url( self::show_actions_url( $here ) ) . '">' . esc_html__( 'Show the Actions column', 'status-desk' ) . '</a> ';
		echo '<a href="' . esc_url( $dismiss ) . '">' . esc_html__( 'Don\'t show again', 'status-desk' ) . '</a>';
		echo '</p></div>';
	}

	public function handle_show_actions() {
		check_admin_referer( 'status_desk_show_actions' );
		if ( ! current_user_can( 'edit_shop_orders' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'status-desk' ), 403 );
		}

		$user_id = get_current_user_id();
		foreach ( self::list_screen_ids() as $screen_id ) {
			$key    = 'manage' . $screen_id . 'columnshidden';
			$hidden = get_user_option( $key );
			if ( ! is_array( $hidden ) ) {
				$hidden = array( 'billing_address', 'shipping_address', 'wc_actions' );
			}
			update_user_meta( $user_id, $key, array_values( array_diff( $hidden, array( 'wc_actions' ) ) ) );
		}

		$redirect = isset( $_GET['redirect'] ) && is_string( $_GET['redirect'] ) ? esc_url_raw( wp_unslash( $_GET['redirect'] ) ) : '';
		wp_safe_redirect( '' !== $redirect ? $redirect : admin_url() );
		exit;
	}

	public function handle_dismiss_notice() {
		check_admin_referer( 'status_desk_dismiss_actions_notice' );
		if ( ! current_user_can( 'edit_shop_orders' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'status-desk' ), 403 );
		}
		update_user_meta( get_current_user_id(), 'status_desk_actions_notice_dismissed', 1 );
		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url() );
		exit;
	}

	public static function order_screen_ids() {
		$ids = array( 'edit-shop_order', 'shop_order', 'woocommerce_page_wc-orders' );
		if ( function_exists( 'wc_get_page_screen_id' ) ) {
			$ids[] = wc_get_page_screen_id( 'shop-order' );
		}
		return array_values( array_unique( array_filter( $ids ) ) );
	}

	public function enqueue_styles() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || ! in_array( $screen->id, self::order_screen_ids(), true ) ) {
			return;
		}

		$css = self::build_css();
		if ( '' === $css ) {
			return;
		}

		wp_register_style( 'status-desk-orders', false, array(), STATUS_DESK_VERSION );
		wp_enqueue_style( 'status-desk-orders' );
		wp_add_inline_style( 'status-desk-orders', $css );
	}

	public static function build_css() {
		$css     = '';
		$targets = array();

		foreach ( Settings::statuses() as $status ) {
			$slug = (string) $status['slug'];
			if ( ! preg_match( '/^[a-z0-9_-]+$/', $slug ) ) {
				continue;
			}
			$status['color'] = Settings::sanitize_color( $status['color'] ?? '' );
			$status['icon']  = Icons::exists( $status['icon'] ?? '' ) ? $status['icon'] : '';
			$soft            = '' !== $status['color'] ? self::soft_colors( $status['color'] ) : null;
			if ( null !== $soft ) {
				$css .= sprintf(
					'mark.order-status.status-%1$s{background:%2$s;color:%3$s;}',
					$slug,
					$soft['bg'],
					$soft['text']
				);
			}
			if ( '' !== $status['icon'] ) {
				$css .= sprintf(
					'mark.order-status.status-%1$s>span::before{font-family:dashicons;content:%2$s;margin-right:4px;vertical-align:-2px;font-size:14px;line-height:1;%3$s}',
					$slug,
					Icons::css_content( $status['icon'] ),
					null !== $soft ? 'color:' . $soft['icon'] . ';' : ''
				);
			}
		}

		foreach ( self::statuses_with_buttons() as $next ) {
			foreach ( $next as $target ) {
				$targets[ $target ] = true;
			}
		}

		foreach ( array_keys( $targets ) as $target ) {
			if ( ! preg_match( '/^[a-z0-9_-]+$/', (string) $target ) ) {
				continue;
			}
			$css .= sprintf(
				'.wc-action-button-%1$s%2$s::after{font-family:dashicons!important;content:%3$s!important;}.wc-action-button-%1$s%2$s{--sdesk-c:%4$s;--sdesk-t:%5$s;}',
				self::ACTION_PREFIX,
				$target,
				Icons::css_content( self::button_icon( $target ) ),
				self::button_color( $target ),
				self::tint( self::button_color( $target ), 0.12 )
			);
		}

		if ( ! empty( $targets ) ) {
			$css .= self::BUTTON_CSS;
		}

		return $css;
	}

	public static function button_icon( $target ) {
		$status = Settings::status( $target );
		if ( null !== $status && '' !== $status['icon'] ) {
			return $status['icon'];
		}

		$core = array(
			'completed'  => 'yes',
			'processing' => 'update',
			'on-hold'    => 'clock',
			'cancelled'  => 'dismiss',
			'refunded'   => 'undo',
			'pending'    => 'money-alt',
			'failed'     => 'warning',
		);

		return $core[ $target ] ?? 'flag';
	}

	public static function button_color( $target ) {
		$status = Settings::status( $target );
		if ( null !== $status && '' !== Settings::sanitize_color( $status['color'] ?? '' ) ) {
			return self::soft_colors( Settings::sanitize_color( $status['color'] ) )['icon'];
		}
		return self::CORE_COLORS[ $target ] ?? '#2271b1';
	}

	private static function hex6( $hex ) {
		$hex = ltrim( (string) $hex, '#' );
		if ( 3 === strlen( $hex ) ) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}
		return preg_match( '/^[0-9a-fA-F]{6}$/', $hex ) ? strtolower( $hex ) : '';
	}

	public static function tint( $hex, $amount ) {
		$hex = self::hex6( $hex );
		if ( '' === $hex ) {
			return '#f0f0f1';
		}
		$out = '#';
		foreach ( array( 0, 2, 4 ) as $offset ) {
			$c    = hexdec( substr( $hex, $offset, 2 ) );
			$out .= sprintf( '%02x', (int) round( 255 - ( 255 - $c ) * $amount ) );
		}
		return $out;
	}

	private static function shade( $hex, $factor ) {
		$out = '#';
		foreach ( array( 0, 2, 4 ) as $offset ) {
			$out .= sprintf( '%02x', (int) round( hexdec( substr( $hex, $offset, 2 ) ) * $factor ) );
		}
		return $out;
	}

	private static function ratio( $a, $b ) {
		$la = self::luminance( self::hex6( $a ) );
		$lb = self::luminance( self::hex6( $b ) );
		return ( max( $la, $lb ) + 0.05 ) / ( min( $la, $lb ) + 0.05 );
	}

	public static function soft_colors( $hex ) {
		$hex = self::hex6( $hex );
		if ( '' === $hex ) {
			return array(
				'bg'   => '#e5e5e5',
				'text' => '#454545',
				'icon' => '#454545',
			);
		}
		$bg     = self::tint( $hex, 0.16 );
		$factor = 0.62;
		$text   = self::shade( $hex, $factor );
		while ( self::ratio( $text, $bg ) < 4.5 && $factor > 0.1 ) {
			$factor -= 0.06;
			$text    = self::shade( $hex, $factor );
		}
		$icon = self::ratio( '#' . $hex, $bg ) >= 3 ? '#' . $hex : $text;
		return array(
			'bg'   => $bg,
			'text' => $text,
			'icon' => $icon,
		);
	}

	public static function contrast_color( $hex ) {
		$hex = ltrim( (string) $hex, '#' );
		if ( 3 === strlen( $hex ) ) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}
		if ( 6 !== strlen( $hex ) ) {
			return '#1d2327';
		}

		$luminance = self::luminance( $hex );

		$with_white = 1.05 / ( $luminance + 0.05 );
		$with_black = ( $luminance + 0.05 ) / 0.05;

		return $with_white >= $with_black ? '#ffffff' : '#000000';
	}

	private static function luminance( $hex ) {
		$channels = array();
		foreach ( array( 0, 2, 4 ) as $offset ) {
			$c          = hexdec( (string) substr( $hex, $offset, 2 ) ) / 255;
			$channels[] = $c <= 0.03928 ? $c / 12.92 : pow( ( $c + 0.055 ) / 1.055, 2.4 );
		}

		return 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];
	}

	public function add_bulk_actions( $actions ) {
		if ( ! is_array( $actions ) || isset( $actions['untrash'] ) ) {
			return $actions;
		}

		$extra = array();
		foreach ( Settings::statuses() as $status ) {
			$extra[ 'mark_' . $status['slug'] ] = esc_html(
				sprintf(
					/* translators: %s: order status label */
					__( 'Change status to %s', 'status-desk' ),
					Settings::plain_text( $status['label'] )
				)
			);
		}

		if ( empty( $extra ) ) {
			return $actions;
		}

		$result = array();
		foreach ( $actions as $key => $label ) {
			if ( 'trash' === $key ) {
				$result = array_merge( $result, $extra );
				$extra  = array();
			}
			$result[ $key ] = $label;
		}

		return array_merge( $result, $extra );
	}

	public static function next_actions_for_order( $order ) {
		if ( ! is_object( $order ) || ! method_exists( $order, 'get_status' ) || ! method_exists( $order, 'get_id' ) ) {
			return array();
		}

		$current = $order->get_status();
		$known   = function_exists( 'wc_get_order_statuses' ) ? wc_get_order_statuses() : array();
		$actions = array();

		foreach ( Settings::next_statuses_for( $current ) as $target ) {
			if ( $target === $current || ! isset( $known[ 'wc-' . $target ] ) ) {
				continue;
			}

			$label = Settings::plain_text( $known[ 'wc-' . $target ] );
			if ( '' === $label ) {
				$label = $target;
			}

			$key             = self::ACTION_PREFIX . $target;
			$actions[ $key ] = array(
				'url'    => wp_nonce_url(
					admin_url( 'admin-ajax.php?action=woocommerce_mark_order_status&status=' . rawurlencode( $target ) . '&order_id=' . $order->get_id() ),
					'woocommerce-mark-order-status'
				),
				'name'   => $label,
				/* translators: %s: order status label */
				'title'  => sprintf( __( 'Change status to %s', 'status-desk' ), $label ),
				'action' => $key,
			);
		}

		return $actions;
	}

	private static function dedupe( array $existing, array $ours ) {
		foreach ( $existing as $action ) {
			if ( empty( $action['url'] ) ) {
				continue;
			}
			$query = wp_parse_url( html_entity_decode( (string) $action['url'] ), PHP_URL_QUERY );
			parse_str( (string) $query, $params );
			if ( ! empty( $params['status'] ) && is_string( $params['status'] ) ) {
				unset( $ours[ self::ACTION_PREFIX . sanitize_key( $params['status'] ) ] );
			}
		}
		return $ours;
	}

	public function add_order_actions( $actions, $order ) {
		if ( ! is_array( $actions ) || ! current_user_can( 'edit_shop_orders' ) ) {
			return $actions;
		}

		return array_merge( $actions, self::dedupe( $actions, self::next_actions_for_order( $order ) ) );
	}

	public function add_preview_actions( $actions, $order ) {
		if ( ! is_array( $actions ) || ! current_user_can( 'edit_shop_orders' ) ) {
			return $actions;
		}

		$existing = isset( $actions['status']['actions'] ) && is_array( $actions['status']['actions'] ) ? $actions['status']['actions'] : array();
		$ours     = self::dedupe( $existing, self::next_actions_for_order( $order ) );
		if ( empty( $ours ) ) {
			return $actions;
		}

		if ( ! isset( $actions['status'] ) ) {
			$actions['status'] = array(
				'group'   => __( 'Change status:', 'status-desk' ),
				'actions' => array(),
			);
		}

		$actions['status']['actions'] = array_merge( $existing, $ours );

		return $actions;
	}
}
