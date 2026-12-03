<?php

namespace StatusDesk;

defined( 'ABSPATH' ) || exit;

class Regional_Translations {
	const LOCALES = array( 'de_AT', 'de_CH' );

	public static function init() {
		add_filter( 'lang_dir_for_domain', array( __CLASS__, 'folder' ), 5, 3 );
		add_filter( 'load_script_translation_file', array( __CLASS__, 'script_file' ), 5, 3 );
	}

	public static function folder( $path, $domain, $locale ) {
		if ( 'status-desk' !== $domain || ! in_array( $locale, self::LOCALES, true ) ) {
			return $path;
		}

		if ( is_string( $path ) && '' !== $path && self::has( $path, $locale ) ) {
			return $path;
		}

		return self::has( self::own(), $locale ) ? self::own() : $path;
	}

	public static function script_file( $file, $handle, $domain ) {
		if ( 'status-desk' !== $domain || ! is_string( $file ) || '' === $file || is_readable( $file ) ) {
			return $file;
		}

		$name = basename( $file );
		if ( 1 !== preg_match( '/^status-desk-(de_AT|de_CH)-[0-9a-f]{32}\.json$/', $name, $match ) ) {
			return $file;
		}

		foreach ( array( $name, 'status-desk-' . $match[1] . '-' . $handle . '.json' ) as $candidate ) {
			if ( is_readable( self::own() . $candidate ) ) {
				return self::own() . $candidate;
			}
		}

		return $file;
	}

	private static function own() {
		return STATUS_DESK_PATH . 'languages/';
	}

	private static function has( $dir, $locale ) {
		$dir = trailingslashit( $dir );

		return is_readable( $dir . 'status-desk-' . $locale . '.mo' ) || is_readable( $dir . 'status-desk-' . $locale . '.l10n.php' );
	}
}
