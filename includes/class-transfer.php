<?php

namespace StatusDesk;

defined( 'ABSPATH' ) || exit;

class Transfer {
	const FORMAT = 'status-desk-settings';

	const MAX_BYTES = 1048576;

	const EMAIL_KEYS = array( 'enabled', 'subject', 'heading', 'additional_content', 'email_type' );

	public function init() {
		add_action( 'admin_post_status_desk_export_settings', array( $this, 'handle_export' ) );
		add_action( 'admin_post_status_desk_upload_settings', array( $this, 'handle_upload' ) );
		add_action( 'admin_post_status_desk_apply_settings', array( $this, 'handle_apply' ) );
	}

	public static function pending_key() {
		return 'status_desk_settings_upload_' . get_current_user_id();
	}

	public static function export_data() {
		$emails = array();
		foreach ( Settings::statuses() as $slug => $status ) {
			$saved = get_option( 'woocommerce_' . Emails::key( $slug ) . '_settings', null );
			if ( is_array( $saved ) ) {
				$emails[ $slug ] = self::clean_email( $saved );
			}
		}
		return array(
			'format'   => self::FORMAT,
			'version'  => 1,
			'plugin'   => STATUS_DESK_VERSION,
			'created'  => gmdate( 'c' ),
			'statuses' => array_values( Settings::statuses() ),
			'general'  => array( 'customer_email_once' => (int) Settings::flag( 'customer_email_once' ) ),
			'emails'   => $emails,
			'extra'    => (array) apply_filters( 'status_desk_export_data', array() ),
		);
	}

	public static function clean_email( $raw ) {
		$out = array();
		foreach ( self::EMAIL_KEYS as $key ) {
			if ( ! isset( $raw[ $key ] ) || ! is_scalar( $raw[ $key ] ) ) {
				continue;
			}
			$value = (string) $raw[ $key ];
			if ( 'enabled' === $key ) {
				$value = 'no' === $value ? 'no' : 'yes';
			} elseif ( 'email_type' === $key ) {
				$value = in_array( $value, array( 'plain', 'html', 'multipart' ), true ) ? $value : 'html';
			} elseif ( 'additional_content' === $key ) {
				$value = wp_kses_post( $value );
			} else {
				$value = sanitize_text_field( $value );
			}
			$out[ $key ] = $value;
		}
		return $out;
	}

	public static function parse( $json ) {
		$data = json_decode( (string) $json, true );
		if ( ! is_array( $data ) || ( $data['format'] ?? '' ) !== self::FORMAT || ! isset( $data['statuses'] ) || ! is_array( $data['statuses'] ) ) {
			return null;
		}
		$statuses = array();
		foreach ( $data['statuses'] as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$clean = Settings::sanitize_status( $row );
			if ( '' === $clean['slug'] || Settings::is_protected_slug( $clean['slug'] ) || isset( $statuses[ $clean['slug'] ] ) ) {
				continue;
			}
			$statuses[ $clean['slug'] ] = $clean;
		}
		$known = array_map( array( Settings::class, 'sanitize_order_status_slug' ), array_keys( function_exists( 'wc_get_order_statuses' ) ? wc_get_order_statuses() : array() ) );
		$known = array_merge( $known, array_keys( $statuses ) );
		foreach ( $statuses as $slug => $status ) {
			if ( ! in_array( $status['position_after'], $known, true ) || $status['position_after'] === $slug ) {
				$statuses[ $slug ]['position_after'] = 'processing';
			}
		}
		$emails = array();
		foreach ( (array) ( $data['emails'] ?? array() ) as $slug => $raw ) {
			$slug = Settings::sanitize_slug( (string) $slug );
			if ( isset( $statuses[ $slug ] ) && is_array( $raw ) ) {
				$emails[ $slug ] = self::clean_email( $raw );
			}
		}
		$general = (array) ( $data['general'] ?? array() );
		return array(
			'statuses' => $statuses,
			'emails'   => $emails,
			'general'  => array( 'customer_email_once' => empty( $general['customer_email_once'] ) ? 0 : 1 ),
			'extra'    => is_array( $data['extra'] ?? null ) ? $data['extra'] : array(),
			'plugin'   => isset( $data['plugin'] ) && is_scalar( $data['plugin'] ) ? sanitize_text_field( (string) $data['plugin'] ) : '',
		);
	}

	public static function taken_elsewhere( $slug ) {
		$own = Settings::statuses();
		if ( isset( $own[ $slug ] ) || ! function_exists( 'wc_get_order_statuses' ) ) {
			return false;
		}
		return isset( wc_get_order_statuses()[ 'wc-' . $slug ] );
	}

	public static function plan( array $parsed ) {
		$own  = Settings::statuses();
		$plan = array();
		foreach ( $parsed['statuses'] as $slug => $status ) {
			if ( self::taken_elsewhere( $slug ) ) {
				$state = 'taken';
			} elseif ( ! isset( $own[ $slug ] ) ) {
				$state = 'new';
			} else {
				$state = Settings::sanitize_status( $own[ $slug ] ) === $status ? 'same' : 'changed';
			}
			$plan[ $slug ] = $state;
		}
		return $plan;
	}

	public static function can_follow( $slug, $after ) {
		$own  = Settings::statuses();
		$seen = array();
		while ( isset( $own[ $after ] ) && ! isset( $seen[ $after ] ) ) {
			if ( $after === $slug ) {
				return false;
			}
			$seen[ $after ] = true;
			$after          = $own[ $after ]['position_after'];
		}
		return $after !== $slug && ! isset( $seen[ $after ] );
	}

	public static function apply( array $parsed, $update_existing, $take_general ) {
		$plan   = self::plan( $parsed );
		$result = array(
			'added'   => array(),
			'updated' => array(),
			'skipped' => array(),
		);
		foreach ( $parsed['statuses'] as $slug => $status ) {
			$state = $plan[ $slug ];
			if ( 'taken' === $state || 'same' === $state || ( 'changed' === $state && ! $update_existing ) ) {
				if ( 'taken' === $state ) {
					$result['skipped'][] = $slug;
				}
				continue;
			}
			if ( isset( $parsed['statuses'][ $status['position_after'] ] ) && null === Settings::status( $status['position_after'] ) ) {
				$status['position_after'] = 'processing';
			}
			$saved = 'new' === $state ? Settings::create_status( $status ) : Settings::update_status( $slug, $status );
			if ( empty( $saved['success'] ) && 'new' === $state ) {
				$status['position_after'] = 'processing';
				$saved                    = Settings::create_status( $status );
			}
			if ( empty( $saved['success'] ) ) {
				$result['skipped'][] = $slug;
				continue;
			}
			$result[ 'new' === $state ? 'added' : 'updated' ][] = $slug;
			if ( isset( $parsed['emails'][ $slug ] ) ) {
				$option = 'woocommerce_' . Emails::key( $slug ) . '_settings';
				$old    = get_option( $option, null );
				if ( null === $old || 'changed' === $state ) {
					update_option( $option, array_merge( is_array( $old ) ? $old : array(), $parsed['emails'][ $slug ] ) );
				}
			}
		}
		Settings::flush_cache();
		foreach ( array_merge( $result['added'], $result['updated'] ) as $slug ) {
			$want = $parsed['statuses'][ $slug ]['position_after'];
			$now  = Settings::status( $slug );
			if ( null === $now || $now['position_after'] === $want || ! self::can_follow( $slug, $want ) ) {
				continue;
			}
			$now['position_after'] = $want;
			Settings::update_status( $slug, $now );
			Settings::flush_cache();
		}
		if ( $take_general ) {
			Settings::update_general( $parsed['general'] );
		}
		do_action( 'status_desk_import_data', $parsed['extra'], (bool) $update_existing, (bool) $take_general );
		Settings::flush_cache();
		return $result;
	}

	private static function require_capability() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You do not have permission to manage order statuses.', 'status-desk' ), 403 );
		}
	}

	public function handle_export() {
		check_admin_referer( 'status_desk_export_settings' );
		self::require_capability();
		$host = sanitize_key( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="status-desk-settings-' . ( '' !== $host ? $host . '-' : '' ) . gmdate( 'Y-m-d' ) . '.json"' );
		header( 'X-Content-Type-Options: nosniff' );
		echo wp_json_encode( self::export_data(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		exit;
	}

	public function handle_upload() {
		check_admin_referer( 'status_desk_upload_settings' );
		self::require_capability();
		$file  = isset( $_FILES['settings_file'] ) && is_array( $_FILES['settings_file'] ) ? $_FILES['settings_file'] : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$tmp   = isset( $file['tmp_name'] ) && is_string( $file['tmp_name'] ) ? $file['tmp_name'] : '';
		$size  = isset( $file['size'] ) ? (int) $file['size'] : 0;
		$error = isset( $file['error'] ) ? (int) $file['error'] : UPLOAD_ERR_NO_FILE;
		if ( UPLOAD_ERR_OK !== $error || '' === $tmp || ! is_uploaded_file( $tmp ) ) {
			Admin::flash( __( 'Choose the settings file (.json) you downloaded from Status Desk.', 'status-desk' ), 'error' );
			self::back();
		}
		if ( $size <= 0 || $size > self::MAX_BYTES ) {
			Admin::flash( __( 'This file is too large for a Status Desk settings file.', 'status-desk' ), 'error' );
			self::back();
		}
		$parsed = self::parse( (string) file_get_contents( $tmp ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		if ( null === $parsed ) {
			Admin::flash( __( 'This is not a Status Desk settings file. Download one with "Download settings" on the other shop.', 'status-desk' ), 'error' );
			self::back();
		}
		set_transient( self::pending_key(), $parsed, HOUR_IN_SECONDS );
		self::back( array( 'transfer' => 'check' ) );
	}

	public function handle_apply() {
		check_admin_referer( 'status_desk_apply_settings' );
		self::require_capability();
		$parsed = get_transient( self::pending_key() );
		if ( ! is_array( $parsed ) || ! isset( $parsed['statuses'] ) ) {
			Admin::flash( __( 'The uploaded file has expired. Upload it again.', 'status-desk' ), 'error' );
			self::back();
		}
		delete_transient( self::pending_key() );
		if ( empty( $_POST['confirm'] ) ) {
			Admin::flash( __( 'Nothing was imported.', 'status-desk' ), 'warning' );
			self::back();
		}
		$result = self::apply( $parsed, ! empty( $_POST['update_existing'] ), ! empty( $_POST['take_general'] ) );
		$text   = sprintf(
			/* translators: 1: number of statuses added, 2: number of statuses updated */
			__( 'Settings imported: %1$d statuses added, %2$d updated. Orders were not changed.', 'status-desk' ),
			count( $result['added'] ),
			count( $result['updated'] )
		);
		if ( ! empty( $result['skipped'] ) ) {
			/* translators: %s: list of status slugs */
			$text .= ' ' . sprintf( __( 'Skipped (the slug is used by another plugin here): %s.', 'status-desk' ), implode( ', ', $result['skipped'] ) );
		}
		Admin::flash( $text, empty( $result['skipped'] ) ? 'success' : 'warning' );
		self::back();
	}

	private static function back( array $args = array() ) {
		wp_safe_redirect( Admin::url( 'import', $args ) . '#settings-transfer' );
		exit;
	}

	public static function render() {
		$pending = get_transient( self::pending_key() );
		echo '<div class="sdesk-card sdesk-transfer" id="settings-transfer"><h2>' . esc_html__( 'Copy your settings to another shop', 'status-desk' ) . '</h2>';
		echo '<p>' . esc_html__( 'Download your statuses with their colors, icons, buttons and emails as a file, and upload it in Status Desk on another shop, for example from a test site to the live shop. Orders are never part of it.', 'status-desk' ) . '</p>';
		$export = wp_nonce_url( admin_url( 'admin-post.php?action=status_desk_export_settings' ), 'status_desk_export_settings' );
		echo '<div class="sdesk-transfer-actions"><a class="button" href="' . esc_url( $export ) . '"><span class="dashicons dashicons-download" aria-hidden="true"></span> ' . esc_html__( 'Download settings', 'status-desk' ) . '</a>';
		echo '<form method="post" enctype="multipart/form-data" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="sdesk-transfer-upload">';
		wp_nonce_field( 'status_desk_upload_settings' );
		echo '<input type="hidden" name="action" value="status_desk_upload_settings" />';
		echo '<label for="sdesk-settings-file" class="screen-reader-text">' . esc_html__( 'Settings file', 'status-desk' ) . '</label>';
		echo '<input type="file" id="sdesk-settings-file" name="settings_file" accept=".json,application/json" required /> ';
		echo '<button type="submit" class="button">' . esc_html__( 'Upload and check', 'status-desk' ) . '</button></form></div>';

		if ( is_array( $pending ) && isset( $pending['statuses'] ) && 'check' === Admin::query( 'transfer' ) ) {
			self::render_check( $pending );
		}
		echo '</div>';
	}

	private static function render_check( array $parsed ) {
		$plan   = self::plan( $parsed );
		$labels = array(
			'new'     => __( 'Will be added', 'status-desk' ),
			'same'    => __( 'Already here, the same', 'status-desk' ),
			'changed' => __( 'Already here, different — kept unless you tick the box below', 'status-desk' ),
			'taken'   => __( 'The slug is used by another plugin here — skipped', 'status-desk' ),
		);
		echo '<h3>' . esc_html__( 'Check before importing', 'status-desk' ) . '</h3>';
		echo '<table class="wp-list-table widefat fixed striped sdesk-table sdesk-table-badges"><thead><tr><th scope="col" class="column-primary">' . esc_html__( 'Status', 'status-desk' ) . '</th><th scope="col">' . esc_html__( 'Result', 'status-desk' ) . '</th></tr></thead><tbody>';
		foreach ( $parsed['statuses'] as $slug => $status ) {
			echo '<tr><td class="column-primary"><mark class="order-status status-' . esc_attr( $slug ) . '"><span>' . esc_html( $status['label'] ) . '</span></mark> <code>wc-' . esc_html( $slug ) . '</code></td>';
			echo '<td><span class="sdesk-plan sdesk-plan-' . esc_attr( $plan[ $slug ] ) . '">' . esc_html( $labels[ $plan[ $slug ] ] ) . '</span></td></tr>';
		}
		echo '</tbody></table>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="sdesk-transfer-apply">';
		wp_nonce_field( 'status_desk_apply_settings' );
		echo '<input type="hidden" name="action" value="status_desk_apply_settings" /><input type="hidden" name="confirm" value="1" />';
		echo '<p><label><input type="checkbox" name="update_existing" value="1" /> ' . esc_html__( 'Also update the statuses that are already here (their label, color, buttons and email)', 'status-desk' ) . '</label></p>';
		echo '<p><label><input type="checkbox" name="take_general" value="1" /> ' . esc_html__( 'Also take over the general settings (Settings tab)', 'status-desk' ) . '</label></p>';
		if ( has_action( 'status_desk_import_check' ) ) {
			do_action( 'status_desk_import_check', $parsed['extra'] );
		} elseif ( ! empty( $parsed['extra'] ) ) {
			echo '<p class="description">' . esc_html__( 'The file also has settings of Status Desk Pro. They are imported only when Status Desk Pro is active.', 'status-desk' ) . '</p>';
		}
		echo '<p class="description">' . esc_html__( 'Nothing is deleted: statuses that are only here stay, and orders are not changed.', 'status-desk' ) . '</p>';
		echo '<p class="submit"><button type="submit" class="button button-primary">' . esc_html__( 'Import settings', 'status-desk' ) . '</button> <a href="' . esc_url( Admin::url( 'import' ) ) . '">' . esc_html__( 'Cancel', 'status-desk' ) . '</a></p></form>';
	}
}
