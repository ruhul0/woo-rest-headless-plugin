<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WRH_Auth {

	public function __construct() {
		add_action( 'rest_api_init', [ $this, 'register_routes' ] );
        add_filter( 'determine_current_user', [ $this, 'authenticate_request' ], 20 );
	}

    public function authenticate_request( $user_id ) {
        if ( ! empty( $user_id ) ) {
            return $user_id;
        }

        // Use custom header to avoid conflict with installed JWT plugins (which hijack Authorization: Bearer)
        $token = isset( $_SERVER['HTTP_X_WRH_TOKEN'] ) ? $_SERVER['HTTP_X_WRH_TOKEN'] : false;
        
        if ( ! $token ) {
            return $user_id;
        }

        $decoded = base64_decode( $token );
        if ( ! $decoded ) return $user_id;

        $parts = explode( '|', $decoded );
        if ( count( $parts ) !== 3 ) return $user_id;

        list( $username, $time, $secret ) = $parts;

        // Verify Secret 
        if ( $secret !== 'wrh_secret' ) return $user_id;

        // Verify Expiry (e.g. 7 days)
        if ( time() - $time > 7 * DAY_IN_SECONDS ) return $user_id;

        $user = get_user_by( 'login', $username );
        if ( ! $user ) return $user_id;

        return $user->ID;
    }

	public function register_routes() {
		register_rest_route( 'wrh/v1', '/login', [
			'methods'  => 'POST',
			'callback' => [ $this, 'login' ],
            'permission_callback' => '__return_true'
		] );

        register_rest_route( 'wrh/v1', '/register', [
			'methods'  => 'POST',
			'callback' => [ $this, 'register' ],
            'permission_callback' => '__return_true'
		] );

        register_rest_route( 'wrh/v1', '/send-otp', [
			'methods'  => 'POST',
			'callback' => [ $this, 'send_otp' ],
            'permission_callback' => '__return_true'
		] );

        register_rest_route( 'wrh/v1', '/verify-otp', [
			'methods'  => 'POST',
			'callback' => [ $this, 'verify_otp' ],
            'permission_callback' => '__return_true'
		] );
	}

	public function login( $request ) {
		$params = $request->get_json_params();
        $username = isset($params['username']) ? $params['username'] : ''; 
        $password = isset($params['password']) ? $params['password'] : '';
        $phone = isset($params['phone']) ? sanitize_text_field($params['phone']) : '';
        $otp = isset($params['otp']) ? $params['otp'] : '';

        $identifier = $phone ? $phone : $username;

        if ( empty($identifier) ) {
            return new WP_Error( 'missing_credentials', 'Phone/Username is required', ['status' => 400] );
        }

        $user = get_user_by('login', $identifier);
        
        if ( ! $user ) {
             $users = get_users([
                'meta_key' => 'billing_phone',
                'meta_value' => $identifier,
                'number' => 1
             ]);
             if ( ! empty($users) ) {
                 $user = $users[0];
             }
        }

        if ( ! $user ) {
            return new WP_Error( 'user_not_found', 'User not found', ['status' => 404] );
        }

        if ( ! empty($password) ) {
            $auth_user = wp_authenticate( $user->user_login, $password );
            if ( is_wp_error( $auth_user ) ) {
                return new WP_Error( 'invalid_credentials', 'Invalid password', ['status' => 403] );
            }
        } elseif ( ! empty($otp) ) {
            if ( ! $this->check_otp($identifier, $otp) ) {
                return new WP_Error( 'invalid_otp', 'Invalid OTP', ['status' => 403] );
            }
        } else {
             return new WP_Error( 'missing_auth', 'Password or OTP required', ['status' => 400] );
        }

        return $this->response_with_user( $user );
	}

    public function register( $request ) {
        $params = $request->get_json_params();
        $phone = isset($params['phone']) ? sanitize_text_field($params['phone']) : '';
        $password = isset($params['password']) ? $params['password'] : ''; 
        $first_name = isset($params['first_name']) ? sanitize_text_field($params['first_name']) : '';
        $last_name = isset($params['last_name']) ? sanitize_text_field($params['last_name']) : '';
        $otp = isset($params['otp']) ? $params['otp'] : '';

        if ( empty($phone) ) {
            return new WP_Error( 'missing_phone', 'Phone number is required', [ 'status' => 400 ] );
        }

        $identifier = $phone;
        if ( username_exists( $identifier ) ) {
             return new WP_Error( 'user_exists', 'User with this phone already exists', [ 'status' => 400 ] );
        }

        if ( ! empty($otp) ) {
             if ( ! $this->check_otp($phone, $otp) ) {
                return new WP_Error( 'invalid_otp', 'Invalid OTP', ['status' => 403] );
             }
        }

        $dummy_email = $phone . '@no-email.app';
        $random_password = wp_generate_password();
        $final_password = !empty($password) ? $password : $random_password;

        $user_id = wp_create_user( $phone, $final_password, $dummy_email );

        if ( is_wp_error( $user_id ) ) {
            return $user_id;
        }

        update_user_meta( $user_id, 'billing_phone', $phone );
        if ( ! empty( $first_name ) ) {
            update_user_meta( $user_id, 'first_name', $first_name );
            update_user_meta( $user_id, 'billing_first_name', $first_name );
        }
        if ( ! empty( $last_name ) ) {
            update_user_meta( $user_id, 'last_name', $last_name );
            update_user_meta( $user_id, 'billing_last_name', $last_name );
        }

        $user = get_user_by( 'id', $user_id );
        return $this->response_with_user( $user );
    }

    public function send_otp( $request ) {
        $params = $request->get_json_params();
        $phone = isset($params['phone']) ? sanitize_text_field($params['phone']) : '';

        if ( empty($phone) ) {
             return new WP_Error( 'missing_phone', 'Phone number is required', [ 'status' => 400 ] );
        }

        $otp = rand( 100000, 999999 );
        $transient_key = 'wrh_otp_' . md5( $phone );
        set_transient( $transient_key, $otp, 10 * MINUTE_IN_SECONDS );

        $message = "Your OTP is {$otp}";

        return [
            'success' => true,
            'message' => 'OTP sent (Simulation)',
            'dev_otp' => $otp 
        ];
    }

    public function verify_otp( $request ) {
        $params = $request->get_json_params();
        $phone = isset($params['phone']) ? sanitize_text_field($params['phone']) : '';
        $otp = isset($params['otp']) ? $params['otp'] : '';
        $action = isset($params['action']) ? $params['action'] : 'login';

        if ( ! $this->check_otp($phone, $otp) ) {
            return new WP_Error( 'invalid_otp', 'Invalid OTP', [ 'status' => 400 ] );
        }

        if ( $action === 'login' ) {
             $user = get_user_by('login', $phone);
             
             if(!$user) {
                  $users = get_users(['meta_key' => 'billing_phone', 'meta_value' => $phone, 'number'=>1]);
                  if(!empty($users)) {
                      $user = $users[0];
                  }
             }

             // Auto Register if user not found (Phone Login behavior)
             if ( ! $user ) {
                 $dummy_email = $phone . '@no-email.app';
                 $random_password = wp_generate_password();
                 $user_id = wp_create_user( $phone, $random_password, $dummy_email );
                 
                 if ( ! is_wp_error( $user_id ) ) {
                    update_user_meta( $user_id, 'billing_phone', $phone );
                    update_user_meta( $user_id, 'first_name', 'Customer' ); // Default name
                    $user = get_user_by( 'id', $user_id );
                 } else {
                     return new WP_Error('register_failed', $user_id->get_error_message(), ['status'=>500]);
                 }
             }

             if($user) return $this->response_with_user($user);
             return new WP_Error('user_not_found', 'User not found', ['status'=>404]);
        }
        
        return [ 'success' => true, 'message' => 'OTP Verified' ];
    }

    private function check_otp($phone, $otp) {
        if (empty($phone) || empty($otp)) return false;
        $transient_key = 'wrh_otp_' . md5( $phone );
        $stored = get_transient( $transient_key );
        if ($stored && $stored == $otp) {
            delete_transient( $transient_key );
            return true;
        }
        return false;
    }

    private function response_with_user( $user ) {
         $token = base64_encode( $user->user_login . '|' . time() . '|' . 'wrh_secret' ); 
         return [
            'success' => true,
            'user' => [
                'id' => $user->ID,
                'phone' => $user->user_login,
                'email' => $user->user_email,
                'first_name' => $user->first_name,
                'last_name' => $user->last_name,
                'billing_phone' => get_user_meta( $user->ID, 'billing_phone', true ),
            ],
            'token' => $token
        ];
    }
}
