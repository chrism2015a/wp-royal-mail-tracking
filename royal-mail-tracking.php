<?php
/**
 * Plugin Name: Royal Mail Tracking
 * Description: Add Royal Mail tracking information to WooCommerce orders and allow customers to check delivery status.
 * Version: 1.0.0
 * Author: Royal Mail Tracking
 * Author URI: https://github.com/
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: royal-mail-tracking
 * Domain Path: /languages
 * Requires at least: 5.0
 * Requires PHP: 7.4
 * WC requires at least: 3.6
 * WC tested up to: 8.0
 *
 * @package RoyalMailTracking
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// Define plugin constants.
define( 'RMT_VERSION', '1.0.0' );
define( 'RMT_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'RMT_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'RMT_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );

/**
 * Main Royal Mail Tracking Plugin Class
 *
 * @package RoyalMailTracking
 */
final class RoyalMail_Tracking {

    /**
     * The single instance of the class.
     *
     * @var RoyalMail_Tracking
     */
    private static $instance = null;

    /**
     * Gets the instance.
     *
     * @return RoyalMail_Tracking
     */
    public static function get_instance() {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Constructor.
     */
    private function __construct() {
        $this->define_constants();
        $this->init_hooks();
    }

    /**
     * Define plugin constants.
     */
    private function define_constants() {
        // Already defined above.
    }

    /**
     * Initialize hooks.
     */
    private function init_hooks() {
        // Activation/deactivation hooks.
        register_activation_hook( RMT_PLUGIN_BASENAME, array( 'RoyalMail_Tracking_Activator', 'activate' ) );
        register_deactivation_hook( RMT_PLUGIN_BASENAME, array( 'RoyalMail_Tracking_Activator', 'deactivate' ) );

        // Load plugin files.
        add_action( 'plugins_loaded', array( $this, 'load_plugin_textdomain' ) );
        add_action( 'plugins_loaded', array( $this, 'init' ), 0 );

        // Admin hooks.
        add_action( 'admin_init', array( $this, 'register_settings' ) );
        add_action( 'admin_menu', array( $this, 'add_admin_menu' ) );
    }

    /**
     * Initialize the plugin.
     */
    public function init() {
        // Check if WooCommerce is active.
        if ( ! class_exists( 'WooCommerce' ) ) {
            add_action( 'admin_notices', array( $this, 'woocommerce_required_notice' ) );
            return;
        }

        // Include files.
        require_once RMT_PLUGIN_DIR . 'includes/class-activator.php';
        require_once RMT_PLUGIN_DIR . 'includes/class-api.php';
        require_once RMT_PLUGIN_DIR . 'includes/class-admin.php';
        require_once RMT_PLUGIN_DIR . 'includes/class-frontend.php';

        // Initialize classes.
        RoyalMail_Tracking_Admin::instance();
        RoyalMail_Tracking_Frontend::instance();

        // Trigger admin notice if WooCommerce gets deactivated.
        register_deactivation_hook( __FILE__, array( $this, 'woocommerce_deactivated_notice' ) );
    }

    /**
     * Load plugin text domain.
     */
    public function load_plugin_textdomain() {
        load_plugin_textdomain( 'royal-mail-tracking', false, dirname( RMT_PLUGIN_BASENAME ) . '/languages' );
    }

    /**
     * Register settings.
     */
    public function register_settings() {
        register_setting( 'rmt_settings_group', 'rmt_api_key', array(
            'sanitize_callback' => 'sanitize_text_field',
        ) );
        register_setting( 'rmt_settings_group', 'rmt_partner_id', array(
            'sanitize_callback' => 'sanitize_text_field',
        ) );
        register_setting( 'rmt_settings_group', 'rmt_test_mode', array(
            'sanitize_callback' => 'absint',
        ) );
    }

    /**
     * Add admin menu page.
     */
    public function add_admin_menu() {
        add_options_page(
            __( 'Royal Mail Settings', 'royal-mail-tracking' ),
            __( 'Royal Mail', 'royal-mail-tracking' ),
            'manage_options',
            'royal-mail-tracking',
            array( $this, 'settings_page' )
        );
    }

    /**
     * Settings page callback.
     */
    public function settings_page() {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }
        ?>
        <div class="wrap">
            <h1><?php esc_html_e( 'Royal Mail Tracking Settings', 'royal-mail-tracking' ); ?></h1>
            <form method="post" action="options.php">
                <?php
                settings_fields( 'rmt_settings_group' );
                do_settings_sections( 'rmt_settings_group' );
                ?>
                <table class="form-table">
                    <tr>
                        <th scope="row">
                            <label for="rmt_api_key"><?php esc_html_e( 'API Key', 'royal-mail-tracking' ); ?></label>
                        </th>
                        <td>
                            <input type="password" id="rmt_api_key" name="rmt_api_key" value="<?php echo esc_attr( get_option( 'rmt_api_key' ) ); ?>" class="regular-text" />
                            <p class="description">
                                <?php esc_html_e( 'Enter your Royal Mail API Key from the Royal Mail Developer Portal.', 'royal-mail-tracking' ); ?>
                            </p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">
                            <label for="rmt_partner_id"><?php esc_html_e( 'Partner ID', 'royal-mail-tracking' ); ?></label>
                        </th>
                        <td>
                            <input type="text" id="rmt_partner_id" name="rmt_partner_id" value="<?php echo esc_attr( get_option( 'rmt_partner_id' ) ); ?>" class="regular-text code" />
                            <p class="description">
                                <?php esc_html_e( 'Enter your Royal Mail Partner ID.', 'royal-mail-tracking' ); ?>
                            </p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">
                            <label for="rmt_test_mode"><?php esc_html_e( 'Test Mode', 'royal-mail-tracking' ); ?></label>
                        </th>
                        <td>
                            <label>
                                <input type="checkbox" id="rmt_test_mode" name="rmt_test_mode" value="1" <?php checked( 1, get_option( 'rmt_test_mode', 0 ) ); ?> />
                                <?php esc_html_e( 'Use Royal Mail Test Environment', 'royal-mail-tracking' ); ?>
                            </label>
                            <p class="description">
                                <?php esc_html_e( 'Enable test mode to use the Royal Mail sandbox environment for testing. Do not enable for production.', 'royal-mail-tracking' ); ?>
                            </p>
                        </td>
                    </tr>
                </table>
                <?php submit_button(); ?>
            </form>
        </div>
        <?php
    }

    /**
     * WooCommerce required admin notice.
     */
    public function woocommerce_required_notice() {
        ?>
        <div class="notice notice-error">
            <p>
                <?php
                printf(
                    /* translators: %s: WooCommerce plugin download URL */
                    esc_html__( 'Royal Mail Tracking requires WooCommerce to be installed and active. You can download it %shere%s.', 'royal-mail-tracking' ),
                    '<a href="' . esc_url( admin_url( 'plugin-install.php?s=woocommerce&tab=search&type=term' ) ) . '">',
                    '</a>'
                );
                ?>
            </p>
        </div>
        <?php
    }

    /**
     * WooCommerce deactivated admin notice.
     */
    public function woocommerce_deactivated_notice() {
        if ( get_option( 'rmt_woocommerce_deactivated_notice' ) ) {
            return;
        }
        add_action( 'admin_notices', array( $this, 'woocommerce_deactivated_message' ) );
        update_option( 'rmt_woocommerce_deactivated_notice', '1' );
    }

    /**
     * WooCommerce deactivated message.
     */
    public function woocommerce_deactivated_message() {
        ?>
        <div class="notice notice-warning">
            <p>
                <?php esc_html_e( 'WooCommerce has been deactivated. Royal Mail Tracking will not function without WooCommerce.', 'royal-mail-tracking' ); ?>
            </p>
        </div>
        <?php
    }
}

// Initialize the plugin.
RoyalMail_Tracking::get_instance();
