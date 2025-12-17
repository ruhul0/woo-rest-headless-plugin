<?php
/**
 * Plugin Name: Woo Rest Headless Connector
 * Plugin URI: https://github.com/ruhul0/nsoproduct
 * Description: All-in-one connector for Headless WooCommerce (Next.js). Handles CORS, Auth, Menus, Banners, and Headless Settings.
 * Version: 1.0.1
 * Author: Ruhul Amin
 * Author URI: https://github.com/ruhul0
 * License: GPLv2 or later
 * Text Domain: wrh-connector
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Define Constants
define( 'WRH_VERSION', '1.0.1' );
define( 'WRH_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'WRH_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

// Auto-load helper classes
require_once WRH_PLUGIN_DIR . 'includes/class-wrh-settings.php';
require_once WRH_PLUGIN_DIR . 'includes/class-wrh-cors.php';
require_once WRH_PLUGIN_DIR . 'includes/class-wrh-menus.php';
require_once WRH_PLUGIN_DIR . 'includes/class-wrh-auth.php';
require_once WRH_PLUGIN_DIR . 'includes/class-wrh-banners.php';
require_once WRH_PLUGIN_DIR . 'includes/class-wrh-loyalty.php';
require_once WRH_PLUGIN_DIR . 'includes/class-wrh-reviews.php';
require_once WRH_PLUGIN_DIR . 'includes/class-wrh-profile.php';
require_once WRH_PLUGIN_DIR . 'includes/class-wrh-brands.php';
require_once WRH_PLUGIN_DIR . 'includes/class-wrh-layout.php';
require_once WRH_PLUGIN_DIR . 'includes/class-wrh-endpoint-manager.php';
require_once WRH_PLUGIN_DIR . 'includes/class-wrh-universal.php';
require_once WRH_PLUGIN_DIR . 'includes/class-wrh-api-tester.php';

class Woo_Rest_Headless_Connector {

	public function __construct() {
		$this->init_hooks();
		add_action('init', [$this, 'add_rewrite_rules']);
        add_filter( 'woocommerce_rest_is_request_to_rest_api', [ $this, 'authenticate_wrh_requests' ] );
        add_filter( 'determine_current_user', [ $this, 'fix_authorization_header' ], 5 );
	}

	private function init_hooks() {
		// Initialize Settings
		new WRH_Settings();

		// Initialize CORS
		new WRH_CORS();

		// Initialize Menus
		new WRH_Menus();

		// Initialize Auth
		new WRH_Auth();

		// Initialize Banners
		new WRH_Banners();

		// Initialize Loyalty
		new WRH_Loyalty();

		// Initialize Reviews
		new WRH_Reviews();


		// Initialize Profile
		new WRH_Profile();

        // Initialize Shipping
        require_once WRH_PLUGIN_DIR . 'includes/class-wrh-shipping.php';
        new WRH_Shipping();

		// Initialize Endpoint Manager
		new WRH_Endpoint_Manager();

		// Initialize Universal
		new WRH_Universal();

        // Initialize Brands
        new WRH_Brands();

        // Initialize Layout
        new WRH_Layout();

		// Initialize API Tester
		new WRH_API_Tester();

        // Preview Redirect
        add_action('template_redirect', [$this, 'handle_preview_redirect']);
	}

    public function handle_preview_redirect() {
        if ( is_preview() ) {
            $headless_url = get_option('wrh_headless_url', 'http://localhost:3000');
            $secret = get_option('wrh_frontend_secret', 'test'); // Default to 'test' if not set
            
            // Get the ID
            $id = get_the_ID();
            $type = get_post_type($id);
            
            // Generate token (simple nonce for now, ideally JWT or transient)
            $preview_token = wp_create_nonce('wp_rest');
            
            $url = trailingslashit($headless_url) . "api/preview?secret={$secret}&id={$id}&type={$type}&token={$preview_token}";
            
            $permalink = get_permalink($id);
            $parsed = parse_url($permalink);
            $path = $parsed['path'];
            
             $final_url = add_query_arg([
                'preview' => 'true',
                'p' => $id,
                'post_type' => $type
             ], trailingslashit($headless_url));

            wp_redirect($final_url);
            exit;
        }
    }

    public function add_rewrite_rules() {
        add_rewrite_rule( '^wrh/v1/(.+)/?$', 'index.php?rest_route=/wrh/v1/$1', 'top' );
    }

    public function authenticate_wrh_requests( $is_request ) {
        if ( $is_request ) {
            return true;
        }
        if ( isset( $_SERVER['REQUEST_URI'] ) && strpos( $_SERVER['REQUEST_URI'], 'wrh/v1/' ) !== false ) {
            return true;
        }
        return $is_request;
    }

    public function fix_authorization_header( $user_id ) {
        if ( ! empty( $user_id ) ) {
            return $user_id;
        }
        // Fix 1: REDIRECT_HTTP_AUTHORIZATION
        if ( ! isset( $_SERVER['HTTP_AUTHORIZATION'] ) && isset( $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ) ) {
            $_SERVER['HTTP_AUTHORIZATION'] = $_SERVER['REDIRECT_HTTP_AUTHORIZATION'];
        }
        // Fix 2: PHP_AUTH_USER (some servers parse basic auth into these)
        if ( ! isset( $_SERVER['HTTP_AUTHORIZATION'] ) && isset( $_SERVER['PHP_AUTH_USER'] ) && isset( $_SERVER['PHP_AUTH_PW'] ) ) {
            $_SERVER['HTTP_AUTHORIZATION'] = 'Basic ' . base64_encode( $_SERVER['PHP_AUTH_USER'] . ':' . $_SERVER['PHP_AUTH_PW'] );
        }
        return $user_id;
    }
}

// Initialize the plugin
function run_wrh_connector() {
	new Woo_Rest_Headless_Connector();
}
add_action( 'plugins_loaded', 'run_wrh_connector' );

// Activation Hook to flush rewrites
register_activation_hook( __FILE__, 'wrh_connector_activate' );
function wrh_connector_activate() {
    // Add rule temporarily for flush
    add_rewrite_rule( '^wrh/v1/(.+)/?$', 'index.php?rest_route=/wrh/v1/$1', 'top' );
    flush_rewrite_rules();
}

// Deactivation Hook to clean rewrites
register_deactivation_hook( __FILE__, 'wrh_connector_deactivate' );
function wrh_connector_deactivate() {
    flush_rewrite_rules();
}

// Add "Settings" link to Plugins list
add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), 'wrh_add_settings_link' );
function wrh_add_settings_link( $links ) {
    $settings_link = '<a href="admin.php?page=woo-rest-headless">' . __( 'Settings', 'wrh-connector' ) . '</a>';
    array_unshift( $links, $settings_link );
    return $links;
}
