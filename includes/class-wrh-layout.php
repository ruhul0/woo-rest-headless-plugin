<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WRH_Layout {

	public function __construct() {
		add_action( 'rest_api_init', [ $this, 'register_routes' ] );
	}

	public function register_routes() {
		// Homepage Layout
		register_rest_route( 'wrh/v1', '/layout/home', [
			[
				'methods'             => 'GET',
				'callback'            => [ $this, 'get_home_layout' ],
				'permission_callback' => '__return_true',
			],
			[
				'methods'             => 'POST',
				'callback'            => [ $this, 'update_home_layout' ],
				'permission_callback' => [ $this, 'check_permission' ],
			]
		] );
		register_rest_route( 'wrh/v1', '/admin/layout/home', [
			[
				'methods'             => 'GET',
				'callback'            => [ $this, 'get_home_layout' ],
				'permission_callback' => '__return_true',
			],
			[
				'methods'             => 'POST',
				'callback'            => [ $this, 'update_home_layout' ],
				'permission_callback' => [ $this, 'check_permission' ],
			]
		] );

        // Header/Menu Layout
        register_rest_route( 'wrh/v1', '/layout/header', [
			[
				'methods'             => 'GET',
				'callback'            => [ $this, 'get_header_layout' ],
				'permission_callback' => '__return_true',
			],
			[
				'methods'             => 'POST',
				'callback'            => [ $this, 'update_header_layout' ],
				'permission_callback' => [ $this, 'check_permission' ],
			]
		] );
        register_rest_route( 'wrh/v1', '/admin/layout/header', [
			[
				'methods'             => 'GET',
				'callback'            => [ $this, 'get_header_layout' ],
				'permission_callback' => '__return_true',
			],
			[
				'methods'             => 'POST',
				'callback'            => [ $this, 'update_header_layout' ],
				'permission_callback' => [ $this, 'check_permission' ],
			]
		] );

        // Footer Layout
        register_rest_route( 'wrh/v1', '/layout/footer', [
			[
				'methods'             => 'GET',
				'callback'            => [ $this, 'get_footer_layout' ],
				'permission_callback' => '__return_true',
			],
			[
				'methods'             => 'POST',
				'callback'            => [ $this, 'update_footer_layout' ],
				'permission_callback' => [ $this, 'check_permission' ],
			]
		] );
        register_rest_route( 'wrh/v1', '/admin/layout/footer', [
			[
				'methods'             => 'GET',
				'callback'            => [ $this, 'get_footer_layout' ],
				'permission_callback' => '__return_true',
			],
			[
				'methods'             => 'POST',
				'callback'            => [ $this, 'update_footer_layout' ],
				'permission_callback' => [ $this, 'check_permission' ],
			]
		] );
	}

    public function check_permission() {
        // 1. Standard WP Check
        if ( current_user_can( 'manage_options' ) ) return true;
        
        $wc_error = 'NotAttempted';

        // 2. Try Manual WC Auth (Fallback)
        if ( get_current_user_id() === 0 && class_exists( 'WC_REST_Authentication' ) ) {
            $wc_auth = new WC_REST_Authentication();
            $user_id = $wc_auth->authenticate( false );
            if ( $user_id && ! is_wp_error( $user_id ) ) {
                wp_set_current_user( $user_id );
                if ( current_user_can( 'manage_options' ) ) return true;
                else $wc_error = "User $user_id lacks capability";
            } elseif ( is_wp_error( $user_id ) ) {
                $wc_error = $user_id->get_error_code() . ': ' . $user_id->get_error_message();
            }
        }

        // 3. WRH Token Check
        $user_id = apply_filters( 'determine_current_user', 0 );
        if ( $user_id && user_can( $user_id, 'manage_options' ) ) {
            return true;
        }
        
        // Debug Info
        $current = get_current_user_id();
        $auth_header = isset($_SERVER['HTTP_AUTHORIZATION']) ? $_SERVER['HTTP_AUTHORIZATION'] : '';
        $auth_status = empty($auth_header) ? 'Empty' : 'Present';
        
        $decoded = 'N/A';
        if (strpos($auth_header, 'Basic ') === 0) {
            $b64 = substr($auth_header, 6);
            $decoded = base64_decode($b64);
            // Redact middle of key/secret
            if ($decoded) {
                $parts = explode(':', $decoded);
                if (count($parts) === 2) {
                    $decoded = substr($parts[0], 0, 5) . '...' . substr($parts[0], -3) . ':' . substr($parts[1], 0, 2) . '...';
                }
            }
        }

        return new WP_Error( 
            'rest_forbidden', 
            "Access Denied. User: $current. WC Auth: $wc_error. Header: $auth_status. Decoded: $decoded", 
            [ 'status' => 401 ] 
        );
    }

    public function get_home_layout() {
        $layout = get_option( 'wrh_home_layout', [] );
        if ( empty( $layout ) ) {
            // Default Layout
            $layout = [
                [ 'id' => 'hero', 'type' => 'hero', 'enabled' => true, 'order' => 0, 'settings' => [] ],
                [ 'id' => 'categories', 'type' => 'categories', 'enabled' => true, 'order' => 1, 'settings' => [] ],
                [ 'id' => 'featured', 'type' => 'featured', 'enabled' => true, 'order' => 2, 'settings' => [] ],
                [ 'id' => 'brands', 'type' => 'brands', 'enabled' => true, 'order' => 3, 'settings' => [] ],
                [ 'id' => 'reviews', 'type' => 'reviews', 'enabled' => true, 'order' => 4, 'settings' => [] ]
            ];
        }
        return $layout;
    }

    public function update_home_layout( $request ) {
        $data = $request->get_json_params();
        if ( ! is_array( $data ) ) {
            return new WP_Error( 'invalid_data', 'Invalid layout data', [ 'status' => 400 ] );
        }
        update_option( 'wrh_home_layout', $data );
        return [ 'success' => true, 'layout' => $data ];
    }

    public function get_header_layout() {
        $layout = get_option( 'wrh_header_layout', [] );
        if ( empty( $layout ) ) {
             $layout = [
                 'logo_placement' => 'left', // options: left, center, right
                 'menu_placement' => 'right', // options: left, right, center, below
                 'show_search' => true,
                 'show_cart' => true,
                 'show_auth' => true,
                 'sticky' => true
             ];
        }
        return $layout;
    }

    public function update_header_layout( $request ) {
        $data = $request->get_json_params();
        update_option( 'wrh_header_layout', $data );
        return [ 'success' => true, 'layout' => $data ];
    }

    public function get_footer_layout() {
        $layout = get_option( 'wrh_footer_layout', [] );
        if ( empty( $layout ) ) {
             $layout = [
                 'show_logo' => true,
                 'logo_placement' => 'left', // options: left, center, top
                 'columns' => 4,
                 'copyright_text' => '© ' . date('Y') . ' NSO Products. All rights reserved.',
                 'show_social' => true,
                 'payment_methods' => true
             ];
        }
        return $layout;
    }

    public function update_footer_layout( $request ) {
        $data = $request->get_json_params();
        update_option( 'wrh_footer_layout', $data );
        return [ 'success' => true, 'layout' => $data ];
    }
}
