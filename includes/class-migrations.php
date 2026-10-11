<?php
/**
 * One-time data upgrades between plugin versions.
 *
 * @package StatusDesk
 */

namespace StatusDesk;

defined( 'ABSPATH' ) || exit;

/**
 * Migrations.
 */
class Migrations {
	/**
	 * Option that stores the data version.
	 */
	const VERSION_OPTION = 'status_desk_db_version';

	/**
	 * Option where 1.0.x settings that are not part of this plugin any more are kept.
	 *
	 * Status Desk 1.0.x stored a few extra settings (team notes, customer
	 * messages, admin emails, built-in status buttons, payment method defaults,
	 * history switch) next to the statuses. From 1.1.0 they belong to the Pro
	 * add-on. They are moved here unchanged, so nothing a shop configured is
	 * lost; the add-on reads them from this option.
	 */
	const EXTRAS_OPTION = 'status_desk_pro_settings';

	/**
	 * Run pending migrations.
	 *
	 * @return void
	 */
	public static function run() {
		$version = (string) get_option( self::VERSION_OPTION, '' );
		if ( '' !== $version && version_compare( $version, '1.1.0', '>=' ) ) {
			return;
		}

		self::move_extras_1_1_0();
		update_option( self::VERSION_OPTION, STATUS_DESK_VERSION, true );
	}

	/**
	 * 1.1.0: move settings that are no longer used by this plugin to their own option.
	 *
	 * @return void
	 */
	private static function move_extras_1_1_0() {
		$raw = get_option( STATUS_DESK_OPTION, null );
		if ( ! is_array( $raw ) ) {
			return;
		}

		$extras = array(
			'statuses' => array(),
		);
		$found  = false;

		foreach ( array( 'core', 'gateway_defaults' ) as $key ) {
			if ( ! empty( $raw[ $key ] ) && is_array( $raw[ $key ] ) ) {
				$extras[ $key ] = $raw[ $key ];
				$found          = true;
			}
		}
		if ( array_key_exists( 'history_enabled', $raw ) ) {
			$extras['history_enabled'] = empty( $raw['history_enabled'] ) ? 0 : 1;
			$found                     = true;
		}

		if ( ! empty( $raw['statuses'] ) && is_array( $raw['statuses'] ) ) {
			foreach ( $raw['statuses'] as $slug => $row ) {
				if ( ! is_array( $row ) ) {
					continue;
				}
				$keep = array();
				foreach ( array( 'admin_note', 'customer_note', 'email_admin' ) as $key ) {
					if ( isset( $row[ $key ] ) && '' !== $row[ $key ] && 0 !== $row[ $key ] ) {
						$keep[ $key ] = $row[ $key ];
					}
				}
				if ( ! empty( $keep ) ) {
					$extras['statuses'][ (string) $slug ] = $keep;
					$found                                = true;
				}
			}
		}

		if ( $found && false === get_option( self::EXTRAS_OPTION, false ) ) {
			add_option( self::EXTRAS_OPTION, $extras, '', true );
		}

		// Store the statuses without the moved keys.
		Settings::flush_cache();
		Settings::update( $raw );
	}
}
