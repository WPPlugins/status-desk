<?php

namespace StatusDesk;

defined( 'ABSPATH' ) || exit;

final class Feedback {

	const SINCE = 'status_desk_feedback_since';

	const USER_META = 'status_desk_feedback';

	const WAIT = 1209600;

	const SNOOZE = 2592000;

	const ENDPOINT = 'https://wedoingood.com/wp-json/wdg-feedback/v1/answers';

	const REVIEW_URL = 'https://wordpress.org/support/plugin/status-desk/reviews/#new-post';

	const SUPPORT_URL = 'https://wordpress.org/support/plugin/status-desk/';

	const PRO_SUPPORT_URL = 'https://wedoingood.com/support/';

	const PRIVACY_URL = 'https://wedoingood.com/privacy-policy/';

	const REASONS = array( 'temporary', 'not-working', 'broke', 'feature', 'setup', 'other-plugin', 'price', 'not-needed', 'other' );

	public static function init() {
		add_action( 'admin_init', array( __CLASS__, 'remember_start' ) );
		add_action( 'admin_notices', array( __CLASS__, 'print_card' ) );
		add_filter( 'admin_footer_text', array( __CLASS__, 'footer_text' ), 20 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ), 20 );
		add_action( 'admin_post_status_desk_rate', array( __CLASS__, 'handle_rate' ) );
		add_action( 'admin_post_status_desk_feedback', array( __CLASS__, 'handle_feedback' ) );
	}

	public static function name() {
		return __( 'Status Desk', 'status-desk' );
	}

	public static function remember_start() {
		if ( false === get_option( self::SINCE, false ) ) {
			add_option( self::SINCE, time() );
		}
	}

	public static function own_screen() {
		global $plugin_page;
		$page = is_string( $plugin_page ) ? $plugin_page : '';
		return 'status-desk' === $page || 0 === strpos( $page, 'status-desk-' );
	}

	public static function state() {
		$state = get_user_meta( get_current_user_id(), self::USER_META, true );
		return is_array( $state ) ? $state : array();
	}

	public static function should_ask() {
		if ( ! self::own_screen() || ! current_user_can( 'manage_woocommerce' ) ) {
			return false;
		}
		if ( ! apply_filters( 'status_desk_ask_for_review', true ) ) {
			return false;
		}
		$since = (int) get_option( self::SINCE, 0 );
		if ( $since <= 0 || time() - $since < self::WAIT ) {
			return false;
		}
		$state = self::state();
		if ( ! empty( $state['done'] ) ) {
			return false;
		}
		return empty( $state['later'] ) || time() >= (int) $state['later'];
	}

	public static function task_url( $task ) {
		return wp_nonce_url(
			add_query_arg(
				array(
					'action' => 'status_desk_rate',
					'task'   => $task,
				),
				admin_url( 'admin-post.php' )
			),
			'status_desk_rate'
		);
	}

	public static function print_card() {
		if ( ! self::should_ask() ) {
			return;
		}
		$name   = self::name();
		$review = self::task_url( 'review' );
		/* translators: %s: plugin name. */
		$label = sprintf( __( 'Rate %s on WordPress.org (opens in a new tab)', 'status-desk' ), $name );
		echo '<div class="notice is-dismissible sdesk-rate" data-later="' . esc_url( self::task_url( 'later' ) ) . '">';
		/* translators: %s: plugin name. */
		echo '<h2>' . esc_html( sprintf( __( 'Thank you so much for using %s!', 'status-desk' ), $name ) ) . '</h2>';
		echo '<p>' . esc_html__( 'We’re truly very, very, very happy. If you have a minute, please rate it — that would make us even happier', 'status-desk' ) . ' <span class="sdesk-rate-heart" aria-hidden="true"></span></p>';
		echo '<p class="sdesk-rate-act">';
		echo '<a class="sdesk-rate-stars sdesk-rate-go" href="' . esc_url( $review ) . '" target="_blank" rel="noopener" aria-label="' . esc_attr( $label ) . '"><span></span><span></span><span></span><span></span><span></span></a>';
		echo '<a class="button button-primary sdesk-rate-go" href="' . esc_url( $review ) . '" target="_blank" rel="noopener">' . esc_html__( 'Leave a review', 'status-desk' ) . '<span class="screen-reader-text"> ' . esc_html__( '(opens in a new tab)', 'status-desk' ) . '</span></a>';
		echo '<a class="sdesk-rate-link" href="' . esc_url( self::task_url( 'later' ) ) . '">' . esc_html__( 'Later', 'status-desk' ) . '</a>';
		echo '<a class="sdesk-rate-link" href="' . esc_url( self::task_url( 'never' ) ) . '">' . esc_html__( 'Don’t ask again', 'status-desk' ) . '</a>';
		echo '</p></div>';
	}

	public static function footer_text( $text ) {
		if ( ! self::own_screen() || ! current_user_can( 'manage_woocommerce' ) ) {
			return $text;
		}
		$state = self::state();
		if ( isset( $state['done'] ) && 'review' === $state['done'] ) {
			return $text;
		}
		$name = self::name();
		/* translators: %s: plugin name. */
		$label = sprintf( __( 'Rate %s on WordPress.org (opens in a new tab)', 'status-desk' ), $name );
		/* translators: %s: plugin name. */
		return '<span class="sdesk-rate-footer">' . esc_html( sprintf( __( 'Rate %s', 'status-desk' ), $name ) ) . ' <a href="' . esc_url( self::REVIEW_URL ) . '" target="_blank" rel="noopener" aria-label="' . esc_attr( $label ) . '">&#9733;&#9733;&#9733;&#9733;&#9733;</a></span>';
	}

	private static function save( $task ) {
		$state = self::state();
		if ( 'later' === $task ) {
			$state['later'] = time() + self::SNOOZE;
		} elseif ( in_array( $task, array( 'review', 'never' ), true ) ) {
			$state['done'] = $task;
		} else {
			return false;
		}
		update_user_meta( get_current_user_id(), self::USER_META, $state );
		return true;
	}

	public static function allow_review_host( $hosts ) {
		$hosts[] = 'wordpress.org';
		return $hosts;
	}

	public static function handle_rate() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'status-desk' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'status_desk_rate' );
		$task = isset( $_GET['task'] ) ? sanitize_key( wp_unslash( $_GET['task'] ) ) : '';
		self::save( $task );
		if ( 'review' === $task ) {
			add_filter( 'allowed_redirect_hosts', array( __CLASS__, 'allow_review_host' ) );
			wp_safe_redirect( self::REVIEW_URL );
			exit;
		}
		if ( 'fetch' === ( isset( $_GET['via'] ) ? sanitize_key( wp_unslash( $_GET['via'] ) ) : '' ) ) {
			wp_send_json_success();
		}
		$back = wp_get_referer();
		wp_safe_redirect( $back ? $back : admin_url() );
		exit;
	}

	public static function plugins() {
		$list = array(
			array(
				'plugin'  => plugin_basename( STATUS_DESK_FILE ),
				'slug'    => 'status-desk',
				'name'    => self::name(),
				'version' => STATUS_DESK_VERSION,
				'kind'    => 'free',
				'support' => self::SUPPORT_URL,
			),
		);
		foreach ( (array) apply_filters( 'status_desk_feedback_plugins', array() ) as $row ) {
			if ( ! is_array( $row ) || empty( $row['plugin'] ) || empty( $row['slug'] ) || empty( $row['name'] ) ) {
				continue;
			}
			$list[] = array(
				'plugin'  => (string) $row['plugin'],
				'slug'    => sanitize_key( (string) $row['slug'] ),
				'name'    => (string) $row['name'],
				'version' => isset( $row['version'] ) ? (string) $row['version'] : '',
				'kind'    => 'pro',
				'support' => isset( $row['support'] ) ? (string) $row['support'] : self::PRO_SUPPORT_URL,
			);
		}
		$out = array();
		foreach ( $list as $row ) {
			if ( current_user_can( 'deactivate_plugin', $row['plugin'] ) ) {
				$out[ $row['plugin'] ] = $row;
			}
		}
		return $out;
	}

	private static function reasons() {
		return array(
			array(
				'key'  => 'temporary',
				'icon' => 'clock',
				'text' => __( 'Just for a while', 'status-desk' ),
				'send' => false,
			),
			array(
				'key'   => 'not-working',
				'icon'  => 'cross',
				'text'  => __( 'Doesn’t work as I need', 'status-desk' ),
				'field' => __( 'What did you expect?', 'status-desk' ),
			),
			array(
				'key'   => 'broke',
				'icon'  => 'alert',
				'text'  => __( 'Broke something', 'status-desk' ),
				'field' => __( 'What broke?', 'status-desk' ),
				'help'  => true,
			),
			array(
				'key'   => 'feature',
				'icon'  => 'plus',
				'text'  => __( 'Missing a feature', 'status-desk' ),
				'field' => __( 'Which feature?', 'status-desk' ),
			),
			array(
				'key'   => 'setup',
				'icon'  => 'gear',
				'text'  => __( 'Hard to set up', 'status-desk' ),
				'field' => __( 'Where did you get stuck?', 'status-desk' ),
			),
			array(
				'key'   => 'other-plugin',
				'icon'  => 'swap',
				'text'  => __( 'Found another plugin', 'status-desk' ),
				'field' => __( 'Which one?', 'status-desk' ),
			),
			array(
				'key'   => 'price',
				'icon'  => 'tag',
				'text'  => _x( 'Price', 'reason for turning the plugin off', 'status-desk' ),
				'field' => __( 'What price would feel fair?', 'status-desk' ),
				'pro'   => true,
			),
			array(
				'key'  => 'not-needed',
				'icon' => 'check',
				'text' => __( 'Don’t need it now', 'status-desk' ),
			),
			array(
				'key'   => 'other',
				'icon'  => 'chat',
				'text'  => _x( 'Other', 'reason for turning the plugin off', 'status-desk' ),
				'field' => __( 'Tell us more', 'status-desk' ),
				'wide'  => true,
			),
		);
	}

	public static function enqueue( $hook ) {
		if ( self::own_screen() && current_user_can( 'manage_woocommerce' ) ) {
			wp_enqueue_style( 'status-desk-feedback', STATUS_DESK_URL . 'assets/css/feedback.css', array(), STATUS_DESK_VERSION );
			if ( self::should_ask() ) {
				wp_enqueue_script( 'status-desk-rate', STATUS_DESK_URL . 'assets/js/rate.js', array(), STATUS_DESK_VERSION, true );
				wp_localize_script(
					'status-desk-rate',
					'statusDeskRate',
					array(
						'box' => 'sdesk-rate',
					)
				);
			}
		}
		if ( 'plugins.php' !== $hook ) {
			return;
		}
		$plugins = self::plugins();
		if ( empty( $plugins ) ) {
			return;
		}
		$user    = wp_get_current_user();
		$chained = (bool) apply_filters( 'status_desk_feedback_chained', false );
		$rows    = array();
		foreach ( $plugins as $row ) {
			$rows[] = array(
				'plugin'  => $row['plugin'],
				'kind'    => $row['kind'],
				'support' => $row['support'],
				'chained' => $chained && 'free' === $row['kind'],
				/* translators: %s: plugin name. */
				'intro'   => sprintf( __( 'Please tell us why you’re turning off %s', 'status-desk' ), $row['name'] ),
			);
		}
		wp_enqueue_style( 'status-desk-feedback', STATUS_DESK_URL . 'assets/css/feedback.css', array(), STATUS_DESK_VERSION );
		wp_enqueue_script( 'status-desk-feedback', STATUS_DESK_URL . 'assets/js/feedback.js', array(), STATUS_DESK_VERSION, true );
		wp_localize_script(
			'status-desk-feedback',
			'statusDeskFeedback',
			array(
				'url'     => admin_url( 'admin-post.php' ),
				'nonce'   => wp_create_nonce( 'status_desk_feedback' ),
				'css'     => 'sdesk-fb',
				'plugins' => $rows,
				'reasons' => self::reasons(),
				'privacy' => self::PRIVACY_URL,
				'text'    => array(
					'title'   => __( 'We’re really sad something went wrong', 'status-desk' ),
					'help'    => __( 'Sorry about that! Tell us what happened and we’ll help you fix it.', 'status-desk' ),
					'helpGo'  => __( 'Get help', 'status-desk' ),
					/* translators: %s: email address. */
					'reply'   => is_email( $user->user_email ) ? sprintf( __( 'You may reply to me at %s', 'status-desk' ), $user->user_email ) : '',
					'sends'   => __( 'Sends your answer and version numbers to wedoingood.com, not your site address.', 'status-desk' ),
					'privacy' => __( 'Privacy', 'status-desk' ),
					'skip'    => __( 'Skip & turn off', 'status-desk' ),
					'cancel'  => __( 'Cancel', 'status-desk' ),
					'send'    => __( 'Send & turn off', 'status-desk' ),
					'off'     => __( 'Turn off', 'status-desk' ),
					'sending' => __( 'Sending…', 'status-desk' ),
					'newTab'  => __( '(opens in a new tab)', 'status-desk' ),
				),
			)
		);
	}

	public static function handle_feedback() {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			wp_send_json_error( null, 403 );
		}
		check_admin_referer( 'status_desk_feedback' );
		$plugin  = isset( $_POST['plugin'] ) ? sanitize_text_field( wp_unslash( $_POST['plugin'] ) ) : '';
		$plugins = self::plugins();
		if ( ! isset( $plugins[ $plugin ] ) ) {
			wp_send_json_error( null, 403 );
		}
		$row    = $plugins[ $plugin ];
		$reason = isset( $_POST['reason'] ) ? sanitize_key( wp_unslash( $_POST['reason'] ) ) : '';
		if ( 'temporary' === $reason || ! in_array( $reason, self::REASONS, true ) || ( 'price' === $reason && 'pro' !== $row['kind'] ) ) {
			wp_send_json_error( null, 400 );
		}
		$details = isset( $_POST['details'] ) ? sanitize_textarea_field( wp_unslash( $_POST['details'] ) ) : '';
		$details = function_exists( 'mb_substr' ) ? mb_substr( $details, 0, 1000 ) : substr( $details, 0, 1000 );
		$reply   = isset( $_POST['reply'] ) ? sanitize_key( wp_unslash( $_POST['reply'] ) ) : '';
		$email   = '';
		if ( '1' === $reply ) {
			$user  = wp_get_current_user();
			$email = is_email( $user->user_email ) ? $user->user_email : '';
		}
		$body     = array(
			'plugin'       => $row['slug'],
			'kind'         => $row['kind'],
			'version'      => $row['version'],
			'free_version' => STATUS_DESK_VERSION,
			'reason'       => $reason,
			'details'      => $details,
			'email'        => $email,
			'wp'           => get_bloginfo( 'version' ),
			'wc'           => defined( 'WC_VERSION' ) ? (string) WC_VERSION : '',
			'php'          => PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION,
			'locale'       => get_user_locale(),
		);
		$response = wp_remote_post(
			self::ENDPOINT,
			array(
				'timeout'     => 5,
				'redirection' => 0,
				'user-agent'  => 'status-desk/' . STATUS_DESK_VERSION,
				'headers'     => array( 'Content-Type' => 'application/json' ),
				'body'        => wp_json_encode( $body ),
				'data_format' => 'body',
			)
		);
		$code     = is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );
		wp_send_json_success( array( 'sent' => $code >= 200 && $code < 300 ) );
	}
}
