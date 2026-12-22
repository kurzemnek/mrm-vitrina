<?php
/**
 * Uninstall handler for MRM-Витрина.
 *
 * @package MRM_Vitrina
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'kzmrm_settings' );
delete_transient( 'kzmrm_llms_txt_cache' );
delete_transient( 'kzmrm_llms_full_txt_cache' );
