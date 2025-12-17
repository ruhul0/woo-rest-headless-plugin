<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WRH_Profile {

	public function __construct() {
		add_action( 'rest_api_init', [ $this, 'register_routes' ] );
	}

	public function register_routes() {
		register_rest_route( 'wrh/v1', '/profile', [
			'methods'  => 'GET',
			'callback' => [ $this, 'get_profile' ],
            'permission_callback' => [ $this, 'check_auth' ]
		] );

        register_rest_route( 'wrh/v1', '/profile', [
			'methods'  => 'POST',
			'callback' => [ $this, 'update_profile' ],
            'permission_callback' => [ $this, 'check_auth' ]
		] );

        register_rest_route( 'wrh/v1', '/orders', [
			'methods'  => 'GET',
			'callback' => [ $this, 'get_orders' ],
            'permission_callback' => [ $this, 'check_auth' ]
		] );
	}

    public function check_auth() {
        return is_user_logged_in();
    }

	public function get_profile( $request ) {
		$user_id = get_current_user_id();
        $user = get_userdata( $user_id );
        
        $data = [
            'id' => $user->ID,
            'phone' => get_user_meta( $user_id, 'billing_phone', true ) ?: $user->user_login,
            'first_name' => $user->first_name,
            'last_name' => $user->last_name,
            'billing' => [
                'first_name' => get_user_meta( $user_id, 'billing_first_name', true ),
                'last_name'  => get_user_meta( $user_id, 'billing_last_name', true ),
                'address_1'  => get_user_meta( $user_id, 'billing_address_1', true ),
                'city'       => get_user_meta( $user_id, 'billing_city', true ),
                'postcode'   => get_user_meta( $user_id, 'billing_postcode', true ),
                'country'    => get_user_meta( $user_id, 'billing_country', true ),
                'email'      => get_user_meta( $user_id, 'billing_email', true ),
                'phone'      => get_user_meta( $user_id, 'billing_phone', true ),
            ],
            'shipping' => [
                'first_name' => get_user_meta( $user_id, 'shipping_first_name', true ),
                'last_name'  => get_user_meta( $user_id, 'shipping_last_name', true ),
                'address_1'  => get_user_meta( $user_id, 'shipping_address_1', true ),
                'city'       => get_user_meta( $user_id, 'shipping_city', true ),
                'postcode'   => get_user_meta( $user_id, 'shipping_postcode', true ),
                'country'    => get_user_meta( $user_id, 'shipping_country', true ),
            ],
            'loyalty_points' => (int) get_user_meta( $user_id, 'wrh_loyalty_points', true ),
            'wishlist' => get_user_meta( $user_id, 'wrh_wishlist', true ) ?: [],
            'cart' => get_user_meta( $user_id, 'wrh_cart', true ) ?: []
        ];
        
        return $data;
	}

    public function update_profile( $request ) {
        $user_id = get_current_user_id();
        $params = $request->get_json_params();

        // Flatten checks for billing/shipping if passed as objects
        if ( isset( $params['billing'] ) && is_array( $params['billing'] ) ) {
            foreach ( $params['billing'] as $key => $val ) {
                $params['billing_' . $key] = $val;
            }
        }
        if ( isset( $params['shipping'] ) && is_array( $params['shipping'] ) ) {
            foreach ( $params['shipping'] as $key => $val ) {
                $params['shipping_' . $key] = $val;
            }
        }

        // 1. Handle Phone Change Special Case
        if ( isset($params['phone']) && !empty($params['phone']) ) {
            $new_phone = sanitize_text_field($params['phone']);
            $current_phone = get_user_meta( $user_id, 'billing_phone', true ) ?: get_userdata($user_id)->user_login;

            if ( $new_phone !== $current_phone ) {
                // Must provide OTP to change phone
                $otp = isset($params['otp']) ? $params['otp'] : '';
                if ( empty($otp) ) {
                    return new WP_Error('otp_required', 'OTP required to change phone number', ['status' => 403]);
                }

                // Verify OTP against NEW phone
                $transient_key = 'wrh_otp_' . md5( $new_phone );
                $stored = get_transient( $transient_key );
                
                if ( ! $stored || $stored != $otp ) {
                    return new WP_Error('invalid_otp', 'Invalid OTP for new phone number', ['status' => 403]);
                }
                
                delete_transient( $transient_key );
                
                update_user_meta( $user_id, 'billing_phone', $new_phone );
            }
        }

        // 2. Update Standard Fields
        if ( isset( $params['first_name'] ) ) {
            wp_update_user([ 'ID' => $user_id, 'first_name' => sanitize_text_field( $params['first_name'] ) ]);
        }
        if ( isset( $params['last_name'] ) ) {
            wp_update_user([ 'ID' => $user_id, 'last_name' => sanitize_text_field( $params['last_name'] ) ]);
        }

        // 3. Update Meta
        $meta_fields = [
            'billing_first_name', 'billing_last_name', 'billing_address_1', 
            'billing_city', 'billing_postcode', 'billing_country', 'billing_email', 'billing_phone', 'billing_state',
            'shipping_first_name', 'shipping_last_name', 'shipping_address_1', 
            'shipping_city', 'shipping_postcode', 'shipping_country', 'shipping_state'
        ];

        foreach ( $meta_fields as $field ) {
            if ( isset( $params[$field] ) ) {
                update_user_meta( $user_id, $field, sanitize_text_field( $params[$field] ) );
            }
        }
        
        // Wishlist
        if ( isset( $params['wishlist'] ) && is_array( $params['wishlist'] ) ) {
            update_user_meta( $user_id, 'wrh_wishlist', array_map('intval', $params['wishlist']) );
        }
        
        // Cart Sync
        if ( isset( $params['cart'] ) ) {
            update_user_meta( $user_id, 'wrh_cart', $params['cart'] );
        }

        return [ 'success' => true, 'id' => $user_id ];
    }

    public function get_orders( $request ) {
        $user_id = get_current_user_id();
        
        if ( ! $user_id ) {
            return [];
        }
        
        $orders = wc_get_orders([
            'customer_id' => $user_id,
            'limit' => 20,
            'orderby' => 'date',
            'order' => 'DESC',
        ]);
        
        $data = [];
        foreach ( $orders as $order ) {
            $items = [];
            foreach ( $order->get_items() as $item ) {
                $items[] = [
                    'id' => $item->get_product_id(),
                    'name' => $item->get_name(),
                    'quantity' => $item->get_quantity(),
                    'total' => $item->get_total(),
                    'image' => get_the_post_thumbnail_url( $item->get_product_id(), 'thumbnail' )
                ];
            }

            $data[] = [
                'id' => $order->get_id(),
                'status' => $order->get_status(),
                'total' => $order->get_total(),
                'currency' => $order->get_currency(),
                'date' => $order->get_date_created()->date('Y-m-d H:i:s'),
                'items_count' => count($items),
                'items' => $items,
                'shipping_total' => $order->get_shipping_total(),
            ];
        }

        return $data;
    }
}
