<?php
/**
 * Customer email for one managed status.
 *
 * Loaded only when WooCommerce builds its mailer (WC_Email is available then).
 *
 * @package StatusDesk
 */

namespace StatusDesk;

defined( 'ABSPATH' ) || exit;

/**
 * Status email.
 */
class Status_Email extends \WC_Email {
	/**
	 * Managed status.
	 *
	 * @var array
	 */
	public $status = array();

	/**
	 * Send even if this email was already sent for the order (order action "Email the customer").
	 *
	 * @var bool
	 */
	public $force = false;

	/**
	 * This call is the background send of a queued email.
	 *
	 * @var bool
	 */
	public $queued = false;

	/**
	 * Whether the last trigger() sent the email.
	 *
	 * @var bool
	 */
	public $sent = false;

	/**
	 * Customer status emails sent in this request (all statuses).
	 *
	 * @var int
	 */
	private static $sent_now = 0;

	/**
	 * Emails sent right away in one request; more go out in the background
	 * (a bulk action on 100 orders would otherwise send 100 emails before the page loads).
	 */
	const SEND_NOW = 5;

	/**
	 * Constructor.
	 *
	 * @param array $status Managed status.
	 */
	public function __construct( array $status ) {
		$this->status         = $status;
		$this->id             = Emails::key( $status['slug'] );
		$this->customer_email = true;
		if ( property_exists( $this, 'email_group' ) ) { // @phpstan-ignore function.alreadyNarrowedType (WooCommerce versions before the email groups do not have this property.)
			$this->email_group = 'orders';
		}
		$this->template_base  = STATUS_DESK_PATH . 'templates/';
		$this->template_html  = 'emails/status-desk-status.php';
		$this->template_plain = 'emails/plain/status-desk-status.php';
		$this->placeholders   = array(
			'{order_date}'   => '',
			'{order_number}' => '',
			'{status}'       => $status['label'],
		);

		/* translators: %s: order status label */
		$this->title = sprintf( __( 'Order status: %s (customer)', 'status-desk' ), $status['label'] );
		/* translators: %s: order status label */
		$this->description = sprintf( __( 'Sent to the customer when their order moves to "%s". Added by Status Desk.', 'status-desk' ), $status['label'] );

		add_action( 'woocommerce_order_status_' . $status['slug'] . '_notification', array( $this, 'trigger' ), 10, 2 );

		parent::__construct();
	}

	/**
	 * Default subject.
	 *
	 * @return string
	 */
	public function get_default_subject() {
		return __( 'Your {site_title} order #{order_number} is now {status}', 'status-desk' );
	}

	/**
	 * Default heading.
	 *
	 * @return string
	 */
	public function get_default_heading() {
		return __( 'Your order is now {status}', 'status-desk' );
	}

	/**
	 * Default additional content.
	 *
	 * @return string
	 */
	public function get_default_additional_content() {
		return __( 'Thanks for shopping with us.', 'status-desk' );
	}

	/**
	 * Send the email.
	 *
	 * @param int            $order_id Order id.
	 * @param \WC_Order|bool $order    Order.
	 * @return void
	 */
	public function trigger( $order_id, $order = false ) {
		$this->sent = false;
		$this->setup_locale();

		if ( $order_id && ! $order instanceof \WC_Order ) {
			$order = wc_get_order( $order_id );
		}

		if ( $order instanceof \WC_Order ) {
			$created                              = $order->get_date_created();
			$this->object                         = $order;
			$this->placeholders['{order_date}']   = $created ? wc_format_datetime( $created ) : '';
			$this->placeholders['{order_number}'] = $order->get_order_number();
			$this->placeholders['{status}']       = $this->status['label'];
			$this->recipient                      = $order->get_billing_email();
		}

		/**
		 * Whether this status email should be sent for this order.
		 *
		 * Return false to skip it, e.g. when another plugin moved the order and sends its own email.
		 *
		 * @param bool      $send  Send the email.
		 * @param \WC_Order $order Order.
		 * @param \WC_Email $email This email.
		 */
		$send = $this->object ? (bool) apply_filters( 'status_desk_send_status_email', true, $this->object, $this ) : false;

		if ( $send && $this->is_enabled() && $this->get_recipient() ) {
			$this->deliver( $this->object );
		}

		$this->restore_locale();
	}

	/**
	 * Send now, send later (busy request) or skip (already sent for this order).
	 *
	 * @param \WC_Order $order Order.
	 * @return void
	 */
	private function deliver( $order ) {
		$slug    = $this->status['slug'];
		$sent_at = $this->force ? 0 : Emails::sent_at( $order, $slug );
		if ( $sent_at && ! empty( Settings::flag( 'customer_email_once' ) ) ) {
			$order->add_order_note(
				sprintf(
					/* translators: 1: order status label, 2: date and time */
					__( 'Status Desk: the "%1$s" email was not sent to the customer again (already sent on %2$s). Use "Email the customer" in the order actions to send it anyway.', 'status-desk' ),
					$this->status['label'],
					wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $sent_at )
				)
			);
			return;
		}

		if ( ! $this->force && ! $this->queued && self::$sent_now >= self::SEND_NOW && function_exists( 'as_enqueue_async_action' ) ) {
			as_enqueue_async_action( Emails::QUEUE_HOOK, array( $order->get_id(), $slug ), 'status-desk' );
			return;
		}

		if ( ! $this->queued ) {
			++self::$sent_now;
		}
		if ( $this->send( $this->get_recipient(), $this->get_subject(), $this->get_content(), $this->get_headers(), $this->get_attachments() ) ) {
			$this->sent = true;
			Emails::mark_sent( $order, $slug );
		}
	}

	/**
	 * Reset the per-request counter (tests).
	 *
	 * @return void
	 */
	public static function reset_counter() {
		self::$sent_now = 0;
	}

	/**
	 * Template arguments.
	 *
	 * @param bool $plain Plain text.
	 * @return array
	 */
	private function template_args( $plain ) {
		$status = Settings::status( $this->status['slug'] );

		/**
		 * Filter the status message printed in the customer email (plain text, empty for none).
		 *
		 * @param string         $message Message.
		 * @param array          $status  Managed status.
		 * @param \WC_Order|null $order   Order (null in some previews).
		 * @param \WC_Email      $email   This email.
		 */
		$message = (string) apply_filters( 'status_desk_email_status_message', '', null !== $status ? $status : $this->status, $this->object instanceof \WC_Order ? $this->object : null, $this );

		return array(
			'order'              => $this->object,
			'email_heading'      => $this->get_heading(),
			'additional_content' => $this->get_additional_content(),
			'status_label'       => $this->status['label'],
			'status_message'     => $message,
			'sent_to_admin'      => false,
			'plain_text'         => $plain,
			'email'              => $this,
		);
	}

	/**
	 * HTML content.
	 *
	 * @return string
	 */
	public function get_content_html() {
		return wc_get_template_html( $this->template_html, $this->template_args( false ), '', $this->template_base );
	}

	/**
	 * Plain content.
	 *
	 * @return string
	 */
	public function get_content_plain() {
		return wc_get_template_html( $this->template_plain, $this->template_args( true ), '', $this->template_base );
	}
}
