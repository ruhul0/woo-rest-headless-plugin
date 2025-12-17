<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WRH_Universal {

	public function __construct() {
		add_action( 'rest_api_init', [ $this, 'register_routes' ] );
	}

	public function register_routes() {
        // Universal WP_Query Wrapper
		register_rest_route( 'wrh/v1', '/universal/query', [
			'methods'  => 'POST',
			'callback' => [ $this, 'run_wp_query' ],
            'permission_callback' => '__return_true' // Or specific capability
		] );

        // Universal Option Manager
        register_rest_route( 'wrh/v1', '/universal/option', [
			'methods'  => ['GET', 'POST'],
			'callback' => [ $this, 'handle_option' ],
            'permission_callback' => [ $this, 'check_admin_auth' ]
		] );

         // Universal Meta Manager
         register_rest_route( 'wrh/v1', '/universal/meta', [
			'methods'  => ['GET', 'POST', 'DELETE'],
			'callback' => [ $this, 'handle_meta' ],
            'permission_callback' => [ $this, 'check_admin_auth' ]
		] );

        // Shortcode Renderer
        register_rest_route( 'wrh/v1', '/universal/shortcode', [
			'methods'  => 'POST',
			'callback' => [ $this, 'render_shortcode' ],
            'permission_callback' => '__return_true' // Public mainly (e.g. for sliders), or restricted
		] );

        // Generic Action Trigger (Be careful!)
        register_rest_route( 'wrh/v1', '/universal/action', [
			'methods'  => 'POST',
			'callback' => [ $this, 'trigger_action' ],
            'permission_callback' => [ $this, 'check_admin_auth' ]
		] );
	}

    public function check_admin_auth() {
        return current_user_can( 'manage_options' );
    }

    // 1. WP_Query Wrapper
    // Pass standard WP_Query args as JSON. 
    // Example: { "post_type": "product", "posts_per_page": 5, "meta_key": "_price", "orderby": "meta_value_num" }
    public function run_wp_query( $request ) {
        $args = $request->get_json_params();
        $query = new WP_Query( $args );
        
        $posts = [];
        foreach ( $query->posts as $post ) {
            $post_data = (array) $post;
            // Attach meta automatically? Or on demand?
            // Let's attach all meta for maximum flexibility as requested ("everything")
            $post_data['meta'] = get_post_meta($post->ID);
            $post_data['thumbnail'] = get_the_post_thumbnail_url($post->ID, 'full');
            $posts[] = $post_data;
        }
        
        return [
            'found_posts' => $query->found_posts,
            'posts' => $posts
        ];
    }

    // 2. Options Handler
    // GET: /wrh/v1/universal/option?name=blogname
    // POST: /wrh/v1/universal/option { "name": "blogname", "value": "New Title" }
    public function handle_option( $request ) {
        if ( $request->get_method() === 'GET' ) {
            $name = $request->get_param('name');
            return [ $name => get_option( $name ) ];
        }
        
        $params = $request->get_json_params();
        $name = isset($params['name']) ? $params['name'] : '';
        $value = isset($params['value']) ? $params['value'] : '';
        
        if ( $name ) {
            update_option( $name, $value );
            return [ 'success' => true, 'message' => "Option '$name' updated." ];
        }
        return new WP_Error( 'missing_param', 'Option name required' );
    }

    // 3. Meta Handler
    // GET: /wrh/v1/universal/meta?id=123&type=post&key=_price
    // POST: /wrh/v1/universal/meta { "id": 123, "type": "user", "key": "phone", "value": "555" }
    public function handle_meta( $request ) {
        $id = $request->get_param('id') ? $request->get_param('id') : ($request->get_json_params()['id'] ?? 0);
        $type = $request->get_param('type') ? $request->get_param('type') : ($request->get_json_params()['type'] ?? 'post'); // post, user, term, comment
        $key = $request->get_param('key') ? $request->get_param('key') : ($request->get_json_params()['key'] ?? '');
        
        if ( !$id || !$key ) return new WP_Error('missing_params', 'ID and Key required');

        // Normalize functions
        $get_fn = "get_{$type}_meta";
        $update_fn = "update_{$type}_meta";
        $delete_fn = "delete_{$type}_meta";
        
        if ( ! function_exists($get_fn) ) return new WP_Error('invalid_type', 'Invalid meta type');

        if ( $request->get_method() === 'GET' ) {
            return [ 'value' => $get_fn( $id, $key, true ) ];
        }
        
        if ( $request->get_method() === 'DELETE' ) {
            $delete_fn($id, $key);
            return ['success' => true, 'message' => 'Meta deleted'];
        }

        // POST (Update)
        $val = $request->get_json_params()['value'] ?? '';
        $update_fn( $id, $key, $val );
        return ['success' => true, 'message' => 'Meta updated'];
    }

    // 4. Render Shortcode
    // POST: { "code": "[gallery ids='1,2,3']" }
    public function render_shortcode( $request ) {
        $params = $request->get_json_params();
        $shortcode = isset($params['code']) ? $params['code'] : '';
        
        // Security: Maybe limit which shortcodes?
        // For "everything possible" request, we allow all but rely on trust.
        
        return [
            'html' => do_shortcode( $shortcode )
        ];
    }

    // 5. Trigger Action
    // POST: { "action": "purge_cache", "args": [...] }
    public function trigger_action( $request ) {
        $params = $request->get_json_params();
        $action = isset($params['action']) ? $params['action'] : '';
        $args = isset($params['args']) ? $params['args'] : [];

        if ( ! is_array($args) ) $args = [$args];

        do_action_ref_array( $action, $args );
        
        return [ 'success' => true, 'message' => "Action '$action' triggered." ];
    }
}
