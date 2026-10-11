<?php
/**
 * Customer order status email (plain text).
 *
 * Override by copying to yourtheme/woocommerce/emails/plain/status-desk-status.php.
 *
 * @package StatusDesk
 * @var WC_Order $order
 * @var string   $email_heading
 * @var string   $additional_content
 * @var string   $status_label
 * @var string   $status_message
 * @var bool     $sent_to_admin
 * @var bool     $plain_text
 * @var WC_Email $email
 */

defined( 'ABSPATH' ) || exit;

echo "=================================================================\n";
echo esc_html( wp_strip_all_tags( $email_heading ) ) . "\n";
echo "=================================================================\n\n";

/* translators: %s: customer first name */
echo esc_html( '' !== (string) $order->get_billing_first_name() ? sprintf( __( 'Hi %s,', 'status-desk' ), $order->get_billing_first_name() ) : __( 'Hi there,', 'status-desk' ) ) . "\n\n";
/* translators: 1: order number, 2: status label */
echo esc_html( sprintf( __( 'The status of your order #%1$s is now "%2$s".', 'status-desk' ), $order->get_order_number(), $status_label ) ) . "\n\n";

if ( '' !== trim( (string) $status_message ) ) {
	echo esc_html( $status_message ) . "\n\n";
}

do_action( 'woocommerce_email_order_details', $order, $sent_to_admin, $plain_text, $email ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core WooCommerce email hook.
echo "\n----------------------------------------\n\n";
do_action( 'woocommerce_email_order_meta', $order, $sent_to_admin, $plain_text, $email ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core WooCommerce email hook.
do_action( 'woocommerce_email_customer_details', $order, $sent_to_admin, $plain_text, $email ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core WooCommerce email hook.

if ( $additional_content ) {
	echo "\n" . esc_html( wp_strip_all_tags( wptexturize( $additional_content ) ) ) . "\n";
}

echo "\n----------------------------------------\n\n";
echo wp_kses_post( apply_filters( 'woocommerce_email_footer_text', get_option( 'woocommerce_email_footer_text' ) ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core WooCommerce email hook.
