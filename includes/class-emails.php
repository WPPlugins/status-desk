<?php
/**
 * Registers one customer email per managed status.
 *
 * @package StatusDesk
 */

namespace StatusDesk;

defined( 'ABSPATH' ) || exit;

/**
 * Email registration.
 */
class Emails {
	/**
	 * Number of distinct email classes (see class-status-email-slots.php).
	 */
	const SLOTS = 40;

	/**
	 * Order action (order screen) that sends the customer email of the current status again.
	 */
	const RESEND_ACTION = 'sdesk_resend_status_email';

	/**
	 * Action Scheduler hook that sends a queued customer email.
	 */
	const QUEUE_HOOK = 'status_desk_send_status_email_later';

	/**
	 * Order meta: status slug => time the customer email of that status was sent.
	 */
	const SENT_META = '_status_desk_emailed';

	/**
	 * Orders whose status changed in this request.
	 *
	 * @var array<int,bool>
	 */
	private static $changed_now = array();

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function init() {
		add_filter( 'woocommerce_email_classes', array( $this, 'register_emails' ), 20 );
		add_filter( 'woocommerce_email_actions', array( $this, 'register_actions' ), 20 );
		add_action( 'woocommerce_email', array( $this, 'hook_core_emails' ), 20 );
		add_filter( 'woocommerce_order_actions', array( $this, 'order_actions' ), 20, 2 );
		add_action( 'woocommerce_order_action_' . self::RESEND_ACTION, array( $this, 'resend' ) );
		add_action( self::QUEUE_HOOK, array( __CLASS__, 'send_queued' ), 10, 2 );
		add_action( 'woocommerce_order_status_changed', array( __CLASS__, 'remember_change' ), 10, 1 );
	}

	/**
	 * Hooks WooCommerce emails to transitions into and out of managed statuses.
	 *
	 * @param \WC_Emails $mailer Mailer.
	 * @return void
	 */
	public function hook_core_emails( $mailer ) {
		if ( ! is_object( $mailer ) || empty( $mailer->emails ) || ! is_array( $mailer->emails ) ) {
			return;
		}

		foreach ( self::core_email_map() as $hook => $email_ids ) {
			foreach ( $email_ids as $email_id ) {
				if ( empty( $mailer->emails[ $email_id ] ) ) {
					continue;
				}
				$callback = array( $mailer->emails[ $email_id ], 'trigger' );
				if ( ! has_action( $hook . '_notification', $callback ) ) {
					add_action( $hook . '_notification', $callback, 10, 2 );
				}
			}
		}
	}

	/**
	 * Transition hook (without _notification) => WooCommerce email class ids.
	 *
	 * @return array
	 */
	public static function core_email_map() {
		static $built = array();
		$revision     = Settings::revision();
		if ( isset( $built[ $revision ] ) ) {
			/** This filter is documented below. */
			return (array) apply_filters( 'status_desk_core_email_map', $built[ $revision ] );
		}

		$map    = array();
		$wanted = self::wanted();

		$statuses = Settings::statuses();
		$placed   = Settings::new_order_statuses();
		$awaiting = array_diff( array_keys( $statuses ), $placed );

		// Sources that mean "the order was not placed/paid yet".
		$sources = array_merge( array( 'pending', 'failed' ), $awaiting );

		foreach ( $placed as $slug ) {
			$own_customer  = isset( $wanted[ $slug ] ) && in_array( 'customer', $wanted[ $slug ], true );
			$customer_core = ! empty( $statuses[ $slug ]['is_paid'] ) ? 'WC_Email_Customer_Processing_Order' : 'WC_Email_Customer_On_Hold_Order';
			foreach ( $sources as $from ) {
				$map[ 'woocommerce_order_status_' . $from . '_to_' . $slug ] = $own_customer ? array( 'WC_Email_New_Order' ) : array( 'WC_Email_New_Order', $customer_core );
			}
		}

		foreach ( $awaiting as $slug ) {
			$own_customer = isset( $wanted[ $slug ] ) && in_array( 'customer', $wanted[ $slug ], true );
			foreach ( array( 'pending', 'failed' ) as $from ) {
				$map[ 'woocommerce_order_status_' . $from . '_to_' . $slug ] = $own_customer ? array( 'WC_Email_New_Order' ) : array( 'WC_Email_New_Order', 'WC_Email_Customer_On_Hold_Order' );
			}
			$map[ 'woocommerce_order_status_' . $slug . '_to_processing' ] = array( 'WC_Email_New_Order', 'WC_Email_Customer_Processing_Order' );
			$map[ 'woocommerce_order_status_' . $slug . '_to_on-hold' ]    = array( 'WC_Email_New_Order', 'WC_Email_Customer_On_Hold_Order' );
			$map[ 'woocommerce_order_status_' . $slug . '_to_completed' ]  = array( 'WC_Email_New_Order' ); // Core sends "completed" on any transition.
		}

		$built = array( $revision => $map );

		/**
		 * Filter which WooCommerce emails are sent on transitions into and out of managed statuses.
		 *
		 * @param array $map Transition hook => email class ids.
		 */
		return (array) apply_filters( 'status_desk_core_email_map', $map );
	}

	/**
	 * Email id (also the settings section id) of the customer email of a status.
	 *
	 * @param string $slug Status slug.
	 * @return string
	 */
	public static function key( $slug ) {
		return 'sdesk_customer_' . sanitize_key( $slug );
	}

	/**
	 * Settings URL of an email in WooCommerce.
	 *
	 * @param string $email_id Email id, e.g. from key().
	 * @return string
	 */
	public static function settings_url( $email_id ) {
		return add_query_arg(
			array(
				'page'    => 'wc-settings',
				'tab'     => 'email',
				'section' => sanitize_key( $email_id ),
			),
			admin_url( 'admin.php' )
		);
	}

	/**
	 * Whether an email is switched on in WooCommerce → Settings → Emails.
	 *
	 * @param string $email_id Email id.
	 * @return bool
	 */
	public static function is_switched_on( $email_id ) {
		$settings = get_option( 'woocommerce_' . sanitize_key( $email_id ) . '_settings', array() );
		return ! is_array( $settings ) || ! isset( $settings['enabled'] ) || 'yes' === $settings['enabled'];
	}

	/**
	 * Statuses with the customer email switched on.
	 *
	 * @return array slug => array( 'customer' )
	 */
	public static function wanted() {
		$wanted = array();
		foreach ( Settings::statuses() as $status ) {
			if ( ! empty( $status['email_customer'] ) ) {
				$wanted[ $status['slug'] ] = array( 'customer' );
			}
		}
		return $wanted;
	}

	/**
	 * Whether a customer email of this status was already sent for this order.
	 *
	 * @param \WC_Order $order Order.
	 * @param string    $slug  Status slug.
	 * @return int Time it was sent (0 = never).
	 */
	public static function sent_at( $order, $slug ) {
		$sent = $order->get_meta( self::SENT_META, true );
		return is_array( $sent ) && isset( $sent[ $slug ] ) ? absint( $sent[ $slug ] ) : 0;
	}

	/**
	 * Stores when the customer email of this status was sent, without a full order save.
	 *
	 * @param \WC_Order $order Order.
	 * @param string    $slug  Status slug.
	 * @return void
	 */
	public static function mark_sent( $order, $slug ) {
		$sent          = $order->get_meta( self::SENT_META, true );
		$sent          = is_array( $sent ) ? $sent : array();
		$sent[ $slug ] = time();
		$order->update_meta_data( self::SENT_META, $sent );
		add_filter( 'woocommerce_orders_table_datastore_should_save_after_meta_change', array( __CLASS__, 'no_order_save' ), PHP_INT_MAX );
		try {
			$order->save_meta_data();
		} finally {
			remove_filter( 'woocommerce_orders_table_datastore_should_save_after_meta_change', array( __CLASS__, 'no_order_save' ), PHP_INT_MAX );
		}
	}

	/**
	 * Filter callback that skips the full order save after a meta change.
	 *
	 * @return bool
	 */
	public static function no_order_save() {
		return false;
	}

	/**
	 * "Email the customer: <status>" in the order actions of the order screen.
	 *
	 * @param array          $actions Actions.
	 * @param \WC_Order|null $order   Order (WooCommerce 8.7+ passes it).
	 * @return array
	 */
	public function order_actions( $actions, $order = null ) {
		if ( ! is_array( $actions ) ) {
			return $actions;
		}
		if ( ! $order instanceof \WC_Order ) {
			global $theorder;
			$order = $theorder instanceof \WC_Order ? $theorder : null;
		}
		if ( ! $order instanceof \WC_Order ) {
			return $actions;
		}
		$slug   = $order->get_status();
		$status = Settings::status( $slug );
		if ( null === $status || empty( $status['email_customer'] ) || ! self::is_switched_on( self::key( $slug ) ) ) {
			return $actions;
		}
		/* translators: %s: order status label */
		$actions[ self::RESEND_ACTION ] = sprintf( __( 'Email the customer: %s', 'status-desk' ), $status['label'] );
		return $actions;
	}

	/**
	 * Order action: send the customer email of the current status (also when it was sent before).
	 *
	 * @param \WC_Order $order Order.
	 * @return void
	 */
	public function resend( $order ) {
		if ( ! $order instanceof \WC_Order || ! current_user_can( 'edit_shop_orders' ) ) {
			return;
		}
		// Skip when the status changed in the same save.
		if ( isset( self::$changed_now[ $order->get_id() ] ) ) {
			$order->add_order_note( __( 'Status Desk: "Email the customer" was not sent because the status was changed in the same save. Choose the action again if the customer should get the email of the new status a second time.', 'status-desk' ), 0, true );
			return;
		}
		$email = self::email_object( self::key( $order->get_status() ) );
		if ( $email instanceof Status_Email ) {
			$email->force = true;
			$email->trigger( $order->get_id(), $order );
			$email->force = false;
			$status       = Settings::status( $order->get_status() );
			$label        = $status ? $status['label'] : $order->get_status();
			if ( $email->sent ) {
				/* translators: %s: order status label */
				$note = sprintf( __( 'Status Desk: the "%s" email was sent to the customer from the order actions.', 'status-desk' ), $label );
			} else {
				/* translators: %s: order status label */
				$note = sprintf( __( 'Status Desk: the "%s" email could not be sent to the customer (check the billing email and that the email is switched on).', 'status-desk' ), $label );
			}
			$order->add_order_note( $note, 0, true );
		}
	}

	/**
	 * Remember orders whose status changed in this request (order action "Email the customer").
	 *
	 * @param int $order_id Order id.
	 * @return void
	 */
	public static function remember_change( $order_id ) {
		self::$changed_now[ absint( $order_id ) ] = true;
	}

	/**
	 * Background send (Action Scheduler) of a customer email queued during a busy request.
	 *
	 * @param int    $order_id Order id.
	 * @param string $slug     Status slug the order moved to.
	 * @return void
	 */
	public static function send_queued( $order_id, $slug ) {
		$order = wc_get_order( absint( $order_id ) );
		$slug  = sanitize_key( (string) $slug );
		// Send only while the order still has this status.
		if ( ! $order instanceof \WC_Order || $order->get_status() !== $slug ) {
			return;
		}
		$email = self::email_object( self::key( $slug ) );
		if ( $email instanceof Status_Email ) {
			$email->queued = true;
			$email->trigger( $order->get_id(), $order );
			$email->queued = false;
		}
	}

	/**
	 * A registered WooCommerce email object by id.
	 *
	 * @param string $email_id Email id.
	 * @return \WC_Email|null
	 */
	private static function email_object( $email_id ) {
		if ( ! function_exists( 'WC' ) ) {
			return null;
		}
		$emails = WC()->mailer()->get_emails();
		return isset( $emails[ $email_id ] ) && $emails[ $email_id ] instanceof \WC_Email ? $emails[ $email_id ] : null;
	}

	/**
	 * Adds the status email objects to WooCommerce.
	 *
	 * @param array $emails Email objects keyed by class/id.
	 * @return array
	 */
	public function register_emails( $emails ) {
		if ( ! is_array( $emails ) || ! class_exists( '\WC_Email' ) ) {
			return $emails;
		}

		require_once STATUS_DESK_PATH . 'includes/class-status-email.php';
		require_once STATUS_DESK_PATH . 'includes/class-status-email-slots.php';

		$slot = 0;
		foreach ( array_keys( self::wanted() ) as $slug ) {
			$status = Settings::status( $slug );
			if ( null === $status ) {
				continue;
			}
			++$slot;
			$class = __NAMESPACE__ . '\\Status_Email_Slot_' . $slot;
			if ( $slot > self::SLOTS || ! class_exists( $class ) ) {
				$class = __NAMESPACE__ . '\\Status_Email';
			}
			$emails[ self::key( $slug ) ] = new $class( $status );
		}

		return $emails;
	}

	/**
	 * Let WooCommerce fire `woocommerce_order_status_{slug}_notification` for managed statuses.
	 *
	 * @param array $actions Email actions.
	 * @return array
	 */
	public function register_actions( $actions ) {
		if ( ! is_array( $actions ) ) {
			return $actions;
		}

		foreach ( array_keys( self::wanted() ) as $slug ) {
			$actions[] = 'woocommerce_order_status_' . $slug;
		}
		foreach ( array_keys( self::core_email_map() ) as $hook ) {
			$actions[] = $hook;
		}

		return array_values( array_unique( $actions ) );
	}
}
