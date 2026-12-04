<?php
/**
 * Royal Mail Tracking Admin Class
 *
 * @package RoyalMailTracking
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Royal Mail Tracking Admin Class
 */
class RoyalMail_Tracking_Admin {

    /**
     * The single instance of the class.
     *
     * @var RoyalMail_Tracking_Admin
     */
    private static $instance = null;

    /**
     * Plugin URL.
     *
     * @var string
     */
    private $plugin_url = '';

    /**
     * Plugin version.
     *
     * @var string
     */
    private $version = '';

    /**
     * Gets the instance.
     *
     * @param string $plugin_url Plugin URL.
     * @param string $version    Plugin version.
     * @return RoyalMail_Tracking_Admin
     */
    public static function instance( $plugin_url = '', $version = '' ) {
        if ( null === self::$instance ) {
            self::$instance = new self( $plugin_url, $version );
        }
        return self::$instance;
    }

    /**
     * Constructor.
     *
     * @param string $plugin_url Plugin URL.
     * @param string $version    Plugin version.
     */
    private function __construct( $plugin_url = '', $version = '' ) {
        $this->plugin_url = $plugin_url;
        $this->version    = $version;
        $this->init_hooks();
    }

    /**
     * Initialize hooks.
     */
    private function init_hooks() {
        // Add meta box to order edit screens.
        add_action( 'add_meta_boxes', array( $this, 'add_tracking_meta_box' ) );

        // Save meta box data.
        add_action( 'save_post_shop_order', array( $this, 'save_tracking_meta_box' ), 10, 2 );

        // Ajax handlers.
        add_action( 'wp_ajax_rmt_get_tracking', array( $this, 'ajax_get_tracking' ) );

        // Admin scripts.
        add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_scripts' ) );

        // Bulk action to refresh tracking.
        add_action( 'admin_init', array( $this, 'handle_bulk_tracking_refresh' ) );
    }

    /**
     * Add tracking meta box.
     */
    public function add_tracking_meta_box() {
        // Add to order edit screens in WooCommerce.
        if ( class_exists( 'WooCommerce' ) ) {
            add_meta_box(
                'rmt_order_tracking',
                __( 'Royal Mail Tracking', 'royal-mail-tracking' ),
                array( $this, 'render_tracking_meta_box' ),
                'shop_order',
                'normal',
                'high'
            );
        }
    }

    /**
     * Render the tracking meta box.
     */
    public function render_tracking_meta_box( $post ) {
        wp_nonce_field( 'rmt_save_tracking_data', 'rmt_tracking_nonce' );

        $tracking_numbers = get_post_meta( $post->ID, '_rmt_tracking_numbers', true );
        if ( empty( $tracking_numbers ) || ! is_array( $tracking_numbers ) ) {
            $tracking_numbers = array( '' );
        }

        $last_checked = get_post_meta( $post->ID, '_rmt_last_checked', true );
        $status_data = get_post_meta( $post->ID, '_rmt_status_data', true );
        ?>
        <div class="rmt-tracking-container">
            <table class="widefat fixed" cellspacing="0">
                <thead>
                    <tr>
                        <th><?php esc_html_e( 'Tracking Number', 'royal-mail-tracking' ); ?></th>
                        <th><?php esc_html_e( 'Service Type', 'royal-mail-tracking' ); ?></th>
                        <th><?php esc_html_e( 'Status', 'royal-mail-tracking' ); ?></th>
                        <th><?php esc_html_e( 'Actions', 'royal-mail-tracking' ); ?></th>
                    </tr>
                </thead>
                <tbody id="rmt-tracking-list">
                    <?php $this->render_tracking_rows( $tracking_numbers, $status_data ); ?>
                </tbody>
            </table>

            <p>
                <button type="button" class="button" id="rmt-add-tracking"><?php esc_html_e( 'Add Tracking Number', 'royal-mail-tracking' ); ?></button>
            </p>

            <!-- Hidden fields for JS access -->
            <input type="hidden" id="rmt_ajax_nonce" value="<?php echo wp_create_nonce( 'rmt_ajax_nonce' ); ?>" />
            <input type="hidden" id="rmt_order_id" value="<?php echo $post->ID; ?>" />

            <div class="rmt-status-message" style="margin-top: 15px; display: none;"></div>
        </div>
        <?php
    }

    /**
     * Render tracking rows.
     *
     * @param array $tracking_numbers Array of tracking numbers.
     * @param array $status_data Array of status data.
     */
    private function render_tracking_rows( $tracking_numbers, $status_data ) {
        foreach ( $tracking_numbers as $index => $tracking_number ) {
            $service_type = '';
            $status = '-';
            $status_class = '';

            if ( isset( $status_data[ $tracking_number ] ) ) {
                $status_info = $status_data[ $tracking_number ];
                if ( isset( $status_info['status'] ) ) {
                    $status = $status_info['status'];
                    $status_class = $status_info['status'];
                }
            }

            $service_types = get_post_meta( $this->get_current_order_id(), '_rmt_service_types', true );
            if ( isset( $service_types[ $index ] ) ) {
                $service_type = esc_html( $service_types[ $index ] );
            }

            $row_class = ! empty( $status_class ) ? 'class="rmt-row-' . esc_attr( $status_class ) . '"' : '';
            ?>
            <tr <?php echo $row_class; ?>>
                <td><input type="text" name="rmt_tracking_numbers[]" value="<?php echo esc_attr( $tracking_number ); ?>" class="regular-text" placeholder="e.g., HT123456789GB" /></td>
                <td><input type="text" name="rmt_service_types[]" value="<?php echo esc_attr( $service_type ); ?>" class="regular-text" placeholder="e.g., Tracked 24" /></td>
                <td><?php echo esc_html( $status ); ?></td>
                <td>
                    <button type="button" class="button rmt-refresh-tracking"><?php esc_html_e( 'Check Status', 'royal-mail-tracking' ); ?></button>
                    <button type="button" class="button rmt-remove-tracking" style="color: #dc3545;"><?php esc_html_e( 'Remove', 'royal-mail-tracking' ); ?></button>
                </td>
            </tr>
            <?php
        }
    }

    /**
     * Get current order ID from post ID.
     *
     * @return int
     */
    private function get_current_order_id() {
        global $post;
        return $post ? $post->ID : 0;
    }

    /**
     * Save tracking meta box data.
     *
     * @param int    $post_id The post ID.
     * @param WP_Post $post The post object.
     */
    public function save_tracking_meta_box( $post_id, $post ) {
        // Verify nonce.
        if ( ! isset( $_POST['rmt_tracking_nonce'] ) || ! wp_verify_nonce( $_POST['rmt_tracking_nonce'], 'rmt_save_tracking_data' ) ) {
            return;
        }

        // Check autosave.
        if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
            return;
        }

        // Check permissions.
        if ( ! current_user_can( 'edit_post', $post_id ) ) {
            return;
        }

        // Check if this is a shop_order post type.
        if ( 'shop_order' !== $post->post_type ) {
            return;
        }

        // Save tracking numbers.
        if ( isset( $_POST['rmt_tracking_numbers'] ) && is_array( $_POST['rmt_tracking_numbers'] ) ) {
            $tracking_numbers = array();
            foreach ( $_POST['rmt_tracking_numbers'] as $number ) {
                $sanitized = sanitize_text_field( $number );
                if ( ! empty( $sanitized ) ) {
                    $tracking_numbers[] = $sanitized;
                }
            }

            if ( ! empty( $tracking_numbers ) ) {
                update_post_meta( $post_id, '_rmt_tracking_numbers', $tracking_numbers );
            } else {
                delete_post_meta( $post_id, '_rmt_tracking_numbers' );
            }
        } else {
            delete_post_meta( $post_id, '_rmt_tracking_numbers' );
        }

        // Save service types.
        if ( isset( $_POST['rmt_service_types'] ) && is_array( $_POST['rmt_service_types'] ) ) {
            $service_types = array();
            foreach ( $_POST['rmt_service_types'] as $type ) {
                $sanitized = sanitize_text_field( $type );
                if ( ! empty( $sanitized ) ) {
                    $service_types[] = $sanitized;
                }
            }

            if ( ! empty( $service_types ) ) {
                update_post_meta( $post_id, '_rmt_service_types', $service_types );
            } else {
                delete_post_meta( $post_id, '_rmt_service_types' );
            }
        } else {
            delete_post_meta( $post_id, '_rmt_service_types' );
        }
    }

    /**
     * Ajax handler to get tracking info.
     */
    public function ajax_get_tracking() {
        // Verify nonce.
        if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( $_POST['nonce'], 'rmt_ajax_nonce' ) ) {
            wp_send_json_error( array( 'message' => __( 'Security check failed.', 'royal-mail-tracking' ) ) );
        }

        // Check permissions.
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => __( 'Insufficient permissions.', 'royal-mail-tracking' ) ) );
        }

        $tracking_number = isset( $_POST['tracking_number'] ) ? sanitize_text_field( $_POST['tracking_number'] ) : '';
        $order_id = isset( $_POST['order_id'] ) ? absint( $_POST['order_id'] ) : 0;

        if ( empty( $tracking_number ) ) {
            wp_send_json_error( array( 'message' => __( 'No tracking number provided.', 'royal-mail-tracking' ) ) );
        }

        // Get tracking info from Royal Mail API.
        $result = RoyalMail_Tracking_API::get_tracking( $tracking_number );

        if ( ! $result['success'] ) {
            wp_send_json_error( array( 'message' => $result['error'] ) );
        }

        // Save status data to order meta.
        $status_data = get_post_meta( $order_id, '_rmt_status_data', true );
        if ( empty( $status_data ) || ! is_array( $status_data ) ) {
            $status_data = array();
        }

        $status_data[ $tracking_number ] = array(
            'status'      => $result['status_label'],
            'status_raw'  => $result['status'],
            'is_delivered' => $result['is_delivered'],
            'last_updated' => current_time( 'mysql' ),
            'eta'         => isset( $result['eta'] ) ? $result['eta'] : '',
        );

        update_post_meta( $order_id, '_rmt_status_data', $status_data );
        update_post_meta( $order_id, '_rmt_last_checked', current_time( 'mysql' ) );

        // Clear cache for this tracking number.
        RoyalMail_Tracking_API::clear_cache( $tracking_number );

        wp_send_json_success( array(
            'message'    => sprintf(
                /* translators: %s: tracking status */
                __( 'Tracking updated: %s', 'royal-mail-tracking' ),
                $result['status_label']
            ),
            'status'     => $result['status_label'],
            'status_class' => $result['is_delivered'] ? 'delivered' : ( in_array( $result['status'], array( 'pending' ), true ) ? 'pending' : '' ),
        ) );
    }

    /**
     * Enqueue admin scripts and styles.
     *
     * @param string $hook The current admin page hook.
     */
    public function enqueue_admin_scripts( $hook ) {
        if ( ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) ) {
            return;
        }

        $screen = get_current_screen();
        if ( ! $screen || 'shop_order' !== $screen->post_type ) {
            return;
        }

        wp_enqueue_style(
            'rmt-admin-css',
            $this->plugin_url . 'assets/css/admin.css',
            array(),
            $this->version
        );

        wp_enqueue_script(
            'rmt-admin-js',
            $this->plugin_url . 'assets/js/admin.js',
            array( 'jquery' ),
            $this->version,
            true
        );

        wp_localize_script( 'rmt-admin-js', 'rmt_admin', array(
            'ajax_url'     => admin_url( 'admin-ajax.php' ),
            'nonce'        => wp_create_nonce( 'rmt_ajax_nonce' ),
            'order_id'     => absint( get_the_ID() ),
            'strings'      => array(
                'check_status'   => __( 'Check Status', 'royal-mail-tracking' ),
                'remove'         => __( 'Remove', 'royal-mail-tracking' ),
                'checking'       => __( 'Checking...', 'royal-mail-tracking' ),
                'enter_number'   => __( 'Please enter a tracking number.', 'royal-mail-tracking' ),
                'fetch_failed'   => __( 'Failed to fetch tracking.', 'royal-mail-tracking' ),
                'fetch_error'    => __( 'Error fetching tracking data.', 'royal-mail-tracking' ),
            ),
        ) );
    }

    /**
     * Handle bulk tracking refresh from order list.
     */
    public function handle_bulk_tracking_refresh() {
        if ( ! isset( $_GET['rmt_bulk_refresh'] ) || ! isset( $_GET['rmt_bulk_refresh_nonce'] ) ) {
            return;
        }

        if ( ! wp_verify_nonce( $_GET['rmt_bulk_refresh_nonce'], 'rmt_bulk_refresh' ) ) {
            wp_die( __( 'Security check failed.', 'royal-mail-tracking' ) );
        }

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( __( 'Insufficient permissions.', 'royal-mail-tracking' ) );
        }

        $order_ids = isset( $_GET['orders'] ) ? array_map( 'absint', (array) $_GET['orders'] ) : array();

        if ( empty( $order_ids ) ) {
            wp_die( __( 'No orders selected.', 'royal-mail-tracking' ) );
        }

        $refreshed = 0;
        foreach ( $order_ids as $order_id ) {
            $tracking_numbers = get_post_meta( $order_id, '_rmt_tracking_numbers', true );
            if ( is_array( $tracking_numbers ) && ! empty( $tracking_numbers ) ) {
                foreach ( $tracking_numbers as $tracking_number ) {
                    $result = RoyalMail_Tracking_API::get_tracking( $tracking_number );
                    if ( $result['success'] ) {
                        $status_data = get_post_meta( $order_id, '_rmt_status_data', true );
                        if ( empty( $status_data ) || ! is_array( $status_data ) ) {
                            $status_data = array();
                        }
                        $status_data[ $tracking_number ] = array(
                            'status'      => $result['status_label'],
                            'status_raw'  => $result['status'],
                            'is_delivered' => $result['is_delivered'],
                            'last_updated' => current_time( 'mysql' ),
                        );
                        update_post_meta( $order_id, '_rmt_status_data', $status_data );
                        update_post_meta( $order_id, '_rmt_last_checked', current_time( 'mysql' ) );
                        RoyalMail_Tracking_API::clear_cache( $tracking_number );
                        $refreshed++;
                    }
                }
            }
        }

        // Redirect back to orders page with success message.
        $redirect_url = add_query_arg( array(
            'rmt_bulk_refreshed' => $refreshed,
            'rmt_action' => 'bulk_refresh',
        ), admin_url( 'edit.php?post_type=shop_order' ) );

        wp_redirect( $redirect_url );
        exit;
    }
}
