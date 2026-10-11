<?php
/**
 * Bootstrap.
 *
 * @package StatusDesk
 */

namespace StatusDesk;

defined( 'ABSPATH' ) || exit;

/**
 * Plugin bootstrap.
 */
class Plugin {
	/**
	 * Boot once WooCommerce is available.
	 *
	 * @return void
	 */
	public static function boot() {
		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action( 'admin_notices', array( __CLASS__, 'missing_woocommerce_notice' ) );
			return;
		}

		Migrations::run();
		add_action( 'switch_blog', array( Settings::class, 'flush_cache' ) );

		( new Status_Registry() )->init();
		( new Order_Behaviour() )->init();
		( new Emails() )->init();

		if ( is_admin() ) {
			( new Orders_List() )->init();
			( new Admin() )->init();
			add_filter( 'plugin_action_links_' . plugin_basename( STATUS_DESK_FILE ), array( __CLASS__, 'action_links' ) );
		}

		/**
		 * Fires after Status Desk has registered its hooks. Add-ons start here.
		 *
		 * @param string $version Plugin version.
		 * @param string $api     Extension API generation (STATUS_DESK_API).
		 */
		do_action( 'status_desk_loaded', STATUS_DESK_VERSION, STATUS_DESK_API );
	}

	/**
	 * Admin notice when WooCommerce is missing, on the Plugins screen only.
	 *
	 * WordPress already refuses to activate Status Desk without WooCommerce
	 * ("Requires Plugins"), so this shows only when WooCommerce went missing later.
	 *
	 * @return void
	 */
	public static function missing_woocommerce_notice() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || ! in_array( $screen->id, array( 'plugins', 'plugins-network' ), true ) || ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		echo '<div class="notice notice-error"><p><strong>' . esc_html__( 'Status Desk', 'status-desk' ) . '</strong>: ' . esc_html__( 'WooCommerce is required. Install and activate WooCommerce to use your order statuses; this message disappears once it is active.', 'status-desk' ) . '</p></div>';
	}

	/**
	 * "Settings" link on the Plugins screen.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public static function action_links( $links ) {
		$url = add_query_arg( array( 'page' => Admin::PAGE ), admin_url( 'admin.php' ) );
		array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'status-desk' ) . '</a>' );
		return $links;
	}
}
