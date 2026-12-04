<?php
/**
 * Plugin Activation/Deactivation Class
 *
 * @package RoyalMailTracking
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Royal Mail Tracking Activator Class
 */
class RoyalMail_Tracking_Activator {

    /**
     * Activate the plugin.
     */
    public static function activate() {
        // Set default options.
        $defaults = array(
            'rmt_api_key'    => '',
            'rmt_partner_id' => '',
            'rmt_test_mode'  => 0,
        );

        foreach ( $defaults as $option => $value ) {
            if ( ! get_option( $option ) ) {
                add_option( $option, $value );
            }
        }

        // Flush rewrite rules.
        flush_rewrite_rules();
    }

    /**
     * Deactivate the plugin.
     */
    public static function deactivate() {
        // Clear any scheduled events.
        wp_clear_scheduled_hook( 'rmt_caching_cleanup' );

        // Flush rewrite rules.
        flush_rewrite_rules();
    }
}
