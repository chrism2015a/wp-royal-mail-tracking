<?php
/**
 * Royal Mail API Integration Class
 *
 * @package RoyalMailTracking
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Royal Mail Tracking API Class
 */
class RoyalMail_Tracking_API {

    /**
     * API endpoint for tracking.
     */
    const API_BASE_URL_TEST = 'https://secure-test.royalmail.com/api/v1';
    const API_BASE_URL_LIVE = 'https://secure.royalmail.com/api/v1';

    /**
     * Cache duration in seconds (1 hour).
     */
    const CACHE_DURATION = 3600;

    /**
     * Get the API base URL based on test mode.
     *
     * @return string
     */
    private static function get_api_base_url() {
        if ( get_option( 'rmt_test_mode', 0 ) ) {
            return self::API_BASE_URL_TEST;
        }
        return self::API_BASE_URL_LIVE;
    }

    /**
     * Get API credentials.
     *
     * @return array
     */
    private static function get_credentials() {
        return array(
            'api_key'    => get_option( 'rmt_api_key', '' ),
            'partner_id' => get_option( 'rmt_partner_id', '' ),
        );
    }

    /**
     * Check if API is configured.
     *
     * @return bool
     */
    public static function is_configured() {
        $credentials = self::get_credentials();
        return ! empty( $credentials['api_key'] ) && ! empty( $credentials['partner_id'] );
    }

    /**
     * Get tracking information from Royal Mail API.
     *
     * @param string $tracking_number The Royal Mail tracking number.
     * @return array
     */
    public static function get_tracking( $tracking_number ) {
        // Check cache first.
        $cache_key = 'rmt_tracking_' . sanitize_text_field( $tracking_number );
        $cached = get_transient( $cache_key );

        if ( false !== $cached ) {
            /**
             * Filter cached tracking response.
             *
             * @param array $cached The cached tracking response.
             * @param string $tracking_number The tracking number.
             * @return array
             */
            return apply_filters( 'rmt_cached_tracking_response', $cached, $tracking_number );
        }

        // Validate tracking number.
        if ( empty( $tracking_number ) ) {
            return array(
                'success' => false,
                'error'   => __( 'No tracking number provided.', 'royal-mail-tracking' ),
            );
        }

        // Get API credentials.
        $credentials = self::get_credentials();

        if ( ! self::is_configured() ) {
            return array(
                'success' => false,
                'error'   => __( 'Royal Mail API is not configured. Please add your API credentials in Settings.', 'royal-mail-tracking' ),
            );
        }

        // Make API request.
        $response = self::request_tracking( $tracking_number, $credentials );

        if ( is_wp_error( $response ) ) {
            return array(
                'success' => false,
                'error'   => $response->get_error_message(),
            );
        }

        // Parse response.
        $data = self::parse_response( $response );

        // Cache the response.
        if ( ! empty( $data['success'] ) && $data['success'] ) {
            set_transient( $cache_key, $data, self::CACHE_DURATION );
        }

        return $data;
    }

    /**
     * Make API request to Royal Mail.
     *
     * @param string $tracking_number The tracking number.
     * @param array  $credentials API credentials.
     * @return WP_Error|array
     */
    private static function request_tracking( $tracking_number, $credentials ) {
        $api_url = self::get_api_base_url() . '/tracking/' . urlencode( $tracking_number );

        $args = array(
            'method'  => 'GET',
            'timeout' => 15,
            'headers' => array(
                'Authorization' => 'Bearer ' . $credentials['api_key'],
                'X-Partner-ID'  => $credentials['partner_id'],
                'Accept'        => 'application/json',
            ),
        );

        $response = wp_remote_get( $api_url, $args );

        if ( is_wp_error( $response ) ) {
            return $response;
        }

        $status_code = wp_remote_retrieve_response_code( $response );

        if ( 200 !== $status_code ) {
            $body = wp_remote_retrieve_body( $response );
            $error_message = sprintf(
                /* translators: %d: HTTP status code */
                __( 'Royal Mail API returned HTTP status %d.', 'royal-mail-tracking' ),
                $status_code
            );

            if ( 401 === $status_code ) {
                $error_message = __( 'Invalid API credentials. Please check your API Key and Partner ID.', 'royal-mail-tracking' );
            } elseif ( 404 === $status_code ) {
                $error_message = __( 'Tracking number not found. Please verify the tracking number is correct.', 'royal-mail-tracking' );
            }

            return new WP_Error( 'rmt_api_error', $error_message );
        }

        return wp_remote_retrieve_body( $response );
    }

    /**
     * Parse API response.
     *
     * @param string $response The API response body.
     * @return array
     */
    private static function parse_response( $response ) {
        $data = json_decode( $response, true );

        if ( json_last_error() !== JSON_ERROR_NONE ) {
            return array(
                'success' => false,
                'error'   => __( 'Invalid response from Royal Mail API.', 'royal-mail-tracking' ),
            );
        }

        // Handle API error responses.
        if ( isset( $data['errors'] ) || isset( $data['error'] ) ) {
            $error_message = isset( $data['errors'][0]['detail'] ) ? $data['errors'][0]['detail'] : ( isset( $data['error']['message'] ) ? $data['error']['message'] : __( 'API error.', 'royal-mail-tracking' ) );
            return array(
                'success' => false,
                'error'   => $error_message,
            );
        }

        // Build tracking events.
        $events = array();
        if ( isset( $data['events'] ) && is_array( $data['events'] ) ) {
            foreach ( $data['events'] as $event ) {
                $events[] = array(
                    'status'      => isset( $event['statusDescription'] ) ? $event['statusDescription'] : ( isset( $event['status'] ) ? $event['status'] : '' ),
                    'description' => isset( $event['description'] ) ? $event['description'] : '',
                    'timestamp'   => isset( $event['eventTimestamp'] ) ? $event['eventTimestamp'] : ( isset( $event['timestamp'] ) ? $event['timestamp'] : '' ),
                    'location'    => isset( $event['locationDescription'] ) ? $event['locationDescription'] : ( isset( $event['location'] ) ? $event['location'] : '' ),
                );
            }
        }

        // Determine overall status.
        $status = self::get_overall_status( $data );

        return array(
            'success'         => true,
            'tracking_number' => isset( $data['trackingNumber'] ) ? $data['trackingNumber'] : '',
            'service_type'    => isset( $data['serviceType'] ) ? $data['serviceType'] : '',
            'status'          => $status['status'],
            'status_label'    => $status['label'],
            'is_delivered'    => $status['delivered'],
            'eta'             => isset( $data['estimatedDeliveryDate'] ) ? $data['estimatedDeliveryDate'] : '',
            'events'          => $events,
            'last_updated'    => isset( $data['lastUpdated'] ) ? $data['lastUpdated'] : current_time( 'mysql' ),
        );
    }

    /**
     * Get overall delivery status.
     *
     * @param array $data The API response data.
     * @return array
     */
    private static function get_overall_status( $data ) {
        $status_code = isset( $data['status'] ) ? strtolower( $data['status'] ) : '';

        // Map Royal Mail status codes to our statuses.
        $delivered_codes = array( 'delivered', 'signedfor', 'deliv', 'delivered_signed' );
        $in_transit_codes = array( 'in_transit', 'in transit', 'collecting', 'collected', 'processing', 'sorted', 'out_for_delivery', 'out for delivery', 'with_delivery', 'with delivery' );
        $pending_codes = array( 'not_found', 'no_info', 'pending', 'created', 'label_created' );

        $status_labels = array(
            'pending'       => __( 'Pending', 'royal-mail-tracking' ),
            'collected'     => __( 'Item Collected', 'royal-mail-tracking' ),
            'in_transit'    => __( 'In Transit', 'royal-mail-tracking' ),
            'out_for_delivery' => __( 'Out for Delivery', 'royal-mail-tracking' ),
            'delivered'     => __( 'Delivered', 'royal-mail-tracking' ),
            'delivered_signed' => __( 'Delivered (Signed)', 'royal-mail-tracking' ),
            'failed'        => __( 'Delivery Failed', 'royal-mail-tracking' ),
            'returned'      => __( 'Returned to Sender', 'royal-mail-tracking' ),
        );

        if ( in_array( $status_code, $delivered_codes, true ) ) {
            return array(
                'status' => 'delivered',
                'label'  => isset( $status_labels['delivered_signed'] ) ? $status_labels['delivered_signed'] : $status_labels['delivered'],
                'delivered' => true,
            );
        } elseif ( in_array( $status_code, $in_transit_codes, true ) ) {
            return array(
                'status' => 'in_transit',
                'label'  => isset( $status_labels[ $status_code ] ) ? $status_labels[ $status_code ] : $status_labels['in_transit'],
                'delivered' => false,
            );
        } elseif ( in_array( $status_code, $pending_codes, true ) ) {
            return array(
                'status' => 'pending',
                'label'  => $status_labels['pending'],
                'delivered' => false,
            );
        }

        // Default to pending.
        return array(
            'status' => 'pending',
            'label'  => $status_labels['pending'],
            'delivered' => false,
        );
    }

    /**
     * Clear cache for a tracking number.
     *
     * @param string $tracking_number The tracking number.
     * @return bool
     */
    public static function clear_cache( $tracking_number ) {
        $cache_key = 'rmt_tracking_' . sanitize_text_field( $tracking_number );
        return delete_transient( $cache_key );
    }

    /**
     * Clear all tracking caches.
     *
     * @return bool
     */
    public static function clear_all_caches() {
        global $wpdb;

        // Find and delete all tracking cache transients.
        $transients = $wpdb->get_col( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE '_transient_rmt_tracking_%' OR option_name LIKE '_transient_timeout_rmt_tracking_%'" );

        foreach ( $transients as $transient ) {
            if ( false !== strpos( $transient, '_transient_timeout_' ) ) {
                delete_option( $transient );
            } else {
                delete_transient( str_replace( '_transient_', '', $transient ) );
            }
        }

        return true;
    }
}
