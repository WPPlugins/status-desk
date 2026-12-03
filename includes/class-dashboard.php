<?php

namespace StatusDesk;

defined( 'ABSPATH' ) || exit;

class Dashboard {
	const WIDGET = 'status_desk_orders';

	const CORE = array( 'pending', 'on-hold', 'processing' );

	public function init() {
		add_action( 'wp_dashboard_setup', array( $this, 'register' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
	}

	public static function can_see() {
		return current_user_can( 'edit_shop_orders' ) || current_user_can( 'manage_woocommerce' );
	}

	public function register() {
		if ( ! self::can_see() ) {
			return;
		}
		wp_add_dashboard_widget( self::WIDGET, __( 'Orders by status', 'status-desk' ), array( $this, 'render' ) );
	}

	public function enqueue( $hook ) {
		if ( 'index.php' !== $hook || ! self::can_see() ) {
			return;
		}
		wp_register_style( 'status-desk-dashboard', false, array(), STATUS_DESK_VERSION );
		wp_enqueue_style( 'status-desk-dashboard' );
		wp_add_inline_style( 'status-desk-dashboard', '#status_desk_orders mark.order-status{background:#e5e5e5;color:#454545}#status_desk_orders mark.status-processing{background:#c6e1c6;color:#2c4700}#status_desk_orders mark.status-on-hold{background:#f8dda7;color:#573b00}' . str_replace( 'mark.order-status.', '#status_desk_orders mark.order-status.', Orders_List::build_css() ) . '#status_desk_orders .sdesk-dash{margin:0;padding:0;list-style:none}#status_desk_orders .sdesk-dash li{display:flex;align-items:center;justify-content:space-between;gap:12px;margin:0;padding:7px 0;border-bottom:1px solid #f0f0f1}#status_desk_orders .sdesk-dash li:last-child{border-bottom:0}#status_desk_orders .sdesk-dash mark.order-status{display:inline-flex;line-height:2.2em;border-radius:4px;max-width:70%;overflow:hidden;cursor:inherit}#status_desk_orders .sdesk-dash mark.order-status>span{margin:0 .9em;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}#status_desk_orders .sdesk-dash-count{font-size:15px;font-weight:600;min-width:2em;text-align:right;text-decoration:none}#status_desk_orders .sdesk-dash li.is-empty .sdesk-dash-count{color:#8c8f94;font-weight:400}#status_desk_orders .sdesk-dash-foot{margin:10px 0 0;display:flex;flex-wrap:wrap;gap:4px 14px}#status_desk_orders .sdesk-dash-late{margin:10px 0 0;padding:6px 10px;background:#fcf0f1;border-left:4px solid #d63638}#status_desk_orders .sdesk-dash-late .dashicons{color:#d63638;vertical-align:-5px}' );
	}

	public static function rows() {
		$counts = Settings::order_counts();
		$own    = Settings::statuses();
		$names  = function_exists( 'wc_get_order_statuses' ) ? wc_get_order_statuses() : array();
		$rows   = array();
		foreach ( $names as $key => $label ) {
			$slug = Settings::sanitize_order_status_slug( $key );
			if ( isset( $own[ $slug ] ) ) {
				if ( empty( $own[ $slug ]['show_in_admin_list'] ) ) {
					continue;
				}
			} elseif ( ! in_array( $slug, self::CORE, true ) ) {
				continue;
			}
			$rows[] = array(
				'slug'  => $slug,
				'label' => Settings::plain_text( $label ),
				'count' => (int) ( $counts[ $slug ] ?? 0 ),
			);
		}
		return (array) apply_filters( 'status_desk_dashboard_rows', $rows );
	}

	public function render() {
		$rows = self::rows();
		if ( empty( Settings::statuses() ) ) {
			echo '<p>' . esc_html__( 'Add your own order steps, like "Packed" or "Shipped", and see here how many orders wait in each.', 'status-desk' ) . '</p>';
			echo '<p><a class="button button-primary" href="' . esc_url( Admin::url( 'statuses', array( 'action' => 'new' ) ) ) . '">' . esc_html__( 'Add a status', 'status-desk' ) . '</a></p>';
			return;
		}
		echo '<ul class="sdesk-dash">';
		foreach ( $rows as $row ) {
			$slug  = sanitize_key( (string) ( $row['slug'] ?? '' ) );
			$count = (int) ( $row['count'] ?? 0 );
			echo '<li class="' . ( 0 === $count ? 'is-empty' : 'has-orders' ) . '"><mark class="order-status status-' . esc_attr( $slug ) . '"><span>' . esc_html( (string) ( $row['label'] ?? $slug ) ) . '</span></mark>';
			/* translators: 1: number of orders, 2: status label */
			$aria = sprintf( _n( '%1$d order in %2$s', '%1$d orders in %2$s', $count, 'status-desk' ), $count, (string) ( $row['label'] ?? $slug ) );
			echo '<a class="sdesk-dash-count" href="' . esc_url( Admin::orders_url( $slug ) ) . '" aria-label="' . esc_attr( $aria ) . '">' . esc_html( number_format_i18n( $count ) ) . '</a></li>';
		}
		echo '</ul>';
		do_action( 'status_desk_dashboard_widget_end' );
		echo '<p class="sdesk-dash-foot"><a href="' . esc_url( Settings::hpos_enabled() ? admin_url( 'admin.php?page=wc-orders' ) : admin_url( 'edit.php?post_type=shop_order' ) ) . '">' . esc_html__( 'All orders', 'status-desk' ) . '</a>';
		if ( current_user_can( 'manage_woocommerce' ) ) {
			echo '<a href="' . esc_url( Admin::url() ) . '">' . esc_html__( 'Manage statuses', 'status-desk' ) . '</a>';
		}
		echo '</p>';
	}
}
