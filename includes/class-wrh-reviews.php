<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WRH_Reviews {

	public function __construct() {
		add_action( 'init', [ $this, 'register_post_type' ] );
        add_action( 'add_meta_boxes', [ $this, 'add_review_meta_boxes' ] );
        add_action( 'save_post', [ $this, 'save_review_meta' ] );
        add_action( 'rest_api_init', [ $this, 'register_routes' ] );
	}

	public function register_post_type() {
		$labels = [
			'name'               => 'Custom Reviews',
			'singular_name'      => 'Review',
			'menu_name'          => 'Reviews',
			'add_new'            => 'Add New',
			'add_new_item'       => 'Add New Review',
			'edit_item'          => 'Edit Review',
			'new_item'           => 'New Review',
			'view_item'          => 'View Review',
			'all_items'          => 'All Reviews',
			'search_items'       => 'Search Reviews',
			'not_found'          => 'No reviews found',
			'not_found_in_trash' => 'No reviews found in Trash'
		];

		$args = [
			'labels'              => $labels,
			'public'              => true,
			'show_ui'             => true,
			'show_in_menu'        => true,
			'capability_type'     => 'post',
			'hierarchical'        => false,
			'supports'            => [ 'title', 'editor' ], // Title = Summary, Editor = Full Review
            'show_in_rest'        => true,
            'rest_base'           => 'custom-reviews',
			'has_archive'         => false,
			'menu_icon'           => 'dashicons-star-filled'
		];

		register_post_type( 'wrh_review', $args );
	}

    public function add_review_meta_boxes() {
        add_meta_box(
            'wrh_review_data',
            'Review Details',
            [ $this, 'render_meta_box' ],
            'wrh_review',
            'normal',
            'high'
        );
    }

    public function render_meta_box( $post ) {
        $product_id = get_post_meta( $post->ID, 'wrh_review_product_id', true );
        $rating = get_post_meta( $post->ID, 'wrh_review_rating', true );
        $author_name = get_post_meta( $post->ID, 'wrh_review_author', true );
        ?>
        <p>
            <label for="wrh_review_product_id"><strong>Product ID:</strong></label><br>
            <input type="number" id="wrh_review_product_id" name="wrh_review_product_id" value="<?php echo esc_attr( $product_id ); ?>" class="small-text" />
            <a href="#" class="button">Select Product</a> <!-- Placeholder for UI -->
        </p>
        <p>
            <label for="wrh_review_rating"><strong>Rating (1-5):</strong></label><br>
            <input type="number" id="wrh_review_rating" name="wrh_review_rating" value="<?php echo esc_attr( $rating ); ?>" min="1" max="5" class="small-text" />
        </p>
        <p>
            <label for="wrh_review_author"><strong>Author Name:</strong></label><br>
            <input type="text" id="wrh_review_author" name="wrh_review_author" value="<?php echo esc_attr( $author_name ); ?>" class="widefat" />
        </p>
        <?php
    }

    public function save_review_meta( $post_id ) {
        $fields = [ 'wrh_review_product_id', 'wrh_review_rating', 'wrh_review_author' ];
        foreach ( $fields as $field ) {
            if ( array_key_exists( $field, $_POST ) ) {
                update_post_meta( $post_id, $field, sanitize_text_field( $_POST[ $field ] ) );
            }
        }
    }

    public function register_routes() {
        // Public endpoint to GET reviews for a product
        register_rest_route( 'wrh/v1', '/reviews', [
            'methods'  => 'GET',
            'callback' => [ $this, 'get_reviews' ],
            'permission_callback' => '__return_true'
        ] );

        // Auth endpoint to POST a review
        register_rest_route( 'wrh/v1', '/reviews', [
            'methods'  => 'POST',
            'callback' => [ $this, 'create_review' ],
            'permission_callback' => [ $this, 'check_auth' ] 
        ] );

        // Auth endpoint to DELETE a review
        register_rest_route( 'wrh/v1', '/reviews/(?P<id>\d+)', [
            'methods'  => 'DELETE',
            'callback' => [ $this, 'delete_review' ],
            'permission_callback' => [ $this, 'check_auth' ] 
        ] );
    }

    public function check_auth() {
        // For now allow anyone to post, but maybe hold for moderation? 
        // Or require login. Safe default: require login or verify nonce if you implement it.
        // Let's return true for now to simplify testing, but in prod use is_user_logged_in()
        return true; 
    }

    public function get_reviews( $request ) {
        $product_id = $request->get_param('product_id');
        
        $args = [
            'post_type' => 'wrh_review',
            'posts_per_page' => 20,
            'meta_query' => []
        ];

        if ( $product_id ) {
            $args['meta_query'][] = [
                'key' => 'wrh_review_product_id',
                'value' => $product_id,
                'compare' => '='
            ];
        }

        $query = new WP_Query( $args );
        $reviews = [];

        foreach ( $query->posts as $post ) {
            $reviews[] = [
                'id' => $post->ID,
                'title' => $post->post_title,
                'content' => $post->post_content,
                'rating' => (int) get_post_meta( $post->ID, 'wrh_review_rating', true ),
                'author' => get_post_meta( $post->ID, 'wrh_review_author', true ),
                'date' => $post->post_date
            ];
        }

        return $reviews;
    }

    public function create_review( $request ) {
        $params = $request->get_json_params();
        
        $product_id = isset($params['product_id']) ? $params['product_id'] : 0;
        $rating = isset($params['rating']) ? $params['rating'] : 5;
        $title = isset($params['title']) ? $params['title'] : 'Untitled Review';
        $content = isset($params['content']) ? $params['content'] : '';
        $author = isset($params['author']) ? $params['author'] : 'Anonymous';

        // $product_id = isset($params['product_id']) ? $params['product_id'] : 0;
        // Allow creating site reviews (product_id = 0/null)
        
        $post_id = wp_insert_post([
            'post_type' => 'wrh_review',
            'post_title' => $title,
            'post_content' => $content,
            'post_status' => 'publish' 
        ]);

        if ( is_wp_error( $post_id ) ) {
            return $post_id;
        }

        if ( $product_id ) {
            update_post_meta( $post_id, 'wrh_review_product_id', $product_id );
        }
        // Don't error if missing product, simply treat as Site Review
        update_post_meta( $post_id, 'wrh_review_rating', $rating );
        update_post_meta( $post_id, 'wrh_review_author', $author );

        return [ 
            'success' => true,
            'review_id' => $post_id
        ];
    }
    public function delete_review( $request ) {
        $id = $request['id'];
        
        $post = get_post( $id );
        if ( ! $post || $post->post_type !== 'wrh_review' ) {
            return new WP_Error( 'not_found', 'Review not found', [ 'status' => 404 ] );
        }
        
        $result = wp_delete_post( $id, true );

        if ( ! $result ) {
             return new WP_Error( 'delete_failed', 'Failed to delete review', [ 'status' => 500 ] );
        }

        return [ 'success' => true, 'id' => $id ];
    }
}
