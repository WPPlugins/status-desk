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
		add_filter( 'lang_dir_for_domain', array( __CLASS__, 'own_translations' ), 5, 3 );

		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action( 'admin_notices', array( __CLASS__, 'missing_woocommerce_notice' ) );
			return;
		}

		Migrations::run();
		add_action( 'switch_blog', array( Settings::class, 'flush_cache' ) );

		( new Status_Registry() )->init();
		( new Order_Behavior() )->init();
		( new Emails() )->init();

		if ( is_admin() ) {
			Pause::init();
			( new Orders_List() )->init();
			( new Admin() )->init();
			( new Pro_Notes() )->init();
			add_filter( 'plugin_action_links_' . plugin_basename( STATUS_DESK_FILE ), array( __CLASS__, 'action_links' ) );
			add_filter( 'plugin_row_meta', array( __CLASS__, 'row_meta' ), 10, 2 );
		}

		/**
		 * Fires after Status Desk has registered its hooks.
		 *
		 * @param string $version Plugin version.
		 * @param string $api     Extension API version (STATUS_DESK_API).
		 */
		do_action( 'status_desk_loaded', STATUS_DESK_VERSION, STATUS_DESK_API );
	}

	/**
	 * Admin notice when WooCommerce is missing, on the Plugins screen only.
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

	/**
	 * Support forum in the plugin's row, next to the plugin page from the Plugin URI header.
	 *
	 * @param mixed  $links Row links.
	 * @param string $file  Plugin file the row belongs to.
	 * @return mixed
	 */
	public static function row_meta( $links, $file ) {
		if ( is_array( $links ) && plugin_basename( STATUS_DESK_FILE ) === $file ) {
			$links[] = '<a href="' . esc_url( Admin::SUPPORT_URL ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Support forum', 'status-desk' ) . '</a>';
		}
		return $links;
	}

	/**
	 * The plugin's own languages folder for the `status-desk` text domain, used
	 * only while WordPress has no file of its own for the locale. A language
	 * pack in WP_LANG_DIR always wins.
	 *
	 * @param string|false $path   Folder WordPress found for the domain and locale, false for none.
	 * @param string       $domain Text domain.
	 * @param string       $locale Locale.
	 * @return string|false
	 */
	public static function own_translations( $path, $domain, $locale ) {
		if ( 'status-desk' !== $domain || ! is_string( $locale ) || 1 !== preg_match( '/^[a-z]{2,3}(_[A-Z]{2})?(_[a-z0-9]+)?$/', $locale ) ) {
			return $path;
		}

		if ( is_string( $path ) && '' !== $path && self::has_translation( $path, $locale ) ) {
			return $path;
		}

		$own = STATUS_DESK_PATH . 'languages/';

		return self::has_translation( $own, $locale ) ? $own : $path;
	}

	/**
	 * Whether a folder holds the plugin's translation for a locale (.mo or .l10n.php).
	 *
	 * @param string $dir    Folder.
	 * @param string $locale Locale.
	 * @return bool
	 */
	private static function has_translation( $dir, $locale ) {
		$dir = trailingslashit( $dir );

		return is_readable( $dir . 'status-desk-' . $locale . '.mo' ) || is_readable( $dir . 'status-desk-' . $locale . '.l10n.php' );
	}
}
