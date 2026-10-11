<?php
/**
 * Adopt order statuses that another plugin (or custom code) registered.
 *
 * Typical use: switching from another custom-status plugin. While the other
 * plugin is still active its statuses are visible to WooCommerce, so they can
 * be copied here; after that the other plugin can be deactivated and existing
 * orders keep a registered status.
 *
 * @package StatusDesk
 */

namespace StatusDesk;

defined( 'ABSPATH' ) || exit;

/**
 * Importer.
 */
class Importer {
	/**
	 * Statuses registered by someone else that are not managed here yet.
	 *
	 * @return array slug => array( label, position_after, is_paid, show_in_admin_list )
	 */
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
					// Keep the shop's current Analytics setting for this status.
					'in_reports'         => in_array( $slug, $excluded, true ) ? 0 : 1,
				);
			}

			$previous = $slug;
		}

		return $found;
	}

	/**
	 * Import the given slugs.
	 *
	 * @param array $slugs Slugs to import (subset of external_statuses()).
	 * @return array { imported: string[], skipped: array slug => message }
	 */
	public static function import( array $slugs ) {
		$available = self::external_statuses();
		$wanted    = array();
		foreach ( $slugs as $slug ) {
			$slug = Settings::sanitize_order_status_slug( $slug );
			if ( isset( $available[ $slug ] ) ) {
				$wanted[ $slug ] = $available[ $slug ];
			}
		}

		$imported = array();
		$skipped  = array();

		// Import in WooCommerce order so a parent is managed before its children.
		foreach ( $wanted as $slug => $row ) {
			// The stored slug must be exactly the original one, otherwise orders would lose their status.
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
