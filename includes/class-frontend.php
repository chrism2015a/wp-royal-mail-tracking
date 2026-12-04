<?php
/**
 * Royal Mail Tracking Frontend Class
 *
 * @package RoyalMailTracking
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Royal Mail Tracking Frontend Class
 */
class RoyalMail_Tracking_Frontend {

    /**
     * The single instance of the class.
     *
     * @var RoyalMail_Tracking_Frontend
     */
    private static $instance = null;

    /**
     * Gets the instance.
     *
     * @return RoyalMail_Tracking_Frontend
     */
    public static function instance() {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Constructor.
     */
    private function __construct() {
        $this->init_hooks();
    }

    /**
     * Initialize hooks.
     */
    private function init_hooks() {
        // Shortcode.
        add_shortcode( 'royal_mail_tracking', array( $this, 'render_shortcode' ) );

        // Ajax handler for frontend tracking.
        add_action( 'wp_ajax_rmt_check_tracking', array( $this, 'ajax_check_tracking' ) );
        add_action( 'wp_ajax_nopriv_rmt_check_tracking', array( $this, 'ajax_check_tracking' ) );

        // Enqueue frontend scripts and styles.
        add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_frontend_assets' ) );

        // Add tracking info to my account orders.
        add_action( 'woocommerce_order_details_after_order_table', array( $this, 'display_tracking_in_my_account' ), 20 );

        // Add tracking email notification.
        add_action( 'woocommerce_email_after_order_table', array( $this, 'add_tracking_to_emails' ), 10, 4 );
    }

    /**
     * Enqueue frontend scripts and styles.
     */
    public function enqueue_frontend_assets() {
        wp_enqueue_style(
            'royal-mail-tracking-frontend',
            RMT_PLUGIN_URL . 'assets/css/frontend.css',
            array(),
            RMT_VERSION
        );

        wp_enqueue_script(
            'royal-mail-tracking-frontend',
            RMT_PLUGIN_URL . 'assets/js/frontend.js',
            array( 'jquery' ),
            RMT_VERSION,
            true
        );

        wp_localize_script( 'royal-mail-tracking-frontend', 'rmt_params', array(
            'ajax_url' => admin_url( 'admin-ajax.php' ),
            'nonce'    => wp_create_nonce( 'rmt_frontend_nonce' ),
            'i18n'     => array(
                'checking'   => __( 'Checking...', 'royal-mail-tracking' ),
                'error'      => __( 'An error occurred. Please try again.', 'royal-mail-tracking' ),
                'not_found'  => __( 'No tracking information found for this order.', 'royal-mail-tracking' ),
                'invalid_credentials' => __( 'Please enter both your order number and email address.', 'royal-mail-tracking' ),
            ),
        ) );
    }

    /**
     * Render the tracking shortcode.
     *
     * @param array $atts Shortcode attributes.
     * @return string
     */
    public function render_shortcode( $atts ) {
        $atts = shortcode_atts( array(
            'title' => __( 'Track Your Order', 'royal-mail-tracking' ),
        ), $atts, 'royal_mail_tracking' );

        ob_start();
        ?>
        <div class="rmt-tracking-widget">
            <h2 class="rmt-widget-title"><?php echo esc_html( $atts['title'] ); ?></h2>

            <div class="rmt-form-container">
                <form id="rmt-tracking-form" class="rmt-tracking-form" method="post">
                    <div class="rmt-form-group">
                        <label for="rmt-order-number"><?php esc_html_e( 'Order Number', 'royal-mail-tracking' ); ?></label>
                        <input type="text" id="rmt-order-number" name="order_number" class="rmt-input" placeholder="<?php esc_attr_e( 'e.g., WC-123', 'royal-mail-tracking' ); ?>" required />
                    </div>

                    <div class="rmt-form-group">
                        <label for="rmt-order-email"><?php esc_html_e( 'Billing Email', 'royal-mail-tracking' ); ?></label>
                        <input type="email" id="rmt-order-email" name="billing_email" class="rmt-input" placeholder="<?php esc_attr_e( 'your@email.com', 'royal-mail-tracking' ); ?>" required />
                    </div>

                    <button type="submit" class="rmt-submit-button">
                        <span class="rmt-button-text"><?php esc_html_e( 'Track Order', 'royal-mail-tracking' ); ?></span>
                        <span class="rmt-button-spinner"></span>
                    </button>
                </form>

                <div id="rmt-tracking-result" class="rmt-tracking-result" style="display: none;"></div>
            </div>
        </div>
        <?php
        return ob_get_clean();
    }

    /**
     * Ajax handler to check tracking for frontend users.
     */
    public function ajax_check_tracking() {
        // Verify nonce.
        if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( $_POST['nonce'], 'rmt_frontend_nonce' ) ) {
            wp_send_json_error( array( 'message' => __( 'Security check failed.', 'royal-mail-tracking' ) ) );
        }

        $order_number = isset( $_POST['order_number'] ) ? sanitize_text_field( $_POST['order_number'] ) : '';
        $billing_email = isset( $_POST['billing_email'] ) ? sanitize_email( $_POST['billing_email'] ) : '';

        if ( empty( $order_number ) || empty( $billing_email ) ) {
            wp_send_json_error( array( 'message' => __( 'Please enter both your order number and email address.', 'royal-mail-tracking' ) ) );
        }

        // Find the order.
        $order = wc_get_order( $this->get_order_by_number_and_email( $order_number, $billing_email ) );

        if ( ! $order ) {
            wp_send_json_error( array( 'message' => __( 'No order found matching your details.', 'royal-mail-tracking' ) ) );
        }

        // Check if order has tracking.
        $tracking_numbers = get_post_meta( $order->get_id(), '_rmt_tracking_numbers', true );

        if ( empty( $tracking_numbers ) || ! is_array( $tracking_numbers ) ) {
            wp_send_json_error( array( 'message' => __( 'No tracking information available for this order.', 'royal-mail-tracking' ) ) );
        }

        // Fetch tracking info from Royal Mail API.
        $tracking_data = array();
        $status_data = get_post_meta( $order->get_id(), '_rmt_status_data', true );

        foreach ( $tracking_numbers as $tracking_number ) {
            // Get tracking info.
            $result = RoyalMail_Tracking_API::get_tracking( $tracking_number );

            if ( $result['success'] ) {
                // Update status data.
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
                update_post_meta( $order->get_id(), '_rmt_status_data', $status_data );
            }

            $tracking_data[ $tracking_number ] = $result;
        }

        update_post_meta( $order->get_id(), '_rmt_last_checked', current_time( 'mysql' ) );

        wp_send_json_success( array(
            'order_id'     => $order->get_id(),
            'order_number' => $order->get_order_number(),
            'tracking'     => $tracking_data,
            'status_data'  => $status_data,
        ) );
    }

    /**
     * Get order by number and billing email.
     *
     * @param string $order_number The order number.
     * @param string $billing_email The billing email.
     * @return bool|WC_Order
     */
    private function get_order_by_number_and_email( $order_number, $billing_email ) {
        // Try with and without "Order #" prefix.
        $patterns = array(
            'order-' . strtolower( sanitize_text_field( $order_number ) ),
            strtolower( sanitize_text_field( $order_number ) ),
        );

        foreach ( $patterns as $pattern ) {
            $orders = wc_get_orders( array(
                'limit'      => 5,
                'billing_email' => $billing_email,
                'orderby'    => 'date',
                'order'      => 'DESC',
            ) );

            foreach ( $orders as $order ) {
                $formatted_number = '#' . $order->get_order_number();
                $clean_number = ltrim( $order->get_order_number(), '0' );
                $pattern_number = ltrim( str_replace( array( 'order-', '#' ), '', $pattern ), '0' );

                if ( $order->get_order_number() === ltrim( $order_number, '#' ) ||
                     strtolower( $order->get_order_id() ) === strtolower( str_replace( 'order-', '', $pattern ) ) ||
                     $clean_number === $pattern_number ) {
                    return $order;
                }
            }
        }

        return false;
    }

    /**
     * Display tracking info in my account orders.
     *
     * @param WC_Order $order The order object.
     */
    public function display_tracking_in_my_account( $order ) {
        $tracking_numbers = get_post_meta( $order->get_id(), '_rmt_tracking_numbers', true );

        if ( empty( $tracking_numbers ) || ! is_array( $tracking_numbers ) ) {
            return;
        }

        $status_data = get_post_meta( $order->get_id(), '_rmt_status_data', true );

        if ( empty( $status_data ) || ! is_array( $status_data ) ) {
            return;
        }
        ?>
        <div class="rmt-my-account-tracking" style="margin-top: 20px; padding: 20px; background: #f8f9fa; border-radius: 6px; border: 1px solid #e9ecef;">
            <h3 style="margin-top: 0; font-size: 18px; color: #333;"><?php esc_html_e( 'Royal Mail Tracking', 'royal-mail-tracking' ); ?></h3>
            <?php foreach ( $tracking_numbers as $tracking_number ) : ?>
                <?php
                if ( ! isset( $status_data[ $tracking_number ] ) ) {
                    continue;
                }
                $status_info = $status_data[ $tracking_number ];
                $status_class = isset( $status_info['status_raw'] ) ? $status_info['status_raw'] : 'pending';
                $is_delivered = isset( $status_info['is_delivered'] ) && $status_info['is_delivered'];
                ?>
                <div class="rmt-my-account-item" style="padding: 12px; margin-bottom: 10px; background: #fff; border-radius: 4px; border-left: 3px solid <?php echo $is_delivered ? '#10b981' : '#3b82f6'; ?>">
                    <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">
                        <div>
                            <span style="font-weight: 600; color: #333;"><?php echo esc_html( $tracking_number ); ?></span>
                            <span style="margin-left: 10px; font-size: 12px; color: #888;"><?php esc_html_e( 'Royal Mail', 'royal-mail-tracking' ); ?></span>
                        </div>
                        <span class="rmt-tracking-badge" style="display: inline-block; padding: 4px 12px; border-radius: 12px; font-size: 12px; font-weight: 600; background: <?php echo $is_delivered ? '#d1fae5; color: #065f46;' : '#dbeafe; color: #1e40af;'; ?>">
                            <?php echo esc_html( $status_info['status'] ); ?>
                        </span>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
        <?php
    }

    /**
     * Add tracking info to order email notifications.
     *
     * @param WC_Order $order The order object.
     * @param bool $sent_to_admin Whether sent to admin.
     * @param bool $plain_text Whether plain text email.
     * @param WC_Email $email The email object.
     */
    public function add_tracking_to_emails( $order, $sent_to_admin, $plain_text, $email ) {
        // Only add to customer-facing emails.
        if ( $sent_to_admin ) {
            return;
        }

        $tracking_numbers = get_post_meta( $order->get_id(), '_rmt_tracking_numbers', true );

        if ( empty( $tracking_numbers ) || ! is_array( $tracking_numbers ) ) {
            return;
        }

        $status_data = get_post_meta( $order->get_id(), '_rmt_status_data', true );

        if ( $plain_text ) {
            echo "\n\n";
            echo "=== " . __( 'Royal Mail Tracking', 'royal-mail-tracking' ) . " ===\n\n";
            foreach ( $tracking_numbers as $tracking_number ) {
                echo __( 'Tracking Number:', 'royal-mail-tracking' ) . " " . $tracking_number . "\n";
                if ( isset( $status_data[ $tracking_number ] ) ) {
                    echo __( 'Status:', 'royal-mail-tracking' ) . " " . $status_data[ $tracking_number ]['status'] . "\n";
                }
            }
            echo "\n";
        } else {
            ?>
            <h2 style="margin-top: 30px; font-size: 18px; color: #333;"><?php esc_html_e( 'Royal Mail Tracking', 'royal-mail-tracking' ); ?></h2>
            <table class="td" style="width: 100%; font-family: Helvetica, Arial, sans-serif; margin-top: 10px; border: 1px solid #e5e5e5; border-radius: 5px; background-color: #f7f7f7;">
                <thead>
                    <tr>
                        <th class="td" style="text-align:left; padding: 10px; background: #eee; border-bottom: 1px solid #e5e5e5;"><?php esc_html_e( 'Tracking Number', 'royal-mail-tracking' ); ?></th>
                        <th class="td" style="text-align:left; padding: 10px; background: #eee; border-bottom: 1px solid #e5e5e5;"><?php esc_html_e( 'Status', 'royal-mail-tracking' ); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ( $tracking_numbers as $tracking_number ) : ?>
                        <?php if ( ! isset( $status_data[ $tracking_number ] ) ) { continue; } $status_info = $status_data[ $tracking_number ]; ?>
                        <tr>
                            <td class="td" style="text-align:left; padding: 10px; border-bottom: 1px solid #e5e5e5;"><?php echo esc_html( $tracking_number ); ?></td>
                            <td class="td" style="text-align:left; padding: 10px; border-bottom: 1px solid #e5e5e5;"><?php echo esc_html( $status_info['status'] ); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <?php
        }
    }
}
