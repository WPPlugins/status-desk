<?php

namespace StatusDesk;

defined( 'ABSPATH' ) || exit;

class Importer {
	const OTHER_PLUGINS = array( 'partially-paid', 'pending-deposit', 'scheduled-payment', 'pre-ordered' );

	public static function belongs_elsewhere( $slug ) {
		$slugs = (array) apply_filters( 'status_desk_statuses_of_other_plugins', self::OTHER_PLUGINS );
		return in_array( $slug, array_map( 'strval', $slugs ), true );
	}
	public static function external_statuses() {
		if ( ! function_exists( 'wc_get_order_statuses' ) ) {
			return array();
		}

		$managed  = Settings::statuses();
		$paid     = function_exists( 'wc_get_is_paid_statuses' ) ? (array) wc_get_is_paid_statuses() : array();
		$excluded = (array) get_option( 'woocommerce_excluded_report_order_statuses', array( 'pending', 'failed', 'cancelled' ) );
		$found    = array();
		$previous = 'processing';

		foreach ( wc_get_order_statuses() as $key => $label ) {
			$slug = Settings::sanitize_order_status_slug( $key );

			if ( ! Settings::is_protected_slug( $slug ) && ! isset( $managed[ $slug ] ) && strlen( $slug ) <= Settings::MAX_SLUG_LENGTH ) {
				$object         = get_post_status_object( 'wc-' . $slug );
				$found[ $slug ] = array(
					'slug'               => $slug,
					'label'              => wp_strip_all_tags( (string) $label ),
					'position_after'     => $previous,
					'is_paid'            => in_array( $slug, $paid, true ) ? 1 : 0,
					'show_in_admin_list' => ( $object && empty( $object->show_in_admin_all_list ) ) ? 0 : 1,
					'in_reports'         => in_array( $slug, $excluded, true ) ? 0 : 1,
					'elsewhere'          => self::belongs_elsewhere( $slug ),
				);
			}

			$previous = $slug;
		}

		return $found;
	}

	public static function import( array $slugs ) {
		$available = self::external_statuses();
		$wanted    = array();
		foreach ( $slugs as $slug ) {
			$slug = Settings::sanitize_order_status_slug( $slug );
			if ( isset( $available[ $slug ] ) ) {
				$wanted[ $slug ] = array_diff_key( $available[ $slug ], array( 'elsewhere' => 1 ) );
			}
		}

		$imported = array();
		$skipped  = array();

		foreach ( $wanted as $slug => $row ) {
			if ( Settings::sanitize_slug( $slug ) !== $slug ) {
				$skipped[ $slug ] = __( 'This slug cannot be stored unchanged, so it is not imported.', 'status-desk' );
				continue;
			}

			$result = Settings::create_status( $row );
			if ( ! empty( $result['success'] ) && $result['status']['slug'] === $slug ) {
				$imported[] = $slug;
			} else {
				$skipped[ $slug ] = implode( ' ', (array) ( $result['errors'] ?? array() ) );
			}
		}

		return array(
			'imported' => $imported,
			'skipped'  => $skipped,
		);
	}
}
