<?php

namespace StatusDesk;

defined( 'ABSPATH' ) || exit;

class Status_Email extends \WC_Email {
	public $status = array();

	public $force = false;

	public $queued = false;

	public $sent = false;

	private static $sent_now = 0;

	const SEND_NOW = 5;

	public function __construct( array $status ) {
		$this->status         = $status;
		$this->id             = Emails::key( $status['slug'] );
		$this->customer_email = true;
		if ( property_exists( $this, 'email_group' ) ) { // @phpstan-ignore function.alreadyNarrowedType (property depends on the WooCommerce version.)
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

	public function get_default_subject() {
		return __( 'Your {site_title} order #{order_number} is now {status}', 'status-desk' );
	}

	public function get_default_heading() {
		return __( 'Your order is now {status}', 'status-desk' );
	}

	public function get_default_additional_content() {
		return __( 'Thanks for shopping with us.', 'status-desk' );
	}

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

		$send = $this->object ? (bool) apply_filters( 'status_desk_send_status_email', true, $this->object, $this ) : false;

		if ( $send && $this->is_enabled() && $this->get_recipient() ) {
			$this->deliver( $this->object );
		}

		$this->restore_locale();
	}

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

	public function send_test( $to, $order ) {
		$this->setup_locale();
		$created                              = $order->get_date_created();
		$this->object                         = $order;
		$this->placeholders['{order_date}']   = $created ? wc_format_datetime( $created ) : '';
		$this->placeholders['{order_number}'] = $order->get_order_number();
		$this->placeholders['{status}']       = $this->status['label'];
		$this->recipient                      = $to;
		/* translators: %s: email subject */
		$subject = sprintf( __( '[Test] %s', 'status-desk' ), $this->get_subject() );
		$sent    = (bool) $this->send( $to, $subject, $this->get_content(), $this->get_headers(), $this->get_attachments() );
		$this->restore_locale();
		return $sent;
	}

	public static function reset_counter() {
		self::$sent_now = 0;
	}

	private function template_args( $plain ) {
		$status = Settings::status( $this->status['slug'] );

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

	public function get_content_html() {
		return wc_get_template_html( $this->template_html, $this->template_args( false ), '', $this->template_base );
	}

	public function get_content_plain() {
		return wc_get_template_html( $this->template_plain, $this->template_args( true ), '', $this->template_base );
	}
}
