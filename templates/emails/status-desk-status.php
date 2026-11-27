<?php

defined( 'ABSPATH' ) || exit;

do_action( 'woocommerce_email_header', $email_heading, $email ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound

/* translators: %s: customer first name */
echo '<p>' . esc_html( '' !== (string) $order->get_billing_first_name() ? sprintf( __( 'Hi %s,', 'status-desk' ), $order->get_billing_first_name() ) : __( 'Hi there,', 'status-desk' ) ) . '</p>';
/* translators: 1: order number, 2: status label */
echo '<p>' . esc_html( sprintf( __( 'The status of your order #%1$s is now "%2$s".', 'status-desk' ), $order->get_order_number(), $status_label ) ) . '</p>';

if ( '' !== trim( (string) $status_message ) ) {
	echo wp_kses_post( wpautop( esc_html( $status_message ) ) );
}

do_action( 'woocommerce_email_order_details', $order, $sent_to_admin, $plain_text, $email ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
do_action( 'woocommerce_email_order_meta', $order, $sent_to_admin, $plain_text, $email ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
do_action( 'woocommerce_email_customer_details', $order, $sent_to_admin, $plain_text, $email ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound

if ( $additional_content ) {
	echo wp_kses_post( wpautop( wptexturize( $additional_content ) ) );
}

do_action( 'woocommerce_email_footer', $email ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
