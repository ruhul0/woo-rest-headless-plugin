<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WRH_Banners {

    private $table_name;

	public function __construct() {
        global $wpdb;
        $this->table_name = $wpdb->prefix . 'wrh_banners';
        
		add_action( 'init', [ $this, 'create_table' ] ); // Ensure table exists
        add_action( 'rest_api_init', [ $this, 'register_routes' ] );
	}

    public function create_table() {
        global $wpdb;
        $charset_collate = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE $this->table_name (
            id mediumint(9) NOT NULL AUTO_INCREMENT,
            title text NOT NULL,
            subtitle text,
            image_url text,
            link text,
            location varchar(100) DEFAULT 'home',
            status varchar(20) DEFAULT 'publish',
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY  (id)
        ) $charset_collate;";

        require_once( ABSPATH . 'wp-admin/includes/upgrade.php' );
        dbDelta( $sql );
    }

	public function register_routes() {
		register_rest_route( 'wrh/v1', '/banners', [
			[
				'methods'  => 'GET',
				'callback' => [ $this, 'get_banners' ],
				'permission_callback' => '__return_true',
			],
			[
				'methods'  => 'POST',
				'callback' => [ $this, 'create_banner' ],
				'permission_callback' => '__return_true', // Secure this later
			]
		] );

        register_rest_route( 'wrh/v1', '/banners/(?P<id>\d+)', [
			[
				'methods'  => 'POST', // POST for update to avoid method issues
				'callback' => [ $this, 'update_banner' ],
				'permission_callback' => '__return_true',
			],
			[
				'methods'  => 'DELETE',
				'callback' => [ $this, 'delete_banner' ],
				'permission_callback' => '__return_true',
			]
		] );
	}

    public function get_banners( $request ) {
        global $wpdb;
        $location = $request->get_param( 'location' );
        
        $query = "SELECT * FROM $this->table_name";
        $where = [];
        
        if ( ! empty( $location ) ) {
            $where[] = $wpdb->prepare( "location = %s", $location );
        }

        // Add support for 'status' filter
        $status = $request->get_param( 'status' );
        if ( ! empty( $status ) ) {
            $where[] = $wpdb->prepare( "status = %s", $status );
        } else {
             // By default, maybe only show publish? No, let frontend filter.
        }

        if ( ! empty( $where ) ) {
            $query .= " WHERE " . implode( ' AND ', $where );
        }
        
        $query .= " ORDER BY created_at DESC";

        $results = $wpdb->get_results( $query, ARRAY_A );
        
        // Map to standard format
        $mapped = array_map( function($b) {
            return [
                'id' => $b['id'],
                'title' => [ 'rendered' => $b['title'] ], // Maintain WP-like structure for now or simplify
                'subtitle' => $b['subtitle'],
                'image_url' => $b['image_url'],
                'link' => $b['link'],
                'location' => $b['location'],
                'status' => $b['status']
            ];
        }, $results );

        return $mapped;
    }

    public function create_banner( $request ) {
        global $wpdb;
        $params = $request->get_json_params();

        $data = [
            'title' => sanitize_text_field( $params['title'] ),
            'subtitle' => isset($params['subtitle']) ? sanitize_text_field( $params['subtitle'] ) : '',
            'image_url' => esc_url_raw( $params['image_url'] ?? $params['image'] ?? '' ),
            'link' => esc_url_raw( $params['link'] ?? $params['target_link'] ?? '' ),
            'location' => sanitize_text_field( $params['location'] ?? 'home' ),
            'status' => sanitize_text_field( $params['status'] ?? 'publish' ),
        ];

        $wpdb->insert( $this->table_name, $data );
        
        return [
            'id' => $wpdb->insert_id,
            'message' => 'Banner created'
        ];
    }

    public function update_banner( $request ) {
        global $wpdb;
        $id = $request->get_param( 'id' );
        $params = $request->get_json_params();

        $data = [];
        if ( isset( $params['title'] ) ) $data['title'] = sanitize_text_field( $params['title'] );
        if ( isset( $params['subtitle'] ) ) $data['subtitle'] = sanitize_text_field( $params['subtitle'] );
        if ( isset( $params['image_url'] ) ) $data['image_url'] = esc_url_raw( $params['image_url'] );
        if ( isset( $params['link'] ) ) $data['link'] = esc_url_raw( $params['link'] );
        if ( isset( $params['location'] ) ) $data['location'] = sanitize_text_field( $params['location'] );
        if ( isset( $params['status'] ) ) $data['status'] = sanitize_text_field( $params['status'] );

        $wpdb->update( $this->table_name, $data, [ 'id' => $id ] );

        return [ 'id' => $id, 'message' => 'Banner updated' ];
    }

    public function delete_banner( $request ) {
        global $wpdb;
        $id = $request->get_param( 'id' );
        $wpdb->delete( $this->table_name, [ 'id' => $id ] );
        return [ 'message' => 'Banner deleted' ];
    }
}
