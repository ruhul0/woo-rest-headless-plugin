<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WRH_Endpoint_Manager {

	public function __construct() {
		add_action( 'admin_menu', [ $this, 'add_admin_menu' ] );
		add_action( 'admin_init', [ $this, 'handle_form_submission' ] );     
        add_action( 'rest_api_init', [ $this, 'register_dynamic_endpoints' ] );
	}

	public function add_admin_menu() {
		add_submenu_page(
			'woo-rest-headless',
			'Endpoint Manager',
			'Endpoints',
			'manage_options',
			'wrh-endpoints',
			[ $this, 'render_page' ]
		);
	}

    public function register_dynamic_endpoints() {
        $endpoints = get_option('wrh_custom_endpoints', []);
        
        foreach ($endpoints as $slug => $data) {
             $method = isset($data['method']) ? $data['method'] : 'GET';
             $callback_type = isset($data['type']) ? $data['type'] : 'sql'; // sql or custom
             
             register_rest_route( 'wrh/v1', '/' . $slug, [
                'methods'  => $method,
                'callback' => function($request) use ($data) {
                     return $this->handle_dynamic_request($request, $data);
                },
                'permission_callback' => '__return_true' // Open or add check based on settings
            ]);
        }
    }

    public function handle_dynamic_request($request, $data) {
        global $wpdb;
        
        if ($data['type'] === 'sql') {
             $query = $data['query'];
             
             // Basic parameter substitution
             // WARNING: This is extremely dangerous if not sanitized. 
             // Intended for admin-defined queries only.
             $params = $request->get_params();
             foreach ($params as $key => $value) {
                 if (is_string($value)) {
                    $query = str_replace("{{{$key}}}", esc_sql($value), $query);
                 }
             }

             if (strtoupper(substr(trim($query), 0, 6)) === 'SELECT') {
                return $wpdb->get_results($query);
             } else {
                 // For INSERT/UPDATE/DELETE
                 $result = $wpdb->query($query);
                 return ['affected_rows' => $result];
             }
        }
        
        return ['error' => 'Unknown endpoint type'];
    }

	public function handle_form_submission() {
		if ( isset( $_POST['wrh_add_endpoint'] ) && check_admin_referer( 'wrh_add_endpoint_nonce' ) ) {
			$slug = sanitize_text_field( $_POST['slug'] );
            $method = sanitize_text_field( $_POST['method'] );
            $type = sanitize_text_field( $_POST['type'] );
            
            // For SQL, we keep raw query but should be careful
            $query = stripslashes( $_POST['query'] ); 

            $endpoints = get_option( 'wrh_custom_endpoints', [] );
            $endpoints[$slug] = [
                'method' => $method,
                'type' => $type,
                'query' => $query
            ];
            
            update_option( 'wrh_custom_endpoints', $endpoints );
            wp_redirect( admin_url( 'admin.php?page=wrh-endpoints&status=success' ) );
            exit;
		}
        
        // Delete
        if ( isset( $_GET['action'] ) && $_GET['action'] == 'delete' && isset( $_GET['slug'] ) ) {
             $slug = sanitize_text_field( $_GET['slug'] );
             $endpoints = get_option( 'wrh_custom_endpoints', [] );
             unset($endpoints[$slug]);
             update_option( 'wrh_custom_endpoints', $endpoints );
             wp_redirect( admin_url( 'admin.php?page=wrh-endpoints&status=deleted' ) );
             exit;
        }
	}

	public function render_page() {
		$endpoints = get_option( 'wrh_custom_endpoints', [] );
        ?>
		<div class="wrap">
			<h1>Endpoint Manager</h1>
            <p>Create custom REST API endpoints backed by raw SQL queries.</p>
            
            <div style="background: #fff; padding: 20px; margin-bottom: 20px; border: 1px solid #ddd;">
                <h2>Add New Endpoint</h2>
                <form method="post" action="">
                    <?php wp_nonce_field( 'wrh_add_endpoint_nonce' ); ?>
                    <table class="form-table">
                        <tr>
                            <th><label>Endpoint Slug</label></th>
                            <td>
                                <code>/wrh/v1/</code>
                                <input type="text" name="slug" placeholder="my-custom-data" required>
                            </td>
                        </tr>
                        <tr>
                            <th><label>Method</label></th>
                            <td>
                                <select name="method">
                                    <option value="GET">GET</option>
                                    <option value="POST">POST</option>
                                    <option value="PUT">PUT</option>
                                    <option value="DELETE">DELETE</option>
                                </select>
                            </td>
                        </tr>
                        <tr>
                            <th><label>Type</label></th>
                            <td>
                                <select name="type">
                                    <option value="sql">SQL Query</option>
                                </select>
                            </td>
                        </tr>
                        <tr>
                            <th><label>SQL Query</label></th>
                            <td>
                                <textarea name="query" rows="5" cols="50" class="large-text code" placeholder="SELECT * FROM wp_users WHERE ID = {{id}}"></textarea>
                                <p class="description">Use <code>{{param_name}}</code> for dynamic parameters from the request.</p>
                            </td>
                        </tr>
                    </table>
                    <p class="submit">
                        <input type="submit" name="wrh_add_endpoint" class="button button-primary" value="Create Endpoint">
                    </p>
                </form>
            </div>

            <table class="wp-list-table widefat fixed striped">
                <thead>
                    <tr>
                        <th>Slug</th>
                        <th>Method</th>
                        <th>Type</th>
                        <th>Query</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ( empty( $endpoints ) ) : ?>
                        <tr><td colspan="5">No custom endpoints found.</td></tr>
                    <?php else : ?>
                        <?php foreach ( $endpoints as $slug => $data ) : ?>
                            <tr>
                                <td><code>/wrh/v1/<?php echo esc_html( $slug ); ?></code></td>
                                <td><?php echo esc_html( $data['method'] ); ?></td>
                                <td><?php echo esc_html( $data['type'] ); ?></td>
                                <td><code><?php echo esc_html( $data['query'] ); ?></code></td>
                                <td>
                                    <a href="<?php echo admin_url( 'admin.php?page=wrh-endpoints&action=delete&slug=' . $slug ); ?>" class="button button-small" onclick="return confirm('Are you sure?')">Delete</a>
                                    <a href="<?php echo site_url( '/wp-json/wrh/v1/' . $slug ); ?>" target="_blank" class="button button-small">Test</a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
            
            <hr>
            <h2>All WRH Endpoints</h2>
            <p>Below is a list of all endpoints registered by this plugin:</p>
            <table class="wp-list-table widefat fixed striped">
                <thead>
                    <tr>
                        <th>Route</th>
                        <th>Method</th>
                        <th>Description/Callback</th>
                    </tr>
                </thead>
                <tbody>
                     <tr><td>/wrh/v1/login</td><td>POST</td><td>User Login</td></tr>
                     <tr><td>/wrh/v1/register</td><td>POST</td><td>User Registration</td></tr>
                     <tr><td>/wrh/v1/send-otp</td><td>POST</td><td>Send OTP</td></tr>
                     <tr><td>/wrh/v1/verify-otp</td><td>POST</td><td>Verify OTP</td></tr>
                     <tr><td>/wrh/v1/profile</td><td>GET, POST</td><td>Get/Update Profile</td></tr>
                     <tr><td>/wrh/v1/orders</td><td>GET</td><td>Get Orders</td></tr>
                     <tr><td>/wrh/v1/menus</td><td>GET</td><td>Get Menus</td></tr>
                     <tr><td>/wrh/v1/reviews</td><td>GET, POST</td><td>Get/Create Reviews</td></tr>
                     <tr><td>/wrh/v1/universal/query</td><td>POST</td><td>Run WP_Query (Universal)</td></tr>
                     <tr><td>/wrh/v1/universal/option</td><td>GET, POST</td><td>Manage Options (Universal)</td></tr>
                     <tr><td>/wrh/v1/universal/meta</td><td>GET, POST, DELETE</td><td>Manage Meta (Universal)</td></tr>
                     <tr><td>/wrh/v1/universal/shortcode</td><td>POST</td><td>Render Shortcode (Universal)</td></tr>
                     <tr><td>/wrh/v1/universal/action</td><td>POST</td><td>Trigger Action (Universal)</td></tr>
                </tbody>
            </table>
		</div>
		<?php
	}
}
