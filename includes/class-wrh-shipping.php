<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WRH_Shipping {

	public function __construct() {
		add_action( 'rest_api_init', [ $this, 'register_routes' ] );
	}

	public function register_routes() {
		register_rest_route( 'wrh/v1', '/shipping/calculate', [
			'methods'  => 'POST',
			'callback' => [ $this, 'calculate_shipping' ],
			'permission_callback' => '__return_true', // Public, anyone can calculate quotes
		] );
	}

	public function calculate_shipping( $request ) {
        // Ensure WC is loaded
        if ( ! function_exists( 'WC' ) ) {
            return new WP_Error( 'no_woocommerce', 'WooCommerce Not Active', [ 'status' => 500 ] );
        }

        $params = $request->get_json_params();
        $address = isset($params['address']) ? $params['address'] : [];
        $items = isset($params['items']) ? $params['items'] : [];

        if ( empty( $items ) ) {
             return [];
        }

        // Initialize Cart for calculation session (Temporary)
        if ( null === WC()->cart ) {
            WC()->frontend_includes();
            WC()->session = new WC_Session_Handler();
            WC()->session->init();
            WC()->customer = new WC_Customer( get_current_user_id(), true );
            WC()->cart = new WC_Cart();
        }

        // 1. Set Customer Location
        $country  = isset($address['country']) ? $address['country'] : 'BD'; // Default
        $state    = isset($address['state']) ? $address['state'] : '';
        $postcode = isset($address['postcode']) ? $address['postcode'] : '';
        $city     = isset($address['city']) ? $address['city'] : '';

        WC()->customer->set_shipping_location( $country, $state, $postcode, $city );
        WC()->customer->set_billing_location( $country, $state, $postcode, $city );
        WC()->customer->save();

        // 2. Add Items to Cart
        WC()->cart->empty_cart();
        
        foreach ( $items as $item ) {
            $product_id = isset($item['product_id']) ? intval($item['product_id']) : (isset($item['id']) ? intval($item['id']) : 0);
            $quantity   = isset($item['quantity']) ? intval($item['quantity']) : 1;
            
            if ( $product_id > 0 ) {
                WC()->cart->add_to_cart( $product_id, $quantity );
            }
        }

        // 3. Calculate Shipping
        // This triggers the shipping calculation process
        WC()->cart->calculate_totals(); 
        
        // 4. Retrieve Packages
        $packages = WC()->shipping()->get_packages();
        $methods = [];

        foreach ( $packages as $i => $package ) {
            if ( isset( $package['rates'] ) ) {
                foreach ( $package['rates'] as $rate ) {
                    $methods[] = [
                        'id' => $rate->id,
                        'method_id' => $rate->method_id,
                        'instance_id' => $rate->instance_id,
                        'label' => $rate->label,
                        'cost' => $rate->cost,
                        'tax'  => array_sum( $rate->taxes ),
                        'selected' => false // Logic to select default can be added
                    ];
                }
            }
        }
        
        // Cleanup? WC Sessions might persist slightly but for REST strictly it's okay.
        
        return [
            'address' => [
                'country' => $country,
                'city' => $city
            ],
            'rates' => $methods
        ];
	}
}
