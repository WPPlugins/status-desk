<?php

namespace StatusDesk;

defined( 'ABSPATH' ) || exit;

class Settings {
	const MAX_SLUG_LENGTH = 17;

	const MAX_NOTE_LENGTH = 1000;

	const MAX_LABEL_LENGTH = 100;

	const MAX_NEXT = 5;

	private static $cache = null;

	private static $revision = 0;

	public static function defaults() {
		return array(
			'statuses'            => array(),
			'delete_on_remove'    => 0,
			'customer_email_once' => 1,
		);
	}

	public static function status_defaults() {
		return array(
			'slug'               => '',
			'label'              => '',
			'position_after'     => 'processing',
			'is_paid'            => 0,
			'show_in_admin_list' => 1,
			'color'              => '',
			'icon'               => '',
			'next_statuses'      => array(),
			'is_editable'        => 0,
			'needs_payment'      => 0,
			'in_reports'         => 1,
			'email_customer'     => 0,
			'fallback'           => '',
		);
	}

	public static function get() {
		if ( null !== self::$cache ) {
			return self::$cache;
		}

		$settings = get_option( STATUS_DESK_OPTION, array() );
		if ( ! is_array( $settings ) ) {
			$settings = array();
		}

		self::$cache = self::sanitize( $settings );

		return self::$cache;
	}

	public static function update( array $settings ) {
		$clean = self::sanitize( $settings );
		update_option( STATUS_DESK_OPTION, $clean, true );
		self::$cache = $clean;
		++self::$revision;
	}

	public static function flush_cache() {
		self::$cache = null;
		++self::$revision;
	}

	public static function revision() {
		return self::$revision;
	}

	public static function sanitize( array $settings ) {
		$clean = self::defaults();

		if ( ! empty( $settings['statuses'] ) && is_array( $settings['statuses'] ) ) {
			foreach ( $settings['statuses'] as $status ) {
				if ( ! is_array( $status ) ) {
					continue;
				}
				$status = self::sanitize_status( $status );
				if ( '' === $status['slug'] || self::is_protected_slug( $status['slug'] ) ) {
					continue;
				}
				$clean['statuses'][ $status['slug'] ] = $status;
			}
		}

		$clean['delete_on_remove']    = empty( $settings['delete_on_remove'] ) ? 0 : 1;
		$clean['customer_email_once'] = array_key_exists( 'customer_email_once', $settings ) && empty( $settings['customer_email_once'] ) ? 0 : 1;

		return $clean;
	}

	public static function sanitize_status( array $status ) {
		$label = self::sanitize_label( $status['label'] ?? '' );
		$slug  = isset( $status['slug'] ) && is_scalar( $status['slug'] ) ? self::sanitize_slug( $status['slug'] ) : '';

		if ( '' === $label && '' !== $slug ) {
			$label = ucwords( str_replace( array( '-', '_' ), ' ', $slug ) );
		}

		if ( '' === $slug && '' !== $label ) {
			$slug = self::sanitize_slug( $label );
		}

		$icon  = isset( $status['icon'] ) ? sanitize_key( (string) $status['icon'] ) : '';
		$color = isset( $status['color'] ) ? self::sanitize_color( $status['color'] ) : '';

		$clean = array(
			'slug'               => $slug,
			'label'              => '' !== $label ? $label : $slug,
			'position_after'     => self::sanitize_order_status_slug( $status['position_after'] ?? 'processing' ),
			'is_paid'            => empty( $status['is_paid'] ) ? 0 : 1,
			'show_in_admin_list' => array_key_exists( 'show_in_admin_list', $status ) ? ( empty( $status['show_in_admin_list'] ) ? 0 : 1 ) : 1,
			'color'              => $color,
			'icon'               => Icons::exists( $icon ) ? $icon : '',
			'next_statuses'      => self::sanitize_next_statuses( $status['next_statuses'] ?? array(), $slug ),
			'is_editable'        => empty( $status['is_editable'] ) ? 0 : 1,
			'needs_payment'      => empty( $status['needs_payment'] ) ? 0 : 1,
			'in_reports'         => array_key_exists( 'in_reports', $status ) ? ( empty( $status['in_reports'] ) ? 0 : 1 ) : 1,
			'email_customer'     => empty( $status['email_customer'] ) ? 0 : 1,
			'fallback'           => isset( $status['fallback'] ) && is_scalar( $status['fallback'] ) && in_array( (string) $status['fallback'], Pause::TARGETS, true ) ? (string) $status['fallback'] : '',
		);
		if ( $clean['is_paid'] && ! in_array( $clean['fallback'], array( '', 'processing', 'completed' ), true ) ) {
			$clean['fallback'] = '';
		}

		$filtered = apply_filters( 'status_desk_sanitize_status', $clean, $status );
		if ( ! is_array( $filtered ) ) {
			return $clean;
		}

		$merged = array_merge( $clean, array_intersect_key( $filtered, $clean ) );
		if ( $merged['label'] !== $clean['label'] ) {
			$merged['label'] = self::sanitize_label( $merged['label'] );
			if ( '' === $merged['label'] ) {
				$merged['label'] = $clean['label'];
			}
		}

		return $merged;
	}

	public static function sanitize_label( $label ) {
		$label = self::plain_text( $label );
		return function_exists( 'mb_substr' ) ? mb_substr( $label, 0, self::MAX_LABEL_LENGTH ) : (string) substr( $label, 0, self::MAX_LABEL_LENGTH );
	}

	public static function sanitize_note( $note ) {
		$note = self::plain_text( $note, true );
		if ( function_exists( 'mb_substr' ) ) {
			return mb_substr( $note, 0, self::MAX_NOTE_LENGTH );
		}
		return (string) substr( $note, 0, self::MAX_NOTE_LENGTH );
	}

	public static function plain_text( $value, $multiline = false ) {
		if ( ! is_scalar( $value ) ) {
			return '';
		}
		$text = (string) $value;
		for ( $i = 0; $i < 10; $i++ ) {
			$plain = $text;
			for ( $j = 0; $j < 10; $j++ ) {
				$decoded = html_entity_decode( $plain, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
				if ( $decoded === $plain ) {
					break;
				}
				$plain = $decoded;
			}
			$clean = $multiline ? sanitize_textarea_field( $plain ) : sanitize_text_field( $plain );
			$clean = (string) preg_replace( '/&lt;(?=[a-z!\/?])/i', '', $clean );
			if ( $clean === $text ) {
				return $clean;
			}
			$text = $clean;
		}
		return '';
	}

	public static function sanitize_color( $color ) {
		$color = strtolower( trim( (string) $color ) );
		if ( preg_match( '/^#([a-f0-9]{3}){1,2}$/', $color ) ) {
			return $color;
		}
		return '';
	}

	public static function sanitize_next_statuses( $next, $exclude = '' ) {
		if ( is_string( $next ) ) {
			$next = '' === $next ? array() : explode( ',', $next );
		}
		if ( ! is_array( $next ) ) {
			return array();
		}

		$clean = array();
		foreach ( $next as $slug ) {
			if ( ! is_scalar( $slug ) || '' === trim( (string) $slug ) ) {
				continue;
			}
			$slug = self::sanitize_order_status_slug( $slug );
			if ( '' === $slug || $slug === $exclude || in_array( $slug, array( 'checkout-draft' ), true ) ) {
				continue;
			}
			$clean[] = $slug;
		}

		return array_slice( array_values( array_unique( $clean ) ), 0, self::MAX_NEXT );
	}

	public static function sanitize_slug( $slug ) {
		$slug = strtolower( remove_accents( sanitize_text_field( (string) $slug ) ) );
		$slug = (string) preg_replace( '/^wc-/', '', $slug );
		$slug = (string) preg_replace( '/[^a-z0-9\-_]+/', '-', $slug );
		$slug = trim( (string) preg_replace( '/\-+/', '-', $slug ), '-_' );

		return trim( (string) substr( $slug, 0, self::MAX_SLUG_LENGTH ), '-_' );
	}

	public static function sanitize_order_status_slug( $slug ) {
		$slug = strtolower( sanitize_text_field( (string) $slug ) );
		$slug = (string) preg_replace( '/^wc-/', '', $slug );
		$slug = (string) preg_replace( '/[^a-z0-9\-_]+/', '-', $slug );
		$slug = trim( (string) preg_replace( '/\-+/', '-', $slug ), '-' );

		return '' !== $slug ? (string) substr( $slug, 0, self::MAX_SLUG_LENGTH ) : 'processing';
	}

	public static function protected_slugs() {
		return array(
			'pending',
			'processing',
			'on-hold',
			'completed',
			'cancelled',
			'refunded',
			'failed',
			'checkout-draft',
			'trash',
			'draft',
			'auto-draft',
		);
	}

	public static function workflow_core_slugs() {
		return array( 'pending', 'processing', 'on-hold', 'completed', 'cancelled', 'refunded', 'failed' );
	}

	public static function is_protected_slug( $slug ) {
		return in_array( self::sanitize_order_status_slug( $slug ), self::protected_slugs(), true );
	}

	public static function statuses() {
		$settings = self::get();

		return is_array( $settings['statuses'] ) ? $settings['statuses'] : array();
	}

	public static function status( $slug ) {
		$slug     = self::sanitize_order_status_slug( $slug );
		$statuses = self::statuses();

		return isset( $statuses[ $slug ] ) ? $statuses[ $slug ] : null;
	}

	public static function new_order_statuses() {
		$slugs = array();
		foreach ( self::statuses() as $status ) {
			if ( ! empty( $status['needs_payment'] ) && empty( $status['is_paid'] ) ) {
				continue;
			}
			$slugs[] = $status['slug'];
		}
		return $slugs;
	}

	public static function next_statuses_for( $slug ) {
		$slug   = self::sanitize_order_status_slug( $slug );
		$status = self::status( $slug );
		$next   = null !== $status ? $status['next_statuses'] : array();

		$next = apply_filters( 'status_desk_next_statuses', $next, $slug, null !== $status );

		return self::sanitize_next_statuses( is_array( $next ) ? $next : array(), $slug );
	}

	public static function flag( $key ) {
		$settings = self::get();
		return $settings[ $key ] ?? null;
	}

	public static function update_general( array $values ) {
		$settings = self::get();
		foreach ( array( 'delete_on_remove', 'customer_email_once' ) as $key ) {
			if ( array_key_exists( $key, $values ) ) {
				$settings[ $key ] = $values[ $key ];
			}
		}
		self::update( $settings );
	}

	public static function create_status( array $status ) {
		$raw      = $status;
		$status   = self::sanitize_status( $status );
		$errors   = self::validate_status( $status );
		$settings = self::get();

		if ( isset( $settings['statuses'][ $status['slug'] ] ) && ! isset( $errors['slug'] ) ) {
			$errors['slug'] = sprintf(
				/* translators: 1: slug, 2: status label */
				__( 'The slug "%1$s" is already used by the status "%2$s". Choose another slug.', 'status-desk' ),
				$status['slug'],
				$settings['statuses'][ $status['slug'] ]['label']
			);
		}

		if ( self::would_create_position_cycle( $status['slug'], $status['position_after'], $settings['statuses'] ) && ! isset( $errors['position_after'] ) ) {
			$errors['position_after'] = __( 'This position would create a circular status order. Choose a status that is not shown after this one.', 'status-desk' );
		}

		if ( ! empty( $errors ) ) {
			return array(
				'success' => false,
				'errors'  => $errors,
			);
		}

		$settings['statuses'][ $status['slug'] ] = $status;
		self::update( $settings );

		do_action( 'status_desk_status_saved', $status['slug'], $status, $raw );

		return array(
			'success' => true,
			'status'  => $status,
		);
	}

	public static function update_status( $slug, array $status ) {
		$slug     = self::sanitize_slug( $slug );
		$settings = self::get();
		if ( '' === $slug || ! isset( $settings['statuses'][ $slug ] ) ) {
			return array(
				'success' => false,
				'errors'  => array( __( 'Managed status was not found.', 'status-desk' ) ),
			);
		}

		$status['slug'] = $slug;
		$raw            = $status;
		$status         = self::sanitize_status( $status );
		$errors         = self::validate_status( $status );

		if ( self::would_create_position_cycle( $slug, $status['position_after'], $settings['statuses'] ) && ! isset( $errors['position_after'] ) ) {
			$errors['position_after'] = __( 'This position would create a circular status order. Choose a status that is not shown after this one.', 'status-desk' );
		}

		if ( ! empty( $errors ) ) {
			return array(
				'success' => false,
				'errors'  => $errors,
			);
		}

		$settings['statuses'][ $slug ] = $status;
		self::update( $settings );

		do_action( 'status_desk_status_saved', $slug, $status, $raw );

		return array(
			'success' => true,
			'status'  => $status,
		);
	}

	private static function validate_status( array $status ) {
		$errors = array();

		if ( '' === $status['label'] ) {
			$errors['label'] = __( 'Enter a label for the status.', 'status-desk' );
		}

		if ( '' === $status['slug'] ) {
			$errors['slug'] = __( 'Enter a slug for the status.', 'status-desk' );
		} elseif ( self::is_protected_slug( $status['slug'] ) ) {
			$errors['slug'] = __( 'This slug belongs to a built-in WooCommerce status. Choose another slug.', 'status-desk' );
		}

		if ( $status['slug'] === $status['position_after'] ) {
			$errors['position_after'] = __( 'A status cannot be shown after itself.', 'status-desk' );
		}

		return $errors;
	}

	public static function would_create_position_cycle( $slug, $position_after, array $statuses ) {
		$slug           = self::sanitize_slug( $slug );
		$position_after = self::sanitize_order_status_slug( $position_after );
		$visited        = array();

		while ( isset( $statuses[ $position_after ] ) ) {
			if ( $position_after === $slug ) {
				return true;
			}

			if ( isset( $visited[ $position_after ] ) ) {
				return true;
			}

			$visited[ $position_after ] = true;
			$position_after             = self::sanitize_order_status_slug( $statuses[ $position_after ]['position_after'] ?? 'processing' );
		}

		return false;
	}

	public static function delete_status( $slug ) {
		$slug     = self::sanitize_slug( $slug );
		$settings = self::get();

		if ( ! isset( $settings['statuses'][ $slug ] ) ) {
			return array(
				'success' => false,
				'errors'  => array( __( 'Managed status was not found.', 'status-desk' ) ),
			);
		}

		$order_count = self::count_orders_with_status( $slug );
		$trash_count = self::count_trashed_orders_with_status( $slug );
		if ( $order_count > 0 || $trash_count > 0 ) {
			$errors = array();
			if ( $order_count > 0 ) {
				$errors[] = sprintf(
					/* translators: %d: order count */
					_n( '%d order currently uses this status. Reassign it before deleting the status.', '%d orders currently use this status. Reassign them before deleting the status.', $order_count, 'status-desk' ),
					$order_count
				);
			}
			if ( $trash_count > 0 ) {
				$errors[] = sprintf(
					/* translators: %d: order count */
					_n( '%d order in the Trash had this status. Delete it permanently, or restore and reassign it first.', '%d orders in the Trash had this status. Delete them permanently, or restore and reassign them first.', $trash_count, 'status-desk' ),
					$trash_count
				);
			}

			return array(
				'success'     => false,
				'order_count' => $order_count,
				'trash_count' => $trash_count,
				'errors'      => $errors,
			);
		}

		$replacement_parent = self::sanitize_order_status_slug( $settings['statuses'][ $slug ]['position_after'] ?? 'processing' );
		$repositioned_count = 0;
		foreach ( $settings['statuses'] as $dependent_slug => $dependent_status ) {
			if ( $dependent_slug === $slug ) {
				continue;
			}

			if ( in_array( $slug, $dependent_status['next_statuses'] ?? array(), true ) ) {
				$settings['statuses'][ $dependent_slug ]['next_statuses'] = array_values( array_diff( $dependent_status['next_statuses'], array( $slug ) ) );
			}

			if ( self::sanitize_order_status_slug( $dependent_status['position_after'] ?? '' ) !== $slug ) {
				continue;
			}

			$settings['statuses'][ $dependent_slug ]['position_after'] = $replacement_parent;
			++$repositioned_count;
		}

		unset( $settings['statuses'][ $slug ] );
		self::update( $settings );

		do_action( 'status_desk_status_deleted', $slug );

		return array(
			'success'            => true,
			'order_count'        => 0,
			'repositioned_count' => $repositioned_count,
		);
	}

	public static function count_orders_with_status( $slug ) {
		$slug = self::sanitize_order_status_slug( $slug );

		if ( ! function_exists( 'wc_get_orders' ) ) {
			return 0;
		}

		if ( self::hpos_enabled() ) {
			return self::count_query(
				array(
					'status' => array( 'wc-' . $slug ),
				)
			);
		}

		global $wpdb;
		$count = $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'shop_order' AND post_status = %s",
				'wc-' . $slug
			)
		);

		return absint( $count );
	}

	public static function order_counts() {
		$counts = array();
		if ( class_exists( '\Automattic\WooCommerce\Utilities\OrderUtil' ) && method_exists( '\Automattic\WooCommerce\Utilities\OrderUtil', 'get_count_for_type' ) ) { // @phpstan-ignore function.alreadyNarrowedType (get_count_for_type() needs WooCommerce 8.7+.)
			foreach ( (array) \Automattic\WooCommerce\Utilities\OrderUtil::get_count_for_type( 'shop_order' ) as $status => $count ) {
				$counts[ preg_replace( '/^wc-/', '', (string) $status ) ] = absint( $count );
			}
			return $counts;
		}
		foreach ( self::statuses() as $slug => $status ) {
			$counts[ $slug ] = self::count_orders_with_status( $slug );
		}
		return $counts;
	}

	public static function hpos_enabled() {
		return class_exists( '\Automattic\WooCommerce\Utilities\OrderUtil' ) && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
	}

	public static function count_trashed_orders_with_status( $slug ) {
		return self::trashed_order_total( $slug );
	}

	public static function trashed_order_ids_with_status( $slug, $limit = 100 ) {
		$result = self::trashed_query( $slug, min( 500, max( 1, (int) $limit ) ) );
		return $result['ids'];
	}

	private static function trashed_order_total( $slug ) {
		$result = self::trashed_query( $slug, 1 );
		return $result['total'];
	}

	private static function trashed_query( $slug, $limit ) {
		$slug  = self::sanitize_order_status_slug( $slug );
		$empty = array(
			'ids'   => array(),
			'total' => 0,
		);

		if ( ! function_exists( 'wc_get_orders' ) ) {
			return $empty;
		}

		if ( self::hpos_enabled() ) {
			$query = wc_get_orders(
				array(
					'type'       => 'shop_order',
					'status'     => array( 'trash' ),
					'limit'      => $limit,
					'paginate'   => true,
					'return'     => 'ids',
					'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
						array(
							'key'   => '_wp_trash_meta_status',
							'value' => 'wc-' . $slug,
						),
					),
				)
			);

			return array(
				'ids'   => is_object( $query ) ? array_map( 'absint', (array) $query->orders ) : array(),
				'total' => is_object( $query ) ? absint( $query->total ) : 0,
			);
		}

		$query = new \WP_Query(
			array(
				'post_type'              => 'shop_order',
				'post_status'            => 'trash',
				'posts_per_page'         => $limit,
				'fields'                 => 'ids',
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
				'meta_key'               => '_wp_trash_meta_status', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value'             => 'wc-' . $slug, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			)
		);

		$ids = array();
		foreach ( (array) $query->posts as $post ) {
			$ids[] = absint( is_object( $post ) ? $post->ID : $post );
		}

		return array(
			'ids'   => $ids,
			'total' => absint( $query->found_posts ),
		);
	}

	private static function count_query( array $args ) {
		$query = wc_get_orders(
			array_merge(
				array(
					'type'     => 'shop_order',
					'limit'    => 1,
					'paginate' => true,
					'return'   => 'ids',
				),
				$args
			)
		);

		if ( is_object( $query ) && isset( $query->total ) ) {
			return absint( $query->total );
		}

		if ( is_array( $query ) ) {
			return count( $query );
		}

		return 0;
	}
}
