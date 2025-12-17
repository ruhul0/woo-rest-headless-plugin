<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WRH_CORS {

	public function __construct() {
		add_action( 'init', [ $this, 'handle_cors' ] );
        add_filter( 'rest_authentication_errors', [ $this, 'allow_cors_headers' ] );
	}

	public function handle_cors() {
		$origin = get_http_origin();
		
		if ( $origin ) {
			header( "Access-Control-Allow-Origin: " . esc_url_raw( $origin ) );
			header( "Access-Control-Allow-Credentials: true" );
		} else {
			header( "Access-Control-Allow-Origin: *" );
		}
		
		header( "Access-Control-Allow-Methods: POST, GET, OPTIONS, PUT, DELETE" );
		header( "Access-Control-Allow-Headers: Authorization, Content-Type, X-WP-Nonce, X-WRH-Token" );

		if ( 'OPTIONS' == $_SERVER['REQUEST_METHOD'] ) {
			status_header( 200 );
			exit();
		}
	}

    public function allow_cors_headers( $result ) {
        // If it's an OPTIONS request, we can just return true to skip auth checks
        // effectively handling the preflight
        if ( 'OPTIONS' === $_SERVER['REQUEST_METHOD'] ) {
            return true;
        }
        return $result;
    }
}
