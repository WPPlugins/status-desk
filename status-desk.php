<?php
/**
 * Plugin Name:          Status Desk – Custom Order Statuses for WooCommerce
 * Plugin URI:           https://wordpress.org/plugins/status-desk/
 * Description:          Create custom WooCommerce order statuses with colors, icons, one-click next-status buttons, bulk actions and customer emails. Import statuses from other plugins. Statuses that are still used by orders can never be deleted by accident.
 * Version:              1.6.3
 * Requires at least:    6.6
 * Requires PHP:         7.4
 * Requires Plugins:     woocommerce
 * WC requires at least: 9.6
 * WC tested up to:      11.1
 * Author:               wedoingood
 * License:              GPLv2 or later
 * License URI:          https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:          status-desk
 *
 * @package StatusDesk
 */

defined( 'ABSPATH' ) || exit;

define( 'STATUS_DESK_VERSION', '1.6.3' );

/*
 * Extension API generation. Raised only when hooks or public methods that
 * add-ons rely on change in a backward-incompatible way; add-ons check it
 * and switch themselves off instead of breaking the site.
 */
define( 'STATUS_DESK_API', '2' );
define( 'STATUS_DESK_FILE', __FILE__ );
define( 'STATUS_DESK_PATH', plugin_dir_path( __FILE__ ) );
define( 'STATUS_DESK_URL', plugin_dir_url( __FILE__ ) );
define( 'STATUS_DESK_OPTION', 'status_desk_settings' );

require_once STATUS_DESK_PATH . 'includes/class-icons.php';
require_once STATUS_DESK_PATH . 'includes/class-settings.php';
require_once STATUS_DESK_PATH . 'includes/class-importer.php';
require_once STATUS_DESK_PATH . 'includes/class-status-registry.php';
require_once STATUS_DESK_PATH . 'includes/class-order-behaviour.php';
require_once STATUS_DESK_PATH . 'includes/class-orders-list.php';
require_once STATUS_DESK_PATH . 'includes/class-emails.php';
require_once STATUS_DESK_PATH . 'includes/class-admin.php';
require_once STATUS_DESK_PATH . 'includes/class-migrations.php';
require_once STATUS_DESK_PATH . 'includes/class-plugin.php';

add_action( 'plugins_loaded', array( '\StatusDesk\Plugin', 'boot' ) );

/**
 * Declare compatibility with WooCommerce features.
 */
add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', STATUS_DESK_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', STATUS_DESK_FILE, true );
		}
	}
);
