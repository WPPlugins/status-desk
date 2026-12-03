<?php

namespace StatusDesk;

defined( 'ABSPATH' ) || exit;

class Pause {

	const FROM = '_status_desk_paused_from';

	const TO = '_status_desk_paused_to';

	const FLAG = 'status_desk_paused';

	const NOTICE = 'status_desk_resumed';

	const LOCK = 'status_desk_resume_lock';

	const CHUNK = 500;

	const TARGETS = array( 'on-hold', 'processing', 'completed', 'cancelled', 'refunded' );

	public static function init() {
		add_action( 'admin_init', array( __CLASS__, 'maybe_resume' ) );
		add_action( 'admin_notices', array( __CLASS__, 'resumed_notice' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'plugins_screen' ) );
	}

	public static function targets() {
		$labels = function_exists( 'wc_get_order_statuses' ) ? wc_get_order_statuses() : array(
			'wc-on-hold'    => __( 'On hold', 'status-desk' ),
			'wc-processing' => __( 'Processing', 'status-desk' ),
			'wc-completed'  => __( 'Completed', 'status-desk' ),
			'wc-cancelled'  => __( 'Cancelled', 'status-desk' ),
			'wc-refunded'   => __( 'Refunded', 'status-desk' ),
		);
		$out    = array();
		foreach ( self::TARGETS as $slug ) {
			$out[ $slug ] = isset( $labels[ 'wc-' . $slug ] ) ? wp_strip_all_tags( (string) $labels[ 'wc-' . $slug ] ) : $slug;
		}
		return $out;
	}

	public static function automatic_target( array $status, array $statuses ) {
		$slug = (string) ( $status['position_after'] ?? 'processing' );
		$seen = array();
		while ( isset( $statuses[ $slug ] ) && ! isset( $seen[ $slug ] ) ) {
			$seen[ $slug ] = true;
			$slug          = (string) ( $statuses[ $slug ]['position_after'] ?? 'processing' );
		}
		$map    = array(
			'pending'    => 'on-hold',
			'failed'     => 'on-hold',
			'on-hold'    => 'on-hold',
			'processing' => 'processing',
			'completed'  => 'completed',
			'cancelled'  => 'cancelled',
			'refunded'   => 'refunded',
		);
		$target = isset( $map[ $slug ] ) ? $map[ $slug ] : 'processing';
		if ( ! empty( $status['is_paid'] ) && ! in_array( $target, array( 'processing', 'completed' ), true ) ) {
			$target = 'processing';
		}
		return $target;
	}

	public static function target( array $status, array $statuses ) {
		$chosen = (string) ( $status['fallback'] ?? '' );
		if ( in_array( $chosen, self::TARGETS, true ) && ( empty( $status['is_paid'] ) || in_array( $chosen, array( 'processing', 'completed' ), true ) ) ) {
			return $chosen;
		}
		return self::automatic_target( $status, $statuses );
	}

	private static function tables() {
		global $wpdb;
		$orders = $wpdb->prefix . 'wc_orders';
		$stats  = $wpdb->prefix . 'wc_order_stats';
		$has    = static function ( $table ) use ( $wpdb ) {
			return $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) === $table; // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		};
		$exists = $has( $orders );
		return array(
			'hpos'        => class_exists( '\\Automattic\\WooCommerce\\Utilities\\OrderUtil' ) ? Settings::hpos_enabled() : ( $exists && 'yes' === get_option( 'woocommerce_custom_orders_table_enabled' ) ),
			'orders'      => $exists ? $orders : '',
			'orders_meta' => $exists ? $wpdb->prefix . 'wc_orders_meta' : '',
			'sync'        => $exists && 'yes' === get_option( 'woocommerce_custom_orders_table_data_sync_enabled' ),
			'stats'       => $has( $stats ) ? $stats : '',
		);
	}

	private static function status_tables( array $t ) {
		global $wpdb;
		$list = array();
		if ( $t['hpos'] || $t['sync'] ) {
			if ( '' !== $t['orders'] ) {
				$list[] = array( $t['orders'], 'id', 'status', 'type' );
			}
		}
		if ( ! $t['hpos'] || $t['sync'] ) {
			$list[] = array( $wpdb->posts, 'ID', 'post_status', 'post_type' );
		}
		return $list;
	}

	private static function meta_tables( array $t ) {
		global $wpdb;
		$list = array();
		if ( ( $t['hpos'] || $t['sync'] ) && '' !== $t['orders_meta'] ) {
			$list[] = array( $t['orders_meta'], 'order_id' );
		}
		if ( ! $t['hpos'] || $t['sync'] ) {
			$list[] = array( $wpdb->postmeta, 'post_id' );
		}
		return $list;
	}

	private static function ids( array $t, $status, $trashed, $after ) {
		global $wpdb;
		if ( $t['hpos'] ) {
			$table = array( $t['orders'], 'id', 'status', 'type', $t['orders_meta'], 'order_id' );
		} else {
			$table = array( $wpdb->posts, 'ID', 'post_status', 'post_type', $wpdb->postmeta, 'post_id' );
		}
		if ( $trashed ) {
			$ids = $wpdb->get_col( $wpdb->prepare( 'SELECT o.%i FROM %i o INNER JOIN %i m ON m.%i = o.%i AND m.meta_key = %s WHERE o.%i = %s AND o.%i = %s AND m.meta_value = %s AND o.%i > %d ORDER BY o.%i LIMIT %d', $table[1], $table[0], $table[4], $table[5], $table[1], '_wp_trash_meta_status', $table[3], 'shop_order', $table[2], 'trash', $status, $table[1], $after, $table[1], self::CHUNK ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		} else {
			$ids = $wpdb->get_col( $wpdb->prepare( 'SELECT %i FROM %i WHERE %i = %s AND %i = %s AND %i > %d ORDER BY %i LIMIT %d', $table[1], $table[0], $table[3], 'shop_order', $table[2], $status, $table[1], $after, $table[1], self::CHUNK ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		}
		return array_map( 'absint', (array) $ids );
	}

	private static function change( array $t, array $ids, $from, $to, $trashed ) {
		global $wpdb;
		if ( empty( $ids ) ) {
			return;
		}
		$in = implode( ', ', array_fill( 0, count( $ids ), '%d' ) );
		if ( $trashed ) {
			foreach ( self::meta_tables( $t ) as $meta ) {
				$wpdb->query( $wpdb->prepare( "UPDATE %i SET meta_value = %s WHERE meta_key = %s AND meta_value = %s AND %i IN ( {$in} )", array_merge( array( $meta[0], $to, '_wp_trash_meta_status', $from, $meta[1] ), $ids ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
			}
			return;
		}
		foreach ( self::status_tables( $t ) as $table ) {
			$wpdb->query( $wpdb->prepare( "UPDATE %i SET %i = %s WHERE %i = %s AND %i = %s AND %i IN ( {$in} )", array_merge( array( $table[0], $table[2], $to, $table[2], $from, $table[3], 'shop_order', $table[1] ), $ids ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
		}
		if ( '' !== $t['stats'] ) {
			$wpdb->query( $wpdb->prepare( "UPDATE %i SET status = %s WHERE status = %s AND order_id IN ( {$in} )", array_merge( array( $t['stats'], $to, $from ), $ids ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
		}
	}

	private static function mark( array $t, array $ids, $from, $to = '' ) {
		global $wpdb;
		if ( empty( $ids ) ) {
			return;
		}
		$in = implode( ', ', array_fill( 0, count( $ids ), '%d' ) );
		foreach ( self::meta_tables( $t ) as $meta ) {
			$wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE meta_key IN ( %s, %s ) AND %i IN ( {$in} )", array_merge( array( $meta[0], self::FROM, self::TO, $meta[1] ), $ids ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
			if ( null === $from ) {
				continue;
			}
			$values = array( $meta[0], $meta[1] );
			foreach ( $ids as $id ) {
				array_push( $values, $id, self::FROM, $from, $id, self::TO, $to );
			}
			$wpdb->query( $wpdb->prepare( 'INSERT INTO %i ( %i, meta_key, meta_value ) VALUES ' . implode( ', ', array_fill( 0, count( $ids ), '( %d, %s, %s ), ( %d, %s, %s )' ) ), $values ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
		}
	}

	private static function note( array $ids, $note ) {
		global $wpdb;
		if ( empty( $ids ) ) {
			return;
		}
		$host   = wp_parse_url( home_url(), PHP_URL_HOST );
		$email  = 'woocommerce@' . ( is_string( $host ) && '' !== $host ? str_replace( 'www.', '', $host ) : 'noreply.com' );
		$local  = current_time( 'mysql' );
		$gmt    = current_time( 'mysql', true );
		$values = array( $wpdb->comments );
		foreach ( $ids as $id ) {
			array_push( $values, $id, 'WooCommerce', $email, $local, $gmt, $note, '1', 'WooCommerce', 'order_note' );
		}
		$wpdb->query( $wpdb->prepare( 'INSERT INTO %i ( comment_post_ID, comment_author, comment_author_email, comment_date, comment_date_gmt, comment_content, comment_approved, comment_agent, comment_type ) VALUES ' . implode( ', ', array_fill( 0, count( $ids ), '( %d, %s, %s, %s, %s, %s, %s, %s, %s )' ) ), $values ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
	}

	private static function forget( array $t, array $ids ) {
		global $wpdb;
		if ( empty( $ids ) ) {
			return;
		}
		wp_cache_delete_multiple( $ids, 'posts' );
		wp_cache_delete_multiple( $ids, 'post_meta' );
		$in = implode( ', ', array_fill( 0, count( $ids ), '%d' ) );
		if ( $t['hpos'] ) {
			$customers = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT customer_id FROM %i WHERE customer_id > 0 AND id IN ( {$in} )", array_merge( array( $t['orders'] ), $ids ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
		} else {
			$customers = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT meta_value FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value > 0 AND post_id IN ( {$in} )", array_merge( array( '_customer_user' ), $ids ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
		}
		$suffix = '_' . rtrim( $wpdb->get_blog_prefix(), '_' );
		foreach ( array_unique( array_map( 'absint', (array) $customers ) ) as $customer ) {
			foreach ( array( 'wc_order_count', 'wc_last_order', 'wc_money_spent' ) as $key ) {
				delete_user_meta( $customer, $key . $suffix );
				delete_user_meta( $customer, $key );
			}
		}
	}

	private static function finish() {
		if ( function_exists( 'wc_get_container' ) && class_exists( '\Automattic\WooCommerce\Caches\OrderCache' ) ) {
			try {
				$cache = wc_get_container()->get( \Automattic\WooCommerce\Caches\OrderCache::class );
				if ( is_object( $cache ) && method_exists( $cache, 'flush' ) ) {
					$cache->flush();
				}
			} catch ( \Throwable $e ) {
				unset( $e );
			}
		}
		if ( class_exists( 'WC_Cache_Helper' ) ) {
			\WC_Cache_Helper::get_transient_version( 'orders', true );
		}
		if ( class_exists( '\\Automattic\\WooCommerce\\Caches\\OrderCountCache' ) ) {
			try {
				( new \Automattic\WooCommerce\Caches\OrderCountCache() )->flush( 'shop_order' );
			} catch ( \Throwable $e ) {
				unset( $e );
			}
		}
		if ( function_exists( 'wp_cache_set_last_changed' ) ) {
			wp_cache_set_last_changed( 'comment' );
		} else {
			wp_cache_set( 'last_changed', microtime(), 'comment' );
		}
	}

	private static function label( $slug, array $statuses ) {
		if ( isset( $statuses[ $slug ]['label'] ) ) {
			return (string) $statuses[ $slug ]['label'];
		}
		$targets = self::targets();
		return isset( $targets[ $slug ] ) ? $targets[ $slug ] : $slug;
	}

	public static function kept_by_other_plugins() {
		global $wp_filter;
		if ( ! function_exists( 'wc_get_order_statuses' ) || empty( $wp_filter['wc_order_statuses'] ) ) {
			return array();
		}
		$removed = array();
		foreach ( $wp_filter['wc_order_statuses']->callbacks as $priority => $callbacks ) {
			foreach ( $callbacks as $callback ) {
				if ( is_array( $callback['function'] ) && $callback['function'][0] instanceof Status_Registry ) {
					remove_filter( 'wc_order_statuses', $callback['function'], $priority );
					$removed[] = array( $callback['function'], $priority, $callback['accepted_args'] );
				}
			}
		}
		$others = wc_get_order_statuses();
		foreach ( $removed as $r ) {
			add_filter( 'wc_order_statuses', $r[0], $r[1], $r[2] );
		}
		$kept = array();
		foreach ( array_keys( Settings::statuses() ) as $slug ) {
			if ( isset( $others[ 'wc-' . $slug ] ) ) {
				$kept[] = $slug;
			}
		}
		return $kept;
	}

	public static function plan() {
		$t        = self::tables();
		$all      = Settings::statuses();
		$statuses = array_diff_key( $all, array_flip( self::kept_by_other_plugins() ) );
		$plan     = array();
		foreach ( $statuses as $slug => $status ) {
			$count = 0;
			foreach ( array( false, true ) as $trashed ) {
				$after = 0;
				do {
					$ids    = self::ids( $t, 'wc-' . $slug, $trashed, $after );
					$found  = count( $ids );
					$count += $found;
					$after  = empty( $ids ) ? 0 : (int) end( $ids );
				} while ( self::CHUNK === $found );
			}
			if ( $count > 0 ) {
				$target        = self::target( $status, $all );
				$plan[ $slug ] = array(
					'count'        => $count,
					'label'        => self::label( $slug, $all ),
					'target'       => $target,
					'target_label' => self::label( $target, $all ),
				);
			}
		}
		return $plan;
	}

	public static function pause() {
		if ( function_exists( 'wc_set_time_limit' ) ) {
			wc_set_time_limit( 0 );
		}
		$t        = self::tables();
		$all      = Settings::statuses();
		$statuses = array_diff_key( $all, array_flip( self::kept_by_other_plugins() ) );
		$moved    = array();
		update_option( self::FLAG, time(), false );
		foreach ( $statuses as $slug => $status ) {
			$target = self::target( $status, $all );
			/* translators: 1: Status Desk status, 2: standard WooCommerce status. */
			$note = sprintf( __( 'Status Desk was turned off, so the order status changed from %1$s to %2$s. It changes back when Status Desk is turned on again.', 'status-desk' ), self::label( $slug, $all ), self::label( $target, $all ) );
			foreach ( array( false, true ) as $trashed ) {
				$last = array();
				do {
					$ids = self::ids( $t, 'wc-' . $slug, $trashed, 0 );
					if ( empty( $ids ) || $ids === $last ) {
						break;
					}
					$last = $ids;
					self::mark( $t, $ids, $slug, $target );
					self::change( $t, $ids, 'wc-' . $slug, 'wc-' . $target, $trashed );
					self::note( $ids, $note );
					self::forget( $t, $ids );
					$found          = count( $ids );
					$moved[ $slug ] = ( $moved[ $slug ] ?? 0 ) + $found;
				} while ( self::CHUNK === $found );
			}
		}
		if ( empty( $moved ) && ! self::waiting( $t ) ) {
			delete_option( self::FLAG );
		}
		if ( ! empty( $moved ) ) {
			self::finish();
		}
		return $moved;
	}

	private static function waiting( array $t ) {
		global $wpdb;
		$meta = $t['hpos'] ? $t['orders_meta'] : $wpdb->postmeta;
		return (bool) $wpdb->get_var( $wpdb->prepare( 'SELECT 1 FROM %i WHERE meta_key = %s LIMIT 1', $meta, self::FROM ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	}

	public static function resume() {
		global $wpdb;
		if ( function_exists( 'wc_set_time_limit' ) ) {
			wc_set_time_limit( 0 );
		}
		$t        = self::tables();
		$statuses = Settings::statuses();
		$meta     = $t['hpos'] ? array( $t['orders_meta'], 'order_id' ) : array( $wpdb->postmeta, 'post_id' );
		$main     = $t['hpos'] ? array( $t['orders'], 'id', 'status' ) : array( $wpdb->posts, 'ID', 'post_status' );
		$back     = array();
		$after    = 0;
		do {
			$rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT f.%i AS id, f.meta_value AS from_status, d.meta_value AS to_status, o.%i AS status, tm.meta_value AS trash_status FROM %i f LEFT JOIN %i d ON d.%i = f.%i AND d.meta_key = %s LEFT JOIN %i o ON o.%i = f.%i LEFT JOIN %i tm ON tm.%i = f.%i AND tm.meta_key = %s WHERE f.meta_key = %s AND f.%i > %d ORDER BY f.%i LIMIT %d', $meta[1], $main[2], $meta[0], $meta[0], $meta[1], $meta[1], self::TO, $main[0], $main[1], $meta[1], $meta[0], $meta[1], $meta[1], '_wp_trash_meta_status', self::FROM, $meta[1], $after, $meta[1], self::CHUNK ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			if ( empty( $rows ) ) {
				break;
			}
			$groups = array();
			$done   = array();
			foreach ( $rows as $row ) {
				$id     = absint( $row['id'] );
				$from   = sanitize_key( (string) $row['from_status'] );
				$to     = sanitize_key( (string) $row['to_status'] );
				$after  = max( $after, $id );
				$done[] = $id;
				if ( ! isset( $statuses[ $from ] ) || '' === $to ) {
					continue;
				}
				$trashed = 'trash' === (string) $row['status'];
				$current = $trashed ? (string) $row['trash_status'] : (string) $row['status'];
				if ( 'wc-' . $to !== $current ) {
					continue;
				}
				$groups[ $from . '|' . $to . '|' . ( $trashed ? '1' : '0' ) ][] = $id;
			}
			foreach ( $groups as $key => $ids ) {
				list( $from, $to, $trashed ) = explode( '|', $key );
				self::change( $t, $ids, 'wc-' . $to, 'wc-' . $from, '1' === $trashed );
				/* translators: 1: standard WooCommerce status, 2: Status Desk status. */
				self::note( $ids, sprintf( __( 'Status Desk was turned on again, so the order status changed back from %1$s to %2$s.', 'status-desk' ), self::label( $to, $statuses ), self::label( $from, $statuses ) ) );
				$back[ $from ] = ( $back[ $from ] ?? 0 ) + count( $ids );
			}
			self::mark( $t, $done, null );
			self::forget( $t, $done );
			$found = count( $rows );
		} while ( self::CHUNK === $found );
		self::finish();
		return $back;
	}

	public static function on_deactivate( $network_wide = false ) {
		$run = static function () {
			Settings::flush_cache();
			self::pause();
			if ( function_exists( 'as_unschedule_all_actions' ) ) {
				as_unschedule_all_actions( 'status_desk_send_status_email_later' );
			}
		};
		if ( is_multisite() && $network_wide ) {
			foreach ( get_sites(
				array(
					'fields' => 'ids',
					'number' => 0,
				)
			) as $site_id ) {
				switch_to_blog( $site_id );
				$run();
				restore_current_blog();
			}
			return;
		}
		$run();
	}

	public static function maybe_resume() {
		$flag = (int) get_option( self::FLAG, 0 );
		if ( $flag <= 0 || $flag > time() - 30 || wp_doing_ajax() || wp_doing_cron() ) {
			return;
		}
		$lock = (int) get_option( self::LOCK, 0 );
		if ( $lock > 0 && $lock > time() - 30 * MINUTE_IN_SECONDS ) {
			return;
		}
		delete_option( self::LOCK );
		if ( ! add_option( self::LOCK, time(), '', false ) ) {
			return;
		}
		$back = self::resume();
		delete_option( self::FLAG );
		delete_option( self::LOCK );
		if ( ! empty( $back ) ) {
			update_option( self::NOTICE, $back, false );
		}
	}

	public static function resumed_notice() {
		$back = get_option( self::NOTICE );
		if ( ! is_array( $back ) || empty( $back ) || ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		delete_option( self::NOTICE );
		$total = (int) array_sum( array_map( 'absint', $back ) );
		/* translators: %d: number of orders. */
		$text = sprintf( _n( 'Status Desk is on again: %d order moved back to its Status Desk status.', 'Status Desk is on again: %d orders moved back to their Status Desk statuses.', $total, 'status-desk' ), $total );
		echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( $text ) . '</p></div>';
	}

	public static function plugins_screen( $hook ) {
		if ( 'plugins.php' !== $hook || ! current_user_can( 'deactivate_plugin', plugin_basename( STATUS_DESK_FILE ) ) ) {
			return;
		}
		$plan = self::plan();
		if ( empty( $plan ) ) {
			return;
		}
		wp_enqueue_script( 'status-desk-turn-off', STATUS_DESK_URL . 'assets/js/turn-off.js', array(), STATUS_DESK_VERSION, true );
		add_filter( 'status_desk_feedback_chained', '__return_true' );
		$lines = array();
		$total = 0;
		foreach ( $plan as $row ) {
			/* translators: 1: Status Desk status, 2: number of orders, 3: standard WooCommerce status. */
			$lines[] = sprintf( __( '%1$s (%2$d) → %3$s', 'status-desk' ), $row['label'], $row['count'], $row['target_label'] );
			$total  += $row['count'];
		}
		wp_localize_script(
			'status-desk-turn-off',
			'statusDeskTurnOff',
			array(
				'plugin'  => plugin_basename( STATUS_DESK_FILE ),
				'title'   => __( 'Turn off Status Desk?', 'status-desk' ),
				/* translators: %d: number of orders. */
				'intro'   => sprintf( _n( '%d order has a Status Desk status. While Status Desk is off, WooCommerce can’t show these statuses, so the order moves to a standard status:', '%d orders have Status Desk statuses. While Status Desk is off, WooCommerce can’t show these statuses, so the orders move to standard statuses:', $total, 'status-desk' ), $total ),
				'lines'   => $lines,
				'outro'   => __( 'Customers are not emailed, and a note is added to each order. Apps connected to your store, for example for shipping or accounting, see the standard status while Status Desk is off. When you turn Status Desk on again, the orders move back.', 'status-desk' ),
				'confirm' => __( 'Move orders and turn off', 'status-desk' ),
				'cancel'  => __( 'Cancel', 'status-desk' ),
			)
		);
	}
}
