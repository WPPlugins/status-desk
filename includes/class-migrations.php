<?php

namespace StatusDesk;

defined( 'ABSPATH' ) || exit;

class Migrations {
	const VERSION_OPTION = 'status_desk_db_version';

	const EXTRAS_OPTION = 'status_desk_pro_settings';

	public static function run() {
		$version = (string) get_option( self::VERSION_OPTION, '' );
		if ( '' !== $version && version_compare( $version, '1.1.0', '>=' ) ) {
			return;
		}

		self::move_extras_1_1_0();
		update_option( self::VERSION_OPTION, STATUS_DESK_VERSION, true );
	}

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

		Settings::flush_cache();
		Settings::update( $raw );
	}
}
