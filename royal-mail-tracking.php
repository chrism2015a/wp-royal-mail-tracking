<?php
/**
 * Plugin Name: Royal Mail Tracking
 * Description: Add Royal Mail tracking information to WooCommerce orders and allow customers to check delivery status.
 * Version: 1.0.3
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

// Define plugin constants early so all classes can access them.
if ( ! defined( 'RMT_PLUGIN_DIR' ) ) {
    define( 'RMT_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
}
if ( ! defined( 'RMT_PLUGIN_URL' ) ) {
    define( 'RMT_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
}
if ( ! defined( 'RMT_VERSION' ) ) {
    define( 'RMT_VERSION', '1.0.3' );
}

/**
 * Royal Mail Tracking Plugin
 */
class RoyalMail_Tracking {

    /**
     * The single instance of the class.
     *
     * @var RoyalMail_Tracking
     */
    private static $instance = null;

    /**
     * Plugin directory path.
     *
     * @var string
     */
    public $plugin_dir = '';

    /**
     * Plugin URL.
     *
     * @var string
     */
    public $plugin_url = '';

    /**
     * Plugin basename.
     *
     * @var string
     */
    public $plugin_basename = '';

    /**
     * Version.
     *
     * @var string
     */
    public $version = '1.0.0';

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
        $this->plugin_dir  = trailingslashit( plugin_dir_path( __FILE__ ) );
        $this->plugin_url  = trailingslashit( plugin_dir_url( __FILE__ ) );
        $this->plugin_basename = plugin_basename( __FILE__ );
        $this->version     = '1.0.3';

        $this->init_hooks();
    }

    /**
     * Initialize hooks.
     */
    private function init_hooks() {
        // Activation/deactivation hooks (must use globals before plugin is included).
        register_activation_hook( $this->plugin_basename, array( $this, 'activate' ) );
        register_deactivation_hook( $this->plugin_basename, array( $this, 'deactivate' ) );

        // Load plugin files.
        add_action( 'plugins_loaded', array( $this, 'load_plugin_textdomain' ) );
        add_action( 'plugins_loaded', array( $this, 'init' ), 0 );

        // Admin hooks.
        add_action( 'admin_init', array( $this, 'register_settings' ) );
        add_action( 'admin_menu', array( $this, 'add_admin_menu' ) );
    }

    /**
     * Plugin activation.
     */
    public function activate() {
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

        flush_rewrite_rules();
    }

    /**
     * Plugin deactivation.
     */
    public function deactivate() {
        wp_clear_scheduled_hook( 'rmt_caching_cleanup' );
        flush_rewrite_rules();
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
        require_once $this->plugin_dir . 'includes/class-api.php';
        require_once $this->plugin_dir . 'includes/class-admin.php';
        require_once $this->plugin_dir . 'includes/class-frontend.php';

        // Initialize classes.
        RoyalMail_Tracking_Admin::instance( $this->plugin_url, $this->version );
        RoyalMail_Tracking_Frontend::instance();
    }

    /**
     * Load plugin text domain.
     */
    public function load_plugin_textdomain() {
        load_plugin_textdomain( 'royal-mail-tracking', false, dirname( $this->plugin_basename ) . '/languages' );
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
}

// Initialize the plugin.
RoyalMail_Tracking::get_instance();
