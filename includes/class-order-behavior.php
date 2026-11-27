<?php

namespace StatusDesk;

defined( 'ABSPATH' ) || exit;

class Order_Behavior {
	public function init() {
		add_filter( 'wc_order_is_editable', array( $this, 'filter_is_editable' ), 20, 2 );
		add_filter( 'woocommerce_valid_order_statuses_for_payment', array( $this, 'filter_valid_for_payment' ), 20, 2 );
		add_filter( 'woocommerce_valid_order_statuses_for_payment_complete', array( $this, 'filter_valid_for_payment' ), 20, 2 );
		add_action( 'init', array( $this, 'hook_paid_side_effects' ), 20 );
	}

	public function filter_is_editable( $editable, $order = null ) {
		if ( $editable || ! $order || ! is_callable( array( $order, 'get_status' ) ) ) {
			return $editable;
		}

		$status = Settings::status( $order->get_status() );

		return ( null !== $status && ! empty( $status['is_editable'] ) ) ? true : $editable;
	}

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

	public function filter_valid_for_payment( $statuses, $order = null ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter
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
