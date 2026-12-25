<?php
/**
 * Plugin Name:       eDevRun Customer Lifecycle Automation for WooCommerce
 * Description:       Follow-up emails, abandoned cart recovery, review requests, win-back and refer-a-friend coupons, and signed webhooks for WooCommerce.
 * Version:           1.0.0
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Author:            eDevRun
 * Author URI:        https://edevrun.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       edevrun-customer-lifecycle-automation
 * Domain Path:       /languages
 * Requires Plugins: woocommerce
 * WC requires at least: 8.2
 * WC tested up to:   11.3.2
 *
 * @package Fltd
 */

defined( 'ABSPATH' ) || exit;

define( 'FLTD_VERSION', '1.0.0' );
define( 'FLTD_DB_VERSION', '1' );
define( 'FLTD_FILE', __FILE__ );
define( 'FLTD_DIR', plugin_dir_path( __FILE__ ) );
define( 'FLTD_URL', plugin_dir_url( __FILE__ ) );

require_once FLTD_DIR . 'includes/class-fltd-db.php';
require_once FLTD_DIR . 'includes/class-fltd-install.php';
require_once FLTD_DIR . 'includes/class-fltd-settings.php';
require_once FLTD_DIR . 'includes/class-fltd-log.php';
require_once FLTD_DIR . 'includes/class-fltd-catalog.php';
require_once FLTD_DIR . 'includes/class-fltd-workflows.php';
require_once FLTD_DIR . 'includes/class-fltd-contacts.php';
require_once FLTD_DIR . 'includes/class-fltd-conditions.php';
require_once FLTD_DIR . 'includes/class-fltd-mailer.php';
require_once FLTD_DIR . 'includes/class-fltd-webhooks.php';
require_once FLTD_DIR . 'includes/class-fltd-actions.php';
require_once FLTD_DIR . 'includes/class-fltd-engine.php';
require_once FLTD_DIR . 'includes/class-fltd-triggers.php';
require_once FLTD_DIR . 'includes/class-fltd-carts.php';
require_once FLTD_DIR . 'includes/class-fltd-frontend.php';
require_once FLTD_DIR . 'includes/class-fltd-admin.php';
require_once FLTD_DIR . 'includes/class-fltd-recipes.php';
require_once FLTD_DIR . 'includes/class-fltd-growth.php';
require_once FLTD_DIR . 'includes/class-fltd-abilities.php';
require_once FLTD_DIR . 'includes/class-fltd-plugin.php';

if ( file_exists( FLTD_DIR . 'includes/pro/class-fltd-pro__premium_only.php' ) ) {
	require_once FLTD_DIR . 'includes/pro/class-fltd-pro__premium_only.php';
}

register_activation_hook( __FILE__, array( 'Fltd_Plugin', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'Fltd_Plugin', 'deactivate' ) );

add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
		}
	}
);

Fltd_Plugin::instance();
