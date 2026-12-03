<?php

namespace StatusDesk;

defined( 'ABSPATH' ) || exit;

class Reorder {
	const ACTION = 'status_desk_save_order';

	public function init() {
		add_action( 'admin_post_' . self::ACTION, array( $this, 'handle_save_order' ) );
	}

	public static function sequence() {
		$own   = Settings::statuses();
		$names = function_exists( 'wc_get_order_statuses' ) ? wc_get_order_statuses() : array();
		$rows  = array();
		foreach ( $names as $key => $label ) {
			$slug = Settings::sanitize_order_status_slug( $key );
			if ( '' === $slug || 'checkout-draft' === $slug ) {
				continue;
			}
			$rows[ $slug ] = array(
				'slug'  => $slug,
				'label' => Settings::plain_text( $label ),
				'own'   => isset( $own[ $slug ] ),
			);
		}
		foreach ( $own as $slug => $status ) {
			if ( ! isset( $rows[ $slug ] ) ) {
				$rows[ $slug ] = array(
					'slug'  => $slug,
					'label' => $status['label'],
					'own'   => true,
				);
			}
		}
		return array_values( $rows );
	}

	public static function positions_for( array $order ) {
		$sequence = self::sequence();
		$own      = Settings::statuses();
		$expected = wp_list_pluck( $sequence, 'slug' );
		$order    = array_values( array_unique( array_map( array( Settings::class, 'sanitize_order_status_slug' ), $order ) ) );
		sort( $expected );
		$check = $order;
		sort( $check );
		if ( $check !== $expected || empty( $order ) || isset( $own[ $order[0] ] ) ) {
			return null;
		}
		$core_now = array_values(
			array_filter(
				wp_list_pluck( $sequence, 'slug' ),
				static function ( $slug ) use ( $own ) {
					return ! isset( $own[ $slug ] );
				}
			)
		);
		$core_new = array_values(
			array_filter(
				$order,
				static function ( $slug ) use ( $own ) {
					return ! isset( $own[ $slug ] );
				}
			)
		);
		if ( $core_now !== $core_new ) {
			return null;
		}
		$positions = array();
		foreach ( $order as $i => $slug ) {
			if ( isset( $own[ $slug ] ) ) {
				$positions[ $slug ] = $order[ $i - 1 ];
			}
		}
		return $positions;
	}

	public static function save( array $order ) {
		$positions = self::positions_for( $order );
		if ( null === $positions ) {
			return false;
		}
		$current = wp_list_pluck( self::sequence(), 'slug' );
		$before  = array();
		foreach ( $current as $i => $slug ) {
			$before[ $slug ] = $i > 0 ? $current[ $i - 1 ] : '';
		}
		$settings = Settings::get();
		$changed  = 0;
		foreach ( $positions as $slug => $after ) {
			if ( ( $before[ $slug ] ?? '' ) !== $after && $settings['statuses'][ $slug ]['position_after'] !== $after ) {
				$settings['statuses'][ $slug ]['position_after'] = $after;
				++$changed;
			}
		}
		if ( $changed > 0 ) {
			Settings::update( $settings );
			do_action( 'status_desk_order_changed', $positions );
		}
		return $changed;
	}

	public function handle_save_order() {
		check_admin_referer( self::ACTION );
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You do not have permission to manage order statuses.', 'status-desk' ), 403 );
		}
		$order = isset( $_POST['order'] ) && is_array( $_POST['order'] ) ? array_map( 'sanitize_key', array_filter( wp_unslash( $_POST['order'] ), 'is_scalar' ) ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$saved = self::save( $order );
		if ( false === $saved ) {
			Admin::flash( __( 'The order could not be saved because the statuses changed in the meantime. Arrange them again.', 'status-desk' ), 'error' );
			wp_safe_redirect( Admin::url( 'statuses', array( 'action' => 'order' ) ) );
			exit;
		}
		Admin::flash( 0 === $saved ? __( 'The order is unchanged.', 'status-desk' ) : __( 'New order of the statuses saved. Lists, filters and the status dropdown use it now.', 'status-desk' ) );
		wp_safe_redirect( Admin::url( 'statuses' ) );
		exit;
	}

	public static function render() {
		$sequence = self::sequence();
		echo '<p class="sdesk-back"><a href="' . esc_url( Admin::url( 'statuses' ) ) . '">&larr; ' . esc_html__( 'Back to statuses', 'status-desk' ) . '</a></p>';
		echo '<h2>' . esc_html__( 'Order of the statuses', 'status-desk' ) . '</h2>';
		echo '<p class="sdesk-intro">' . esc_html__( 'Drag your statuses to where they belong in the order process, or use the arrows. WooCommerce\'s own statuses stay where they are. The order is used in the orders list, its filters and the status dropdown.', 'status-desk' ) . ' ' . esc_html__( 'Statuses set to "Automatic" under "If Status Desk is turned off" take the standard status their new place gives them.', 'status-desk' ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="sdesk-card sdesk-reorder-form">';
		wp_nonce_field( self::ACTION );
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '" />';
		echo '<ol class="sdesk-reorder" aria-describedby="sdesk-reorder-help">';
		foreach ( $sequence as $row ) {
			$slug = $row['slug'];
			if ( $row['own'] ) {
				echo '<li class="sdesk-reorder-item is-own" data-slug="' . esc_attr( $slug ) . '" data-label="' . esc_attr( $row['label'] ) . '">';
				echo '<span class="sdesk-reorder-handle dashicons dashicons-move" aria-hidden="true" title="' . esc_attr__( 'Drag to move', 'status-desk' ) . '"></span>';
				echo '<mark class="order-status status-' . esc_attr( $slug ) . '"><span>' . esc_html( $row['label'] ) . '</span></mark>';
				echo '<span class="sdesk-reorder-moves">';
				/* translators: %s: status label */
				echo '<button type="button" class="button button-small sdesk-move-up" aria-label="' . esc_attr( sprintf( __( 'Move %s up', 'status-desk' ), $row['label'] ) ) . '"><span class="dashicons dashicons-arrow-up-alt2" aria-hidden="true"></span></button>';
				/* translators: %s: status label */
				echo '<button type="button" class="button button-small sdesk-move-down" aria-label="' . esc_attr( sprintf( __( 'Move %s down', 'status-desk' ), $row['label'] ) ) . '"><span class="dashicons dashicons-arrow-down-alt2" aria-hidden="true"></span></button>';
				echo '</span>';
			} else {
				echo '<li class="sdesk-reorder-item is-core" data-slug="' . esc_attr( $slug ) . '" data-label="' . esc_attr( $row['label'] ) . '">';
				echo '<span class="sdesk-reorder-lock dashicons dashicons-lock" aria-hidden="true"></span>';
				echo '<span class="sdesk-reorder-core">' . esc_html( $row['label'] ) . '</span>';
				echo '<span class="sdesk-reorder-tag">' . esc_html__( 'WooCommerce', 'status-desk' ) . '</span>';
			}
			echo '<input type="hidden" name="order[]" value="' . esc_attr( $slug ) . '" /></li>';
		}
		echo '</ol>';
		echo '<p id="sdesk-reorder-help" class="description">' . esc_html__( 'Your statuses cannot go above the first WooCommerce status.', 'status-desk' ) . '</p>';
		echo '<p class="screen-reader-text" aria-live="polite" id="sdesk-reorder-live"></p>';
		echo '<p class="submit"><button type="submit" class="button button-primary">' . esc_html__( 'Save order', 'status-desk' ) . '</button> <a href="' . esc_url( Admin::url( 'statuses' ) ) . '">' . esc_html__( 'Cancel', 'status-desk' ) . '</a></p>';
		echo '</form>';
	}
}
