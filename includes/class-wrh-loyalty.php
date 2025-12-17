<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WRH_Loyalty {

	public function __construct() {
		add_action( 'rest_api_init', [ $this, 'register_routes' ] );
        add_action( 'woocommerce_order_status_completed', [ $this, 'award_points_on_purchase' ] );
	}

	public function register_routes() {
		register_rest_route( 'wrh/v1', '/loyalty', [
			'methods'  => 'GET',
			'callback' => [ $this, 'get_points' ],
            'permission_callback' => [ $this, 'check_auth' ]
		] );
	}

    public function check_auth() {
        return is_user_logged_in();
    }

	public function get_points( $request ) {
		$user_id = get_current_user_id();
        
        // 1. Try WPLoyalty (Official Plugin)
        if ( defined( 'WPLOYALTY_VERSION' ) && class_exists( 'WPLoyalty\Models\Customer' ) ) {
            try {
                $customer = \WPLoyalty\Models\Customer::get_customer( $user_id );
                if ( $customer ) {
                    return [
                        'points' => (int) $customer->points,
                        'source' => 'WPLoyalty'
                    ];
                }
            } catch ( \Exception $e ) {
                // Log/Ignore
            }
        }

        // 2. Try Common Meta Keys
        $possible_keys = [
            'wployalty_points_balance', 
            '_wployalty_points',
            'terra_wallet_balance', // In case they use TeraWallet
            'mycred_default' // myCred fallback
        ];

        foreach ( $possible_keys as $key ) {
            $val = get_user_meta( $user_id, $key, true );
            if ( $val !== '' && $val !== false ) {
                return [
                    'points' => (int) $val,
                    'source' => $key
                ];
            }
        }

        // 3. Fallback to WRH Internal
        $points = get_user_meta( $user_id, 'wrh_loyalty_points', true );
        
        return [
            'points' => (int) $points,
            'source' => 'WRH_Internal'
        ];
	}

    public function award_points_on_purchase( $order_id ) {
        $order = wc_get_order( $order_id );
        if ( ! $order ) return;

        $user_id = $order->get_user_id();
        if ( ! $user_id ) return;

        // Simple logic: 1 point per $1 spent
        $total = $order->get_total();
        $points_to_admin = intval( $total ); 

        $current_points = (int) get_user_meta( $user_id, 'wrh_loyalty_points', true );
        update_user_meta( $user_id, 'wrh_loyalty_points', $current_points + $points_to_admin );
    }
}
