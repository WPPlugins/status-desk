<?php
/**
 * Curated Dashicons set for status badges and action buttons.
 *
 * @package StatusDesk
 */

namespace StatusDesk;

defined( 'ABSPATH' ) || exit;

/**
 * Icon catalog.
 */
class Icons {
	/**
	 * Icon key => Dashicons code point.
	 *
	 * @return array
	 */
	public static function all() {
		return array(
			'yes'          => 'f147',
			'yes-alt'      => 'f12a',
			'clock'        => 'f469',
			'calendar-alt' => 'f508',
			'cart'         => 'f174',
			'products'     => 'f312',
			'archive'      => 'f480',
			'clipboard'    => 'f481',
			'admin-tools'  => 'f107',
			'hammer'       => 'f308',
			'printer'      => 'f193',
			'car'          => 'f16b',
			'location'     => 'f230',
			'store'        => 'f513',
			'email'        => 'f465',
			'phone'        => 'f525',
			'money-alt'    => 'f18e',
			'bank'         => 'f16a',
			'lock'         => 'f160',
			'warning'      => 'f534',
			'flag'         => 'f227',
			'star-filled'  => 'f155',
			'heart'        => 'f487',
			'thumbs-up'    => 'f529',
			'visibility'   => 'f177',
			'update'       => 'f463',
			'undo'         => 'f171',
			'dismiss'      => 'f153',
			'tag'          => 'f323',
		);
	}

	/**
	 * Human-readable names (for screen readers and the icon picker).
	 *
	 * @return array
	 */
	public static function labels() {
		return array(
			'yes'          => __( 'Check mark', 'status-desk' ),
			'yes-alt'      => __( 'Check mark in circle', 'status-desk' ),
			'clock'        => __( 'Clock', 'status-desk' ),
			'calendar-alt' => __( 'Calendar', 'status-desk' ),
			'cart'         => __( 'Cart', 'status-desk' ),
			'products'     => __( 'Bag / package', 'status-desk' ),
			'archive'      => __( 'Box', 'status-desk' ),
			'clipboard'    => __( 'Clipboard', 'status-desk' ),
			'admin-tools'  => __( 'Tools', 'status-desk' ),
			'hammer'       => __( 'Hammer', 'status-desk' ),
			'printer'      => __( 'Printer', 'status-desk' ),
			'car'          => __( 'Delivery', 'status-desk' ),
			'location'     => __( 'Location pin', 'status-desk' ),
			'store'        => __( 'Shop / pickup', 'status-desk' ),
			'email'        => __( 'Email', 'status-desk' ),
			'phone'        => __( 'Phone', 'status-desk' ),
			'money-alt'    => __( 'Money', 'status-desk' ),
			'bank'         => __( 'Bank', 'status-desk' ),
			'lock'         => __( 'Lock', 'status-desk' ),
			'warning'      => __( 'Warning', 'status-desk' ),
			'flag'         => __( 'Flag', 'status-desk' ),
			'star-filled'  => __( 'Star', 'status-desk' ),
			'heart'        => __( 'Heart', 'status-desk' ),
			'thumbs-up'    => __( 'Thumbs up', 'status-desk' ),
			'visibility'   => __( 'Eye / review', 'status-desk' ),
			'update'       => __( 'Refresh / in progress', 'status-desk' ),
			'undo'         => __( 'Return', 'status-desk' ),
			'dismiss'      => __( 'Cross', 'status-desk' ),
			'tag'          => __( 'Tag', 'status-desk' ),
		);
	}

	/**
	 * Whether a key is a known icon.
	 *
	 * @param string $key Icon key.
	 * @return bool
	 */
	public static function exists( $key ) {
		return '' !== $key && array_key_exists( (string) $key, self::all() );
	}

	/**
	 * CSS content value for an icon key.
	 *
	 * @param string $key Icon key.
	 * @return string Empty when unknown.
	 */
	public static function css_content( $key ) {
		$all = self::all();
		return isset( $all[ $key ] ) ? '"\\' . $all[ $key ] . '"' : '';
	}
}
