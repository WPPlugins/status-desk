<?php
/**
 * Plugin Name:          Status Desk – Custom Order Status for WooCommerce
 * Plugin URI:           https://wedoingood.com/plugins/status-desk/
 * Description:          Create custom WooCommerce order statuses with colors, icons, one-click next-status buttons, bulk actions and customer emails. Import statuses from other plugins. Statuses that are still used by orders can never be deleted by accident.
 * Version:              1.9.0
 * Requires at least:    6.6
 * Requires PHP:         7.4
 * Requires Plugins:     woocommerce
 * WC requires at least: 9.6
 * WC tested up to:      11.3
 * Author:               wedoingood
 * Author URI:           https://wedoingood.com/
 * License:              GPLv2 or later
 * License URI:          https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:          status-desk
 * Domain Path:          /languages
 *
 * @package StatusDesk
 */

defined( 'ABSPATH' ) || exit;

define( 'STATUS_DESK_VERSION', '1.9.0' );

define( 'STATUS_DESK_API', '2' );
define( 'STATUS_DESK_FILE', __FILE__ );
define( 'STATUS_DESK_PATH', plugin_dir_path( __FILE__ ) );
define( 'STATUS_DESK_URL', plugin_dir_url( __FILE__ ) );
define( 'STATUS_DESK_OPTION', 'status_desk_settings' );

require_once STATUS_DESK_PATH . 'includes/class-regional-translations.php';
\StatusDesk\Regional_Translations::init();

require_once STATUS_DESK_PATH . 'includes/class-icons.php';
require_once STATUS_DESK_PATH . 'includes/class-settings.php';
require_once STATUS_DESK_PATH . 'includes/class-importer.php';
require_once STATUS_DESK_PATH . 'includes/class-status-registry.php';
require_once STATUS_DESK_PATH . 'includes/class-order-behavior.php';
require_once STATUS_DESK_PATH . 'includes/class-orders-list.php';
require_once STATUS_DESK_PATH . 'includes/class-emails.php';
require_once STATUS_DESK_PATH . 'includes/class-admin.php';
require_once STATUS_DESK_PATH . 'includes/class-pro-notes.php';
require_once STATUS_DESK_PATH . 'includes/class-dashboard.php';
require_once STATUS_DESK_PATH . 'includes/class-transfer.php';
require_once STATUS_DESK_PATH . 'includes/class-reorder.php';
require_once STATUS_DESK_PATH . 'includes/class-feedback.php';
require_once STATUS_DESK_PATH . 'includes/class-migrations.php';
require_once STATUS_DESK_PATH . 'includes/class-pause.php';
require_once STATUS_DESK_PATH . 'includes/class-plugin.php';

add_action( 'plugins_loaded', array( '\StatusDesk\Plugin', 'boot' ) );
register_deactivation_hook( STATUS_DESK_FILE, array( '\StatusDesk\Pause', 'on_deactivate' ) );

add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', STATUS_DESK_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', STATUS_DESK_FILE, true );
		}
	}
);
