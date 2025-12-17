<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WRH_Brands {

	public function __construct() {
		add_action( 'init', [ $this, 'register_taxonomy' ] );
        add_action( 'wrh_brand_add_form_fields', [ $this, 'add_term_fields' ] );
        add_action( 'wrh_brand_edit_form_fields', [ $this, 'edit_term_fields' ] );
        add_action( 'created_wrh_brand', [ $this, 'save_term_fields' ] );
        add_action( 'edited_wrh_brand', [ $this, 'save_term_fields' ] );
        add_action( 'rest_api_init', [ $this, 'register_routes' ] );
	}

	public function register_taxonomy() {
		$labels = [
			'name'              => _x( 'Brands', 'taxonomy general name', 'wrh-connector' ),
			'singular_name'     => _x( 'Brand', 'taxonomy singular name', 'wrh-connector' ),
			'search_items'      => __( 'Search Brands', 'wrh-connector' ),
			'all_items'         => __( 'All Brands', 'wrh-connector' ),
			'parent_item'       => __( 'Parent Brand', 'wrh-connector' ),
			'parent_item_colon' => __( 'Parent Brand:', 'wrh-connector' ),
			'edit_item'         => __( 'Edit Brand', 'wrh-connector' ),
			'update_item'       => __( 'Update Brand', 'wrh-connector' ),
			'add_new_item'      => __( 'Add New Brand', 'wrh-connector' ),
			'new_item_name'     => __( 'New Brand Name', 'wrh-connector' ),
			'menu_name'         => __( 'Brands', 'wrh-connector' ),
		];

		$args = [
			'hierarchical'      => false,
			'labels'            => $labels,
			'show_ui'           => true,
			'show_admin_column' => true,
			'query_var'         => true,
			'rewrite'           => [ 'slug' => 'brand' ],
            'show_in_rest'      => true, // Essential for standard WP API
		];

		register_taxonomy( 'wrh_brand', [ 'product' ], $args );
	}

    public function register_routes() {
        register_rest_route( 'wrh/v1', '/brands', [
            'methods' => 'GET',
            'callback' => [ $this, 'get_brands' ],
            'permission_callback' => '__return_true'
        ]);
    }

    public function get_brands( $request ) {
        $terms = get_terms([
            'taxonomy' => 'wrh_brand',
            'hide_empty' => false,
        ]);

        $data = [];
        foreach ( $terms as $term ) {
            $image_url = get_term_meta( $term->term_id, 'wrh_brand_image', true );
            $data[] = [
                'id' => $term->term_id,
                'name' => $term->name,
                'slug' => $term->slug,
                'count' => $term->count,
                'image' => $image_url ? $image_url : null
            ];
        }

        return $data;
    }

    public function add_term_fields() {
        ?>
        <div class="form-field">
            <label for="wrh_brand_image"><?php _e( 'Brand Logo URL', 'wrh-connector' ); ?></label>
            <input type="text" name="wrh_brand_image" id="wrh_brand_image" value="">
            <p class="description"><?php _e( 'Enter the URL of the brand logo image.', 'wrh-connector' ); ?></p>
        </div>
        <?php
    }

    public function edit_term_fields( $term ) {
        $image_url = get_term_meta( $term->term_id, 'wrh_brand_image', true );
        ?>
        <tr class="form-field">
            <th scope="row" valign="top"><label for="wrh_brand_image"><?php _e( 'Brand Logo URL', 'wrh-connector' ); ?></label></th>
            <td>
                <input type="text" name="wrh_brand_image" id="wrh_brand_image" value="<?php echo esc_attr( $image_url ); ?>">
                <p class="description"><?php _e( 'Enter the URL of the brand logo image.', 'wrh-connector' ); ?></p>
            </td>
        </tr>
        <?php
    }

    public function save_term_fields( $term_id ) {
        if ( isset( $_POST['wrh_brand_image'] ) ) {
            update_term_meta( $term_id, 'wrh_brand_image', sanitize_text_field( $_POST['wrh_brand_image'] ) );
        }
    }
}
