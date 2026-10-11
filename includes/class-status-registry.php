<?php
/**
 * WooCommerce status registration.
 *
 * @package StatusDesk
 */

namespace StatusDesk;

defined( 'ABSPATH' ) || exit;

/**
 * Registers managed statuses with WordPress and WooCommerce.
 */
class Status_Registry {
	/**
	 * Built status lists for this request, see add_order_statuses().
	 *
	 * @var array
	 */
	private static $memo = array();

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function init() {
		add_action( 'init', array( $this, 'register_statuses' ), 9 );
		add_filter( 'wc_order_statuses', array( $this, 'add_order_statuses' ), 20 );
		add_filter( 'woocommerce_order_is_paid_statuses', array( $this, 'add_paid_statuses' ), 20 );
		add_filter( 'woocommerce_reports_order_statuses', array( $this, 'add_report_statuses' ), 20 );
		add_filter( 'woocommerce_analytics_excluded_order_statuses', array( $this, 'add_analytics_excluded_statuses' ), 20 );
	}

	/**
	 * Arguments for register_post_status(), aligned with WooCommerce core.
	 *
	 * @param array $status Managed status.
	 * @return array
	 */
	public static function post_status_args( array $status ) {
		$label  = sanitize_text_field( (string) ( $status['label'] ?? $status['slug'] ) );
		$show   = ! empty( $status['show_in_admin_list'] );
		$format = self::format_safe( $label ) . ' <span class="count">(%s)</span>';

		$args = array(
			'label'                     => $label,
			'public'                    => false,
			'exclude_from_search'       => false,
			'show_in_admin_all_list'    => $show,
			'show_in_admin_status_list' => $show,
			// Same shape as _n_noop(), built directly: the label is the shop's own text, not a translatable string.
			'label_count'               => array(
				0          => $format,
				1          => $format,
				'singular' => $format,
				'plural'   => $format,
				'context'  => null,
				'domain'   => null,
			),
		);

		/**
		 * Filter the register_post_status() arguments of a managed status.
		 *
		 * @param array $args   Arguments.
		 * @param array $status Managed status.
		 */
		return apply_filters( 'status_desk_register_status_args', $args, $status );
	}

	/**
	 * Escape "%" so an admin-defined label can be embedded in a sprintf() format
	 * (WordPress runs label_count through sprintf; "50% deposit" must not break it).
	 *
	 * @param string $label Label.
	 * @return string
	 */
	public static function format_safe( $label ) {
		return str_replace( '%', '%%', (string) $label );
	}

	/**
	 * Register each managed status with WordPress.
	 *
	 * @return void
	 */
	public function register_statuses() {
		foreach ( Settings::statuses() as $status ) {
			$slug = Settings::sanitize_slug( $status['slug'] ?? '' );
			if ( '' === $slug || Settings::is_protected_slug( $slug ) ) {
				continue;
			}

			register_post_status( 'wc-' . $slug, self::post_status_args( $status ) );
		}
	}

	/**
	 * Add managed statuses to the WooCommerce status list in their configured position.
	 *
	 * @param array $statuses Existing WooCommerce statuses.
	 * @return array
	 */
	public function add_order_statuses( $statuses ) {
		$managed = Settings::statuses();
		if ( empty( $managed ) || ! is_array( $statuses ) ) {
			return $statuses;
		}

		// WooCommerce calls this filter several times per order row: build each distinct list once per request.
		$memo_key = Settings::revision() . '|' . md5( (string) wp_json_encode( $statuses ) );
		if ( isset( self::$memo[ $memo_key ] ) ) {
			return self::$memo[ $memo_key ];
		}
		if ( count( self::$memo ) > 20 ) {
			self::$memo = array();
		}
		self::$memo[ $memo_key ] = $this->order_statuses_with_managed( $statuses, $managed );
		return self::$memo[ $memo_key ];
	}

	/**
	 * Build the ordered status list.
	 *
	 * @param array $statuses Existing WooCommerce statuses.
	 * @param array $managed  Managed statuses.
	 * @return array
	 */
	private function order_statuses_with_managed( array $statuses, array $managed ) {

		$grouped = array();
		foreach ( $managed as $status ) {
			$after                       = Settings::sanitize_order_status_slug( $status['position_after'] ?? 'processing' );
			$grouped[ 'wc-' . $after ][] = $status;
		}

		$managed_keys = array();
		foreach ( $managed as $status ) {
			$managed_keys[ 'wc-' . $status['slug'] ] = true;
		}

		$ordered  = array();
		$inserted = array();
		$append   = function ( $status_key, $label ) use ( &$append, &$ordered, &$inserted, $grouped ) {
			if ( isset( $ordered[ $status_key ] ) ) {
				return;
			}

			$ordered[ $status_key ] = $label;

			if ( empty( $grouped[ $status_key ] ) ) {
				return;
			}

			foreach ( $grouped[ $status_key ] as $custom_status ) {
				$custom_key = 'wc-' . Settings::sanitize_slug( $custom_status['slug'] ?? '' );
				if ( 'wc-' === $custom_key || isset( $inserted[ $custom_key ] ) ) {
					continue;
				}

				$inserted[ $custom_key ] = true;
				$append( $custom_key, sanitize_text_field( (string) ( $custom_status['label'] ?? $custom_key ) ) );
			}
		};

		foreach ( $statuses as $status_key => $label ) {
			// Skip copies of our own statuses registered by someone else; we place them.
			if ( isset( $managed_keys[ $status_key ] ) ) {
				continue;
			}
			$append( $status_key, $label );
		}

		foreach ( $managed as $custom_status ) {
			$custom_key = 'wc-' . Settings::sanitize_slug( $custom_status['slug'] ?? '' );
			if ( 'wc-' === $custom_key || isset( $ordered[ $custom_key ] ) ) {
				continue;
			}

			$ordered[ $custom_key ] = sanitize_text_field( (string) ( $custom_status['label'] ?? $custom_key ) );
		}

		return $ordered;
	}

	/**
	 * Tell WooCommerce which managed statuses count as paid.
	 *
	 * @param array $paid_statuses Existing paid status slugs without wc-.
	 * @return array
	 */
	public function add_paid_statuses( $paid_statuses ) {
		if ( ! is_array( $paid_statuses ) ) {
			$paid_statuses = array();
		}

		foreach ( Settings::statuses() as $status ) {
			if ( ! empty( $status['is_paid'] ) ) {
				$paid_statuses[] = $status['slug'];
			}
		}

		return array_values( array_unique( array_filter( $paid_statuses ) ) );
	}

	/**
	 * Legacy WooCommerce reports: include managed statuses that are flagged for reports.
	 *
	 * @param array|mixed $statuses Status slugs without wc-.
	 * @return array|mixed
	 */
	public function add_report_statuses( $statuses ) {
		if ( ! is_array( $statuses ) ) {
			return $statuses;
		}

		// Some callers pass refund-only lists; leave those untouched.
		if ( array( 'refunded' ) === array_values( $statuses ) ) {
			return $statuses;
		}

		foreach ( Settings::statuses() as $status ) {
			if ( ! empty( $status['in_reports'] ) ) {
				$statuses[] = $status['slug'];
			}
		}

		return array_values( array_unique( $statuses ) );
	}

	/**
	 * WooCommerce Analytics: exclude managed statuses that are not flagged for reports.
	 *
	 * @param array|mixed $excluded Excluded status slugs without wc-.
	 * @return array|mixed
	 */
	public function add_analytics_excluded_statuses( $excluded ) {
		if ( ! is_array( $excluded ) ) {
			return $excluded;
		}

		foreach ( Settings::statuses() as $status ) {
			if ( empty( $status['in_reports'] ) ) {
				$excluded[] = $status['slug'];
			}
		}

		return array_values( array_unique( $excluded ) );
	}
}
