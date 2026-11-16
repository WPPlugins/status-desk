<?php
/**
 * Short notes about Status Desk Pro on the Status Desk screen.
 *
 * Shown only on Status Desk's own screen, to users who manage WooCommerce, while Status Desk Pro is not active.
 * Plain text, a link to the plugin page and local example images; nothing is loaded from the network.
 * The main note is a full-width card on the Statuses tab, from the first day and with no close button (owner,
 * 2026-11-15). "Hide Pro notes" hides every note for the current login session only (owner, 2026-11-14); they
 * come back after the next log-in. The Status Desk Pro tab can show them again sooner.
 *
 * @package StatusDesk
 */

namespace StatusDesk;

defined( 'ABSPATH' ) || exit;

/**
 * Notes about Status Desk Pro.
 */
final class Pro_Notes {

	/**
	 * Page of the plugin on our site (banner, then the Free and Pro plans).
	 */
	const PAGE = 'https://wedoingood.com/plugins/status-desk/';

	/**
	 * Key in the current login session (WP_Session_Tokens) for what the user hid: 'hide' (all notes).
	 */
	const SESSION_KEY = 'status_desk_pro_notes';

	/**
	 * Option: when this site started using Status Desk (Unix time, local only).
	 */
	const SINCE_OPTION = 'status_desk_since';

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public function init() {
		add_action( 'admin_post_status_desk_pro_notes', array( $this, 'handle' ) );
		add_action( 'status_desk_status_saved', array( __CLASS__, 'remember_start' ) );
	}

	/**
	 * Whether Pro notes are shown to the current user.
	 *
	 * @return bool
	 */
	public static function visible() {
		if ( defined( 'STATUS_DESK_PRO_VERSION' ) || ! current_user_can( 'manage_woocommerce' ) ) {
			return false;
		}
		if ( self::hidden_in_session( 'hide' ) ) {
			return false;
		}
		/**
		 * Whether Status Desk shows its short notes about Status Desk Pro (for example, false on client sites).
		 *
		 * @param bool $show Default true.
		 */
		return (bool) apply_filters( 'status_desk_show_pro_notes', true );
	}

	/**
	 * Link to the plugin page (its top: the banner and the Free and Pro plans). The UTM values are fixed text: no site or user data.
	 *
	 * @param string $place Where the link is (utm_medium).
	 * @return string
	 */
	public static function page_url( $place ) {
		return add_query_arg(
			array(
				'utm_source'   => 'plugin',
				'utm_medium'   => sanitize_key( $place ),
				'utm_campaign' => 'status-desk-pro',
			),
			self::PAGE
		);
	}

	/**
	 * Link that hides, shows or closes notes for the current user.
	 *
	 * @param string $task hide|show|close.
	 * @return string
	 */
	public static function task_url( $task ) {
		return wp_nonce_url(
			add_query_arg(
				array(
					'action' => 'status_desk_pro_notes',
					'task'   => $task,
				),
				admin_url( 'admin-post.php' )
			),
			'status_desk_pro_notes'
		);
	}

	/**
	 * Store when the site started using Status Desk (the first time a status is saved, or seen).
	 *
	 * @return void
	 */
	public static function remember_start() {
		if ( false === get_option( self::SINCE_OPTION, false ) ) {
			add_option( self::SINCE_OPTION, time(), '', false );
		}
	}

	/**
	 * Whether the user hid something in the current login session.
	 *
	 * @param string $what hide|close.
	 * @return bool
	 */
	public static function hidden_in_session( $what ) {
		$token = wp_get_session_token();
		if ( '' === $token ) {
			return false;
		}
		$session = \WP_Session_Tokens::get_instance( get_current_user_id() )->get( $token );
		return is_array( $session ) && ! empty( $session[ self::SESSION_KEY ][ $what ] );
	}

	/**
	 * Remember or forget, for the current login session, that the user hid something.
	 *
	 * @param string $what hide|close.
	 * @param bool   $on   Hide (true) or show again (false).
	 * @return void
	 */
	private static function hide_in_session( $what, $on ) {
		$token = wp_get_session_token();
		if ( '' === $token ) {
			return;
		}
		$manager = \WP_Session_Tokens::get_instance( get_current_user_id() );
		$session = $manager->get( $token );
		if ( ! is_array( $session ) ) {
			return;
		}
		$hidden = isset( $session[ self::SESSION_KEY ] ) && is_array( $session[ self::SESSION_KEY ] ) ? $session[ self::SESSION_KEY ] : array();
		if ( $on ) {
			$hidden[ $what ] = 1;
		} else {
			unset( $hidden[ $what ] );
		}
		$session[ self::SESSION_KEY ] = $hidden;
		$manager->update( $token, $session );
	}

	/**
	 * Hide or show the notes for the current user, for this login session.
	 *
	 * @return void
	 */
	public function handle() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You do not have permission to manage order statuses.', 'status-desk' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'status_desk_pro_notes' );

		$task = isset( $_GET['task'] ) ? sanitize_key( wp_unslash( $_GET['task'] ) ) : '';
		if ( 'hide' === $task ) {
			self::hide_in_session( 'hide', true );
		} elseif ( 'show' === $task ) {
			self::hide_in_session( 'hide', false );
		}

		$back = wp_get_referer();
		wp_safe_redirect( $back ? $back : Admin::url() );
		exit;
	}

	// Output.

	/**
	 * "Opens in a new tab" icon and text for screen readers.
	 *
	 * @return void
	 */
	private static function print_new_tab() {
		echo '<span class="dashicons dashicons-external sdesk-pro-ext" aria-hidden="true"></span><span class="screen-reader-text"> ' . esc_html__( '(opens in a new tab)', 'status-desk' ) . '</span>';
	}

	/**
	 * Link to the plugin page.
	 *
	 * @param string $place Where the link is.
	 * @param string $text  Link text.
	 * @param bool   $button Outline button style.
	 * @return void
	 */
	private static function print_page_link( $place, $text, $button = false ) {
		echo '<a class="' . ( $button ? 'button sdesk-pro-button' : 'sdesk-pro-go' ) . '" href="' . esc_url( self::page_url( $place ) ) . '" target="_blank" rel="noopener">' . esc_html( $text );
		self::print_new_tab();
		echo '</a>';
	}

	/**
	 * Last line of the main card: Pro does more than the features above, with a link to the full list.
	 *
	 * @param string $place Where the link is (utm_medium).
	 * @return void
	 */
	private static function print_more_item( $place ) {
		echo '<li class="sdesk-pro-more"><span class="dashicons dashicons-plus-alt2" aria-hidden="true"></span><span>' . esc_html__( 'And many more great features.', 'status-desk' ) . ' ';
		self::print_page_link( $place, __( 'See the full list on our site', 'status-desk' ) );
		echo '</span></li>';
	}

	/**
	 * "Hide Pro notes" link.
	 *
	 * @return void
	 */
	private static function print_hide_link() {
		echo '<a class="sdesk-pro-hide" href="' . esc_url( self::task_url( 'hide' ) ) . '">' . esc_html__( 'Hide Pro notes', 'status-desk' ) . '</a>';
	}

	/**
	 * Small local example image with a caption.
	 *
	 * @param string $file    File in assets/images/.
	 * @param string $alt     Alternative text.
	 * @param string $caption Caption.
	 * @return void
	 */
	private static function print_example( $file, $alt, $caption ) {
		echo '<figure class="sdesk-pro-example"><img src="' . esc_url( STATUS_DESK_URL . 'assets/images/' . $file ) . '" alt="' . esc_attr( $alt ) . '" width="220" loading="lazy" decoding="async" /><figcaption>' . esc_html( $caption ) . '</figcaption></figure>';
	}

	/**
	 * Settings → Notifications: team emails and My Account messages.
	 *
	 * @return void
	 */
	public static function print_settings_note() {
		if ( ! self::visible() ) {
			return;
		}
		echo '<div class="sdesk-pro-card"><div class="sdesk-pro-body">';
		echo '<p class="sdesk-pro-label"><span class="sdesk-pro-dot" aria-hidden="true"></span>' . esc_html__( 'Status Desk Pro', 'status-desk' ) . '</p>';
		echo '<p class="sdesk-pro-intro">' . esc_html__( 'Status Desk emails your customers. Status Desk Pro also adds:', 'status-desk' ) . '</p>';
		echo '<ul class="sdesk-pro-ticks">';
		echo '<li><strong>' . esc_html__( 'Team emails for each status', 'status-desk' ) . '</strong> — ' . esc_html__( 'the items, the address and your note, right away or once a day.', 'status-desk' ) . '</li>';
		echo '<li><strong>' . esc_html__( 'Status messages in My Account', 'status-desk' ) . '</strong> — ' . esc_html__( 'fewer "Where is my order?" emails.', 'status-desk' ) . '</li>';
		echo '</ul><p class="sdesk-pro-actions">';
		self::print_page_link( 'settings-notifications', __( 'See what Pro adds', 'status-desk' ), true );
		self::print_hide_link();
		echo '</p></div>';
		self::print_example( 'pro-team-email.png', __( 'Example of the daily team email from Status Desk Pro', 'status-desk' ), __( 'The daily team email in Pro', 'status-desk' ) );
		echo '</div>';
	}

	/**
	 * Whether a status is where orders wait for an offline payment (shown after Pending payment, or payable).
	 *
	 * @param array $status Status.
	 * @return bool
	 */
	public static function waits_for_payment( array $status ) {
		return empty( $status['is_paid'] ) && ( 'pending' === ( $status['position_after'] ?? '' ) || ! empty( $status['needs_payment'] ) );
	}

	/**
	 * Status form: one line, in the card it belongs to.
	 *
	 * @param string $card   behavior|buttons.
	 * @param array  $status Status being edited (defaults when creating).
	 * @return void
	 */
	public static function print_status_form_note( $card, array $status ) {
		if ( ! self::visible() ) {
			return;
		}
		$bank = self::waits_for_payment( $status );
		if ( ( 'behavior' === $card ) !== $bank ) {
			return;
		}
		echo '<p class="sdesk-pro-line">';
		if ( $bank ) {
			echo esc_html__( 'New orders get the status their payment method gives them.', 'status-desk' ) . ' <strong>' . esc_html__( 'Status Desk Pro', 'status-desk' ) . '</strong> ' . esc_html__( 'can start them in a status like this one instead: a starting status for each payment method.', 'status-desk' ) . ' ';
			self::print_page_link( 'status-form-bank', __( 'See Status Desk Pro', 'status-desk' ) );
		} else {
			echo esc_html__( 'Status Desk moves an order on with one click.', 'status-desk' ) . ' <strong>' . esc_html__( 'Status Desk Pro', 'status-desk' ) . '</strong> ' . esc_html__( 'also moves orders on by themselves after a set time, and flags late orders.', 'status-desk' ) . ' ';
			self::print_page_link( 'status-form', __( 'See Status Desk Pro', 'status-desk' ) );
		}
		self::print_hide_link();
		echo '</p>';
	}

	/**
	 * How long the site has used Status Desk, in the unit that reads naturally: days for the first two weeks (the
	 * first day is day 1), then weeks for the first two months, then months, then years.
	 *
	 * @param int $seconds Time since the start.
	 * @return string
	 */
	public static function duration( $seconds ) {
		$days = (int) floor( max( 0, (int) $seconds ) / DAY_IN_SECONDS );
		if ( $days < 14 ) {
			$count = $days + 1;
			/* translators: %d: number of days */
			return sprintf( _n( '%d day with Status Desk', '%d days with Status Desk', $count, 'status-desk' ), $count );
		}
		if ( $days < 56 ) {
			$weeks = (int) floor( $days / 7 );
			/* translators: %d: number of weeks */
			return sprintf( _n( '%d week with Status Desk', '%d weeks with Status Desk', $weeks, 'status-desk' ), $weeks );
		}
		if ( $days < 365 ) {
			$months = max( 2, (int) floor( $days / 30.44 ) );
			/* translators: %d: number of months */
			return sprintf( _n( '%d month with Status Desk', '%d months with Status Desk', $months, 'status-desk' ), $months );
		}
		$years = max( 1, (int) floor( $days / 365.25 ) );
		/* translators: %d: number of years */
		return sprintf( _n( '%d year with Status Desk', '%d years with Status Desk', $years, 'status-desk' ), $years );
	}

	/**
	 * Statuses tab: the main note, a full-width card from the first day, with five Pro features (owner, 2026-11-15).
	 * It has no close button; "Hide Pro notes" hides it for the login session.
	 *
	 * @param array $statuses Managed statuses.
	 * @return void
	 */
	public static function print_statuses_card( array $statuses ) {
		self::remember_start();
		if ( ! self::visible() ) {
			return;
		}
		$since  = (int) get_option( self::SINCE_OPTION, 0 );
		$counts = Settings::order_counts();
		$orders = 0;
		$moves  = 0;
		foreach ( $statuses as $slug => $status ) {
			$orders += (int) ( $counts[ $slug ] ?? 0 );
			$moves  += count( (array) ( $status['next_statuses'] ?? array() ) );
		}
		$items = self::card_items( $statuses );

		echo '<div class="sdesk-pro-milestone" role="region" aria-label="' . esc_attr__( 'Status Desk Pro', 'status-desk' ) . '">';
		echo '<div class="sdesk-pro-body">';
		echo '<h2>' . esc_html( self::duration( $since > 0 ? time() - $since : 0 ) ) . '</h2>';
		if ( $orders > 0 ) {
			echo '<p class="sdesk-pro-stat">';
			/* translators: %d: number of orders */
			echo esc_html( sprintf( _n( '%d order is in your own statuses right now.', '%d orders are in your own statuses right now.', $orders, 'status-desk' ), $orders ) );
			if ( $moves > 0 ) {
				/* translators: %d: number of next-status buttons */
				echo ' ' . esc_html( sprintf( _n( 'Your team moves orders on with %d next-status button.', 'Your team moves orders on with %d next-status buttons.', $moves, 'status-desk' ), $moves ) );
			}
			echo '</p>';
		}
		echo '<p class="sdesk-pro-lead">' . esc_html__( 'Status Desk Pro also does this, for statuses like yours:', 'status-desk' ) . '</p><ul>';
		foreach ( $items as $item ) {
			echo '<li><span class="dashicons dashicons-' . esc_attr( $item['icon'] ) . '" aria-hidden="true"></span><span><strong>' . esc_html( $item['name'] ) . '</strong> — ' . esc_html( $item['text'] );
			if ( '' !== $item['for'] ) {
				/* translators: %s: status label */
				echo ' <em>' . esc_html( sprintf( __( 'For “%s”', 'status-desk' ), $item['for'] ) ) . '</em>';
			}
			echo '</span></li>';
		}
		self::print_more_item( 'statuses-card' );
		echo '</ul><p class="sdesk-pro-actions">';
		self::print_page_link( 'statuses-card', __( 'See what Pro adds', 'status-desk' ), true );
		self::print_hide_link();
		echo '</p></div>';
		echo '<figure class="sdesk-pro-example sdesk-pro-example--tall"><img src="' . esc_url( STATUS_DESK_URL . 'assets/images/pro-status-history.png' ) . '" alt="' . esc_attr__( 'Status history box on the order screen in Status Desk Pro', 'status-desk' ) . '" width="240" height="262" loading="lazy" decoding="async" /></figure>';
		echo '</div>';
	}

	/**
	 * Five Pro features, with the shop's own status named where one fits.
	 *
	 * @param array $statuses Managed statuses.
	 * @return array<int,array{name:string,text:string,icon:string,for:string}>
	 */
	private static function card_items( array $statuses ) {
		$bank   = '';
		$auto   = '';
		$any    = '';
		$emails = '';
		foreach ( $statuses as $status ) {
			$next = (array) ( $status['next_statuses'] ?? array() );
			if ( '' === $bank && self::waits_for_payment( $status ) ) {
				$bank = (string) $status['label'];
			}
			if ( '' === $auto && in_array( 'completed', $next, true ) ) {
				$auto = (string) $status['label'];
			}
			if ( '' === $any && ! empty( $next ) ) {
				$any = (string) $status['label'];
			}
			if ( '' === $emails && ! empty( $status['email_customer'] ) ) {
				$emails = (string) $status['label'];
			}
		}

		$items   = array();
		$items[] = array(
			'name' => __( 'Orders move on by themselves', 'status-desk' ),
			'text' => __( 'after a set time, for all orders or for one payment method.', 'status-desk' ),
			'icon' => 'controls-forward',
			'for'  => '' !== $auto ? $auto : $any,
		);
		$items[] = array(
			'name' => __( 'Team emails for each status', 'status-desk' ),
			'text' => __( 'the items, the address and your note, right away or once a day.', 'status-desk' ),
			'icon' => 'email-alt',
			'for'  => '',
		);
		$items[] = array(
			'name' => __( 'Status history on every order', 'status-desk' ),
			'text' => __( 'who moved an order, and when.', 'status-desk' ),
			'icon' => 'backup',
			'for'  => '',
		);
		$items[] = array(
			'name' => __( 'Late orders get flagged', 'status-desk' ),
			'text' => __( 'set a time limit for each status.', 'status-desk' ),
			'icon' => 'flag',
			'for'  => '',
		);
		if ( '' !== $bank ) {
			$items[] = array(
				'name' => __( 'Bank transfers in their own status', 'status-desk' ),
				'text' => __( 'a starting status for each payment method.', 'status-desk' ),
				'icon' => 'bank',
				'for'  => $bank,
			);
		} else {
			$items[] = array(
				'name' => __( 'Status messages in My Account', 'status-desk' ),
				'text' => __( 'fewer "Where is my order?" emails.', 'status-desk' ),
				'icon' => 'admin-comments',
				'for'  => $emails,
			);
		}
		return $items;
	}

	/**
	 * Whether the Status Desk Pro tab is shown. Also shown when the notes are hidden, so they can be shown again there.
	 *
	 * @return bool
	 */
	public static function tab_visible() {
		return ! defined( 'STATUS_DESK_PRO_VERSION' ) && current_user_can( 'manage_woocommerce' ) && (bool) apply_filters( 'status_desk_show_pro_notes', true );
	}

	/**
	 * Tab "Status Desk Pro": what the add-on does, with local example images.
	 *
	 * @return void
	 */
	public static function render_pro_tab() {
		if ( ! self::tab_visible() ) {
			return;
		}
		$features = array(
			array( 'controls-forward', __( 'Orders move on by themselves', 'status-desk' ), __( 'After a set time, for all orders or for one payment method. For example, Shipped orders become Completed after 14 days.', 'status-desk' ), 'pro-tab-auto.png', __( 'Automation in Status Desk Pro: the rule "Shipped → Completed after 14 days" switched on, and a ready-made rule to add', 'status-desk' ) ),
			array( 'email-alt', __( 'Team emails for each status', 'status-desk' ), __( 'The items, the address and your note, right away or once a day.', 'status-desk' ), 'pro-tab-team.png', __( 'A team email from Status Desk Pro: the order moved to Packed, with the status note and the items', 'status-desk' ) ),
			array( 'backup', __( 'Status history on every order', 'status-desk' ), __( 'Who moved an order, and when.', 'status-desk' ), 'pro-tab-history.png', __( 'Status history box on the order screen in Status Desk Pro', 'status-desk' ) ),
			array( 'flag', __( 'Late orders get flagged', 'status-desk' ), __( 'Set a time limit for each status.', 'status-desk' ), 'pro-tab-late.png', __( 'The orders list with Status Desk Pro: a Packed order marked late by 14 hours, and the view "Waiting too long"', 'status-desk' ) ),
			array( 'bank', __( 'Bank transfers in their own status', 'status-desk' ), __( 'A starting status for each payment method.', 'status-desk' ), 'pro-tab-bank.png', __( 'Payments in Status Desk Pro: new orders paid by bank transfer start in Awaiting transfer', 'status-desk' ) ),
			array( 'admin-comments', __( 'Status messages in My Account', 'status-desk' ), __( 'Fewer "Where is my order?" emails.', 'status-desk' ), 'pro-tab-account.png', __( 'An order in My Account with Status Desk Pro: the message of the status Awaiting transfer, with the payment reference', 'status-desk' ) ),
		);

		echo '<div class="sdesk-card sdesk-pro-hero">';
		echo '<p class="sdesk-pro-label"><span class="sdesk-pro-dot" aria-hidden="true"></span>' . esc_html__( 'Status Desk Pro', 'status-desk' ) . '</p>';
		echo '<h2>' . esc_html__( 'For shops where more than one person handles orders', 'status-desk' ) . '</h2>';
		echo '<p>' . esc_html__( 'Status Desk is complete on its own and stays free. Status Desk Pro is a separate add-on that runs next to it and also does this:', 'status-desk' ) . '</p>';
		echo '<p class="sdesk-pro-actions">';
		self::print_page_link( 'pro-tab', __( 'See plans and price', 'status-desk' ), true );
		if ( self::hidden_in_session( 'hide' ) ) {
			echo '<a class="sdesk-pro-hide" href="' . esc_url( self::task_url( 'show' ) ) . '">' . esc_html__( 'Show Pro notes again', 'status-desk' ) . '</a>';
		}
		echo '</p></div>';

		echo '<div class="sdesk-pro-features">';
		foreach ( $features as $feature ) {
			echo '<div class="sdesk-pro-feature"><span class="dashicons dashicons-' . esc_attr( $feature[0] ) . '" aria-hidden="true"></span>';
			echo '<h3>' . esc_html( $feature[1] ) . '</h3><p>' . esc_html( $feature[2] ) . '</p>';
			if ( '' !== $feature[3] ) {
				echo '<img src="' . esc_url( STATUS_DESK_URL . 'assets/images/' . $feature[3] ) . '" alt="' . esc_attr( $feature[4] ) . '" width="900" height="546" loading="lazy" decoding="async" />';
			}
			echo '</div>';
		}
		echo '</div>';
	}
}
