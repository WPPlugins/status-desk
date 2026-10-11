<?php
/**
 * How WooCommerce treats an order while it sits in a managed status.
 *
 * @package StatusDesk
 */

namespace StatusDesk;

defined( 'ABSPATH' ) || exit;

/**
 * Order behavior flags: editable, awaiting payment.
 */
class Order_Behaviour {
	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function init() {
		add_filter( 'wc_order_is_editable', array( $this, 'filter_is_editable' ), 20, 2 );
		add_filter( 'woocommerce_valid_order_statuses_for_payment', array( $this, 'filter_valid_for_payment' ), 20, 2 );
		// A paid order must also be able to leave an "awaiting payment" status.
		add_filter( 'woocommerce_valid_order_statuses_for_payment_complete', array( $this, 'filter_valid_for_payment' ), 20, 2 );
		add_action( 'init', array( $this, 'hook_paid_side_effects' ), 20 );
	}

	/**
	 * Allow editing items/totals of orders in flagged statuses.
	 *
	 * @param bool           $editable Current value.
	 * @param \WC_Order|null $order    Order.
	 * @return bool
	 */
	public function filter_is_editable( $editable, $order = null ) {
		if ( $editable || ! $order || ! is_callable( array( $order, 'get_status' ) ) ) {
			return $editable;
		}

		$status = Settings::status( $order->get_status() );

		return ( null !== $status && ! empty( $status['is_editable'] ) ) ? true : $editable;
	}

	/**
	 * WooCommerce reduces stock, records sales and coupon usage only when an order
	 * enters processing / completed / on-hold. Do the same when a new order goes
	 * straight from pending (or failed) to a managed status, e.g. via a payment
	 * method default. Each function is idempotent (WooCommerce keeps a flag).
	 *
	 * @return void
	 */
	public function hook_paid_side_effects() {
		$targets = Settings::new_order_statuses();
		$sources = array_merge( array( 'pending', 'failed' ), array_diff( array_keys( Settings::statuses() ), $targets ) );
		foreach ( $targets as $slug ) {
			foreach ( $sources as $from ) {
				$hook = 'woocommerce_order_status_' . $from . '_to_' . $slug;
				foreach ( array( 'wc_maybe_reduce_stock_levels', 'wc_update_total_sales_counts', 'wc_update_coupon_usage_counts' ) as $callback ) {
					if ( function_exists( $callback ) && ! has_action( $hook, $callback ) ) {
						add_action( $hook, $callback );
					}
				}
			}
		}
	}

	/**
	 * Let customers pay for orders in flagged statuses (adds the "Pay" button in My Account).
	 *
	 * @param array          $statuses Status slugs without wc-.
	 * @param \WC_Order|null $order    Order.
	 * @return array
	 */
	public function filter_valid_for_payment( $statuses, $order = null ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- signature of the woocommerce_valid_order_statuses_for_payment filter.
		if ( ! is_array( $statuses ) ) {
			return $statuses;
		}

		foreach ( Settings::statuses() as $status ) {
			if ( ! empty( $status['needs_payment'] ) && empty( $status['is_paid'] ) ) {
				$statuses[] = $status['slug'];
			}
		}

		return array_values( array_unique( $statuses ) );
	}
}
