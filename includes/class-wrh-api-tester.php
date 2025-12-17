<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WRH_API_Tester {

	public function __construct() {
		add_action( 'admin_menu', [ $this, 'add_tester_page' ] );
	}

	public function add_tester_page() {
		add_submenu_page(
			'woo-rest-headless',
			'API Tester',
			'API Tester',
			'manage_options',
			'wrh-api-tester',
			[ $this, 'render_tester_page' ]
		);
	}

	public function render_tester_page() {
		?>
		<div class="wrap">
			<h1>WRH API Tester</h1>
            <p>Test your Headless API endpoints directly from the dashboard.</p>
            
            <div style="display: flex; gap: 20px;">
                <!-- Request Panel -->
                <div style="flex: 1; background: #fff; padding: 20px; border: 1px solid #ddd; box-shadow: 0 1px 1px rgba(0,0,0,.04);">
                    <h2>Request</h2>
                    <form id="wrh-tester-form">
                        <table class="form-table">
                             <tr>
                                <th>Method</th>
                                <td>
                                    <select id="wrh-method" style="width: 100%;">
                                        <option value="GET">GET</option>
                                        <option value="POST">POST</option>
                                        <option value="PUT">PUT</option>
                                        <option value="DELETE">DELETE</option>
                                    </select>
                                </td>
                             </tr>
                             <tr>
                                <th>Endpoint</th>
                                <td>
                                    <div style="display: flex; align-items: center;">
                                        <span style="background: #f0f0f1; padding: 6px 10px; border: 1px solid #8c8f94; border-right: 0;"><?php echo site_url('/wp-json/wrh/v1/'); ?></span>
                                        <input type="text" id="wrh-endpoint" placeholder="profile" style="flex: 1; border-radius: 0 4px 4px 0;" />
                                    </div>
                                    <p class="description">e.g. <code>profile</code>, <code>login</code>, <code>menus</code></p>
                                </td>
                             </tr>
                             <tr>
                                <th>JSON Body (Optional)</th>
                                <td>
                                    <textarea id="wrh-body" rows="10" style="width: 100%; font-family: monospace;" placeholder='{ "username": "admin", "password": "..." }'></textarea>
                                </td>
                             </tr>
                        </table>
                        
                        <p class="submit">
                            <button type="button" id="wrh-test-btn" class="button button-primary button-large">Send Request</button>
                        </p>
                    </form>
                </div>

                <!-- Response Panel -->
                <div style="flex: 1; background: #fff; padding: 20px; border: 1px solid #ddd; box-shadow: 0 1px 1px rgba(0,0,0,.04);">
                    <h2>Response</h2>
                    <div id="wrh-status" style="margin-bottom: 10px; font-weight: bold;"></div>
                    <textarea id="wrh-response" rows="20" style="width: 100%; font-family: monospace; background: #f6f7f7;" readonly></textarea>
                </div>
            </div>
            
            <!-- Quick Links -->
            <div style="margin-top: 20px;">
                <h3>Quick Tests</h3>
                <button class="button wrh-preset" data-method="GET" data-endpoint="menus">Get Menus</button>
                <button class="button wrh-preset" data-method="GET" data-endpoint="profile">Get Profile (Admin)</button>
                <button class="button wrh-preset" data-method="GET" data-endpoint="orders">Get Orders</button>
                <button class="button wrh-preset" data-method="POST" data-endpoint="universal/query" data-body='{"post_type": "product", "posts_per_page": 1}'>Get 1 Product</button>
            </div>
		</div>

        <script>
        jQuery(document).ready(function($) {
            // Preset Handler
            $('.wrh-preset').on('click', function() {
                $('#wrh-method').val($(this).data('method'));
                $('#wrh-endpoint').val($(this).data('endpoint'));
                var body = $(this).data('body');
                $('#wrh-body').val(body ? JSON.stringify(body, null, 2) : '');
            });

            // Request Handler
            $('#wrh-test-btn').on('click', function() {
                var btn = $(this);
                btn.prop('disabled', true).text('Sending...');
                
                var method = $('#wrh-method').val();
                var endpoint = $('#wrh-endpoint').val();
                var bodyStr = $('#wrh-body').val();
                var body = null;
                
                // Parse Body
                if (method !== 'GET' && bodyStr.trim() !== '') {
                    try {
                        body = JSON.parse(bodyStr);
                    } catch(e) {
                        alert('Invalid JSON Body');
                        btn.prop('disabled', false).text('Send Request');
                        return;
                    }
                }

                // Construct URL
                var baseUrl = '<?php echo site_url('/wp-json/wrh/v1/'); ?>';
                var fullUrl = baseUrl + endpoint.replace(/^\/+/, ''); // Trim leading slash
                
                // Add Nonce for Admin Auth (allow testing authenticated routes)
                var headers = {
                    'X-WP-Nonce': '<?php echo wp_create_nonce( "wp_rest" ); ?>'
                };

                $.ajax({
                    url: fullUrl,
                    method: method,
                    data: body ? JSON.stringify(body) : undefined,
                    contentType: 'application/json',
                    headers: headers,
                    success: function(res, textStatus, xhr) {
                        $('#wrh-status').html('<span style="color: green;">Status: ' + xhr.status + ' ' + xhr.statusText + '</span>');
                        $('#wrh-response').val(JSON.stringify(res, null, 2));
                    },
                    error: function(xhr, textStatus, errorThrown) {
                        $('#wrh-status').html('<span style="color: red;">Status: ' + xhr.status + ' ' + xhr.statusText + '</span>');
                        try {
                             var json = JSON.parse(xhr.responseText);
                             $('#wrh-response').val(JSON.stringify(json, null, 2));
                        } catch(e) {
                             $('#wrh-response').val(xhr.responseText);
                        }
                    },
                    complete: function() {
                        btn.prop('disabled', false).text('Send Request');
                    }
                });
            });
        });
        </script>
		<?php
	}
}
