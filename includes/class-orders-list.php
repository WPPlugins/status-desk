<?php
/**
 * Orders screens: colors, icons, bulk actions, next-status buttons.
 *
 * Works for both the HPOS orders screen (admin.php?page=wc-orders) and the
 * legacy posts screen (edit.php?post_type=shop_order).
 *
 * @package StatusDesk
 */

namespace StatusDesk;

defined( 'ABSPATH' ) || exit;

/**
 * Orders list integration.
 */
class Orders_List {
	/**
	 * Action key prefix for next-status buttons.
	 */
	const ACTION_PREFIX = 'sdesk-';

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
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

	/**
	 * Screen ids of the orders list (HPOS and legacy).
	 *
	 * @return array
	 */
	public static function list_screen_ids() {
		return array( 'woocommerce_page_wc-orders', 'edit-shop_order' );
	}

	/**
	 * Whether any next-status buttons are configured.
	 *
	 * @return bool
	 */
	public static function has_buttons() {
		return ! empty( self::statuses_with_buttons() );
	}

	/**
	 * Next-status buttons of every status that can carry them (managed and built-in).
	 *
	 * @return array slug => target slugs
	 */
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

	/**
	 * Whether the current user has the Actions column hidden on the orders list.
	 *
	 * WooCommerce hides that column by default until the user enables it in Screen Options.
	 *
	 * @return bool
	 */
	public static function actions_column_hidden() {
		$screen_id = Settings::hpos_enabled() ? 'woocommerce_page_wc-orders' : 'edit-shop_order';
		$hidden    = get_user_option( 'manage' . $screen_id . 'columnshidden' );
		if ( ! is_array( $hidden ) ) {
			return true; // WooCommerce default: billing, shipping and actions are hidden.
		}
		return in_array( 'wc_actions', $hidden, true );
	}

	/**
	 * URL that turns the Actions column on and returns to $return_url.
	 *
	 * @param string $return_url Return URL.
	 * @return string
	 */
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

	/**
	 * One-time, dismissible hint on the orders list when buttons exist but the column is hidden.
	 *
	 * @return void
	 */
	public function maybe_actions_column_notice() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || ! in_array( $screen->id, self::list_screen_ids(), true ) || ! current_user_can( 'edit_shop_orders' ) ) {
			return;
		}
		// The order edit screen of High-Performance Order Storage shares the list's screen id.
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

	/**
	 * Unhide the Actions column for the current user (both order screens).
	 *
	 * @return void
	 */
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

		$redirect = '' !== Admin::query( 'redirect' ) ? esc_url_raw( Admin::query( 'redirect' ) ) : admin_url();
		wp_safe_redirect( $redirect );
		exit;
	}

	/**
	 * Hide the orders-list hint for the current user.
	 *
	 * @return void
	 */
	public function handle_dismiss_notice() {
		check_admin_referer( 'status_desk_dismiss_actions_notice' );
		if ( ! current_user_can( 'edit_shop_orders' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'status-desk' ), 403 );
		}
		update_user_meta( get_current_user_id(), 'status_desk_actions_notice_dismissed', 1 );
		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url() );
		exit;
	}

	/**
	 * Screen ids of WooCommerce order screens (list and edit, HPOS and legacy).
	 *
	 * @return array
	 */
	public static function order_screen_ids() {
		$ids = array( 'edit-shop_order', 'shop_order', 'woocommerce_page_wc-orders' );
		if ( function_exists( 'wc_get_page_screen_id' ) ) {
			$ids[] = wc_get_page_screen_id( 'shop-order' );
		}
		return array_values( array_unique( array_filter( $ids ) ) );
	}

	/**
	 * Print badge and button styles on order screens.
	 *
	 * @return void
	 */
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

	/**
	 * Build CSS for badges and action buttons.
	 *
	 * @return string
	 */
	public static function build_css() {
		$css     = '';
		$targets = array();

		foreach ( Settings::statuses() as $status ) {
			$slug = (string) $status['slug'];
			if ( ! preg_match( '/^[a-z0-9_-]+$/', $slug ) ) {
				continue; // Defense in depth: never print unexpected characters into CSS.
			}
			$status['color'] = Settings::sanitize_color( $status['color'] ?? '' );
			$status['icon']  = Icons::exists( $status['icon'] ?? '' ) ? $status['icon'] : '';
			if ( '' !== $status['color'] ) {
				$css .= sprintf(
					'mark.order-status.status-%1$s{background:%2$s;color:%3$s;}',
					$slug,
					$status['color'],
					self::contrast_color( $status['color'] )
				);
			}
			if ( '' !== $status['icon'] ) {
				$css .= sprintf(
					'mark.order-status.status-%1$s>span::before{font-family:dashicons;content:%2$s;margin-right:4px;vertical-align:-2px;font-size:14px;line-height:1;}',
					$slug,
					Icons::css_content( $status['icon'] )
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
				'.wc-action-button-%1$s%2$s::after{font-family:dashicons!important;content:%3$s!important;}',
				self::ACTION_PREFIX,
				$target,
				Icons::css_content( self::button_icon( $target ) )
			);
		}

		return $css;
	}

	/**
	 * Icon used on the button that moves an order to $target.
	 *
	 * @param string $target Target status slug.
	 * @return string Icon key.
	 */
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

	/**
	 * Black or white text depending on the background (WCAG AA for normal text).
	 *
	 * @param string $hex Background color.
	 * @return string
	 */
	public static function contrast_color( $hex ) {
		$hex = ltrim( (string) $hex, '#' );
		if ( 3 === strlen( $hex ) ) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}
		if ( 6 !== strlen( $hex ) ) {
			return '#1d2327';
		}

		$luminance = self::luminance( $hex );

		// WCAG contrast ratio against white and against black: the better one is always at least 4.5:1.
		$with_white = 1.05 / ( $luminance + 0.05 );
		$with_black = ( $luminance + 0.05 ) / 0.05;

		return $with_white >= $with_black ? '#ffffff' : '#000000';
	}

	/**
	 * WCAG relative luminance of a 6-digit hex color (without #).
	 *
	 * @param string $hex Color.
	 * @return float
	 */
	private static function luminance( $hex ) {
		$channels = array();
		foreach ( array( 0, 2, 4 ) as $offset ) {
			$c          = hexdec( (string) substr( $hex, $offset, 2 ) ) / 255;
			$channels[] = $c <= 0.03928 ? $c / 12.92 : pow( ( $c + 0.055 ) / 1.055, 2.4 );
		}

		return 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];
	}

	/**
	 * "Change status to …" bulk actions for managed statuses.
	 *
	 * WooCommerce core already handles any `mark_{status}` action for
	 * registered statuses, on both order screens.
	 *
	 * @param array $actions Bulk actions.
	 * @return array
	 */
	public function add_bulk_actions( $actions ) {
		if ( ! is_array( $actions ) || isset( $actions['untrash'] ) ) {
			return $actions;
		}

		$extra = array();
		foreach ( Settings::statuses() as $status ) {
			// WordPress prints bulk action labels without escaping them.
			$extra[ 'mark_' . $status['slug'] ] = esc_html(
				sprintf(
					/* translators: %s: order status label */
					__( 'Change status to %s', 'status-desk' ),
					$status['label']
				)
			);
		}

		if ( empty( $extra ) ) {
			return $actions;
		}

		// Insert before "Move to Trash" when present, so status changes stay grouped.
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

	/**
	 * Next-status actions for an order.
	 *
	 * @param \WC_Order $order Order.
	 * @return array action key => array( url, name, action )
	 */
	public static function next_actions_for_order( $order ) {
		if ( ! $order || ! is_callable( array( $order, 'get_status' ) ) ) {
			return array();
		}

		$current = $order->get_status();
		$known   = function_exists( 'wc_get_order_statuses' ) ? wc_get_order_statuses() : array();
		$actions = array();

		foreach ( Settings::next_statuses_for( $current ) as $target ) {
			if ( $target === $current || ! isset( $known[ 'wc-' . $target ] ) ) {
				continue;
			}

			$key             = self::ACTION_PREFIX . $target;
			$actions[ $key ] = array(
				'url'    => wp_nonce_url(
					admin_url( 'admin-ajax.php?action=woocommerce_mark_order_status&status=' . rawurlencode( $target ) . '&order_id=' . $order->get_id() ),
					'woocommerce-mark-order-status'
				),
				'name'   => wp_strip_all_tags( (string) $known[ 'wc-' . $target ] ),
				/* translators: %s: order status label */
				'title'  => sprintf( __( 'Change status to %s', 'status-desk' ), wp_strip_all_tags( (string) $known[ 'wc-' . $target ] ) ),
				'action' => $key,
			);
		}

		return $actions;
	}

	/**
	 * Remove our action when core already offers the same target status.
	 *
	 * @param array $existing Existing actions.
	 * @param array $ours     Our actions.
	 * @return array
	 */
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

	/**
	 * Add next-status buttons to the Actions column.
	 *
	 * @param array     $actions Existing actions.
	 * @param \WC_Order $order   Order.
	 * @return array
	 */
	public function add_order_actions( $actions, $order ) {
		if ( ! is_array( $actions ) || ! current_user_can( 'edit_shop_orders' ) ) {
			return $actions;
		}

		return array_merge( $actions, self::dedupe( $actions, self::next_actions_for_order( $order ) ) );
	}

	/**
	 * Add next-status buttons to the order preview modal.
	 *
	 * @param array     $actions Grouped preview actions.
	 * @param \WC_Order $order   Order.
	 * @return array
	 */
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
