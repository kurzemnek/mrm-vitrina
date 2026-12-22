<?php
/**
 * Plugin Name:       MRM-Витрина (MRM Vitrina)
 * Plugin URI:        https://kurzemnek.ru/tools/vitrina
 * Description:       Динамический /llms.txt (< 32 KiB MRM v2.0) и /llms-full.txt, связанная разметка Schema.org @graph JSON-LD и сквозная атрибуция кликов (yclid, ysclid, vkclid, _ym_uid, UTM) для WordPress и WooCommerce без внешних запросов (152-ФЗ).
 * Version:           1.0.0
 * Requires at least: 6.0
 * Tested up to:      6.8
 * Requires PHP:      7.4
 * Author:            Valery Kurzemnek
 * Author URI:        https://kurzemnek.ru
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       mrm-vitrina
 * Domain Path:       /languages
 * WC requires at least: 7.0
 * WC tested up to:   9.6
 *
 * @package MRM_Vitrina
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'KZMRM_VERSION', '1.0.0' );
define( 'KZMRM_PLUGIN_FILE', __FILE__ );
define( 'KZMRM_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'KZMRM_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'KZMRM_LLMS_MAX_BYTES', 31500 );

require_once KZMRM_PLUGIN_DIR . 'includes/class-kzmrm-settings.php';
require_once KZMRM_PLUGIN_DIR . 'includes/class-kzmrm-llms.php';
require_once KZMRM_PLUGIN_DIR . 'includes/class-kzmrm-schema.php';
require_once KZMRM_PLUGIN_DIR . 'includes/class-kzmrm-attribution.php';

/**
 * Declare WooCommerce High-Performance Order Storage (HPOS) compatibility.
 *
 * @return void
 */
function kzmrm_declare_hpos_compatibility() {
	if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility(
			'custom_order_tables',
			KZMRM_PLUGIN_FILE,
			true
		);
	}
}
add_action( 'before_woocommerce_init', 'kzmrm_declare_hpos_compatibility' );

/**
 * Initialize all plugin modules.
 *
 * @return void
 */
function kzmrm_init_plugin() {
	KZMRM_Settings::init();
	KZMRM_LLMS::init();
	KZMRM_Schema::init();
	KZMRM_Attribution::init();
}
add_action( 'plugins_loaded', 'kzmrm_init_plugin' );

/**
 * Plugin activation callback: register rewrite rules and flush.
 *
 * @return void
 */
function kzmrm_activate_plugin() {
	KZMRM_LLMS::register_rewrites();
	if ( function_exists( 'flush_rewrite_rules' ) ) {
		flush_rewrite_rules();
	}
}
register_activation_hook( __FILE__, 'kzmrm_activate_plugin' );

/**
 * Plugin deactivation callback: clear caches and flush rewrite rules.
 *
 * @return void
 */
function kzmrm_deactivate_plugin() {
	KZMRM_LLMS::invalidate_cache();
	if ( function_exists( 'flush_rewrite_rules' ) ) {
		flush_rewrite_rules();
	}
}
register_deactivation_hook( __FILE__, 'kzmrm_deactivate_plugin' );
