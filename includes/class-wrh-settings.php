<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WRH_Settings {

	public function __construct() {
		add_action( 'admin_menu', [ $this, 'add_admin_menu' ] );
		add_action( 'admin_init', [ $this, 'register_settings' ] );
	}

	public function add_admin_menu() {
		add_menu_page(
			'WRH Settings',
			'Woo Rest Headless',
			'manage_options',
			'woo-rest-headless', // Slug matches user request
			[ $this, 'settings_page_html' ],
            'dashicons-rest-api',
            58
		);
	}

	public function register_settings() {
		register_setting( 'wrh_options_group', 'wrh_headless_url' );
		register_setting( 'wrh_options_group', 'wrh_frontend_secret' );
		register_setting( 'wrh_options_group', 'wrh_plugin_enabled' );
	}

    public function handle_flush() {
        if ( isset($_POST['wrh_flush_permalinks']) && check_admin_referer('wrh_flush_nonce') ) {
            flush_rewrite_rules();
            add_settings_error( 'wrh_messages', 'wrh_message', 'Permalinks Flushed', 'updated' );
        }
    }

	public function settings_page_html() {
        $this->handle_flush();
        settings_errors( 'wrh_messages' );
        $enabled = get_option('wrh_plugin_enabled');
		?>
		<div class="wrap">
			<h1>Headless Connector Settings</h1>
			<form action="options.php" method="post">
				<?php
				settings_fields( 'wrh_options_group' );
				do_settings_sections( 'wrh_options_group' );
				?>
				<table class="form-table">
                    <tr valign="top">
						<th scope="row">Enable Connector</th>
						<td>
                            <input type="checkbox" name="wrh_plugin_enabled" value="1" <?php checked(1, $enabled, true); ?> />
                            <p class="description">Toggle to enable/disable plugin API routes.</p>
                        </td>
					</tr>
					<tr valign="top">
						<th scope="row">Headless Frontend URL</th>
						<td>
                            <input type="text" name="wrh_headless_url" value="<?php echo esc_attr( get_option( 'wrh_headless_url' ) ); ?>" class="regular-text" placeholder="https://your-nextjs-site.com" />
                            <p class="description">The base URL of your Next.js application.</p>
                        </td>
					</tr>
                    <tr valign="top">
						<th scope="row">Frontend Secret (for Revalidation/Preview)</th>
						<td>
                            <input type="text" name="wrh_frontend_secret" value="<?php echo esc_attr( get_option( 'wrh_frontend_secret' ) ); ?>" class="regular-text" />
                        </td>
					</tr>
				</table>
				<?php submit_button(); ?>
			</form>
            
            <hr>
            <h3>Troubleshooting</h3>
            <form method="post" action="">
                <?php wp_nonce_field('wrh_flush_nonce'); ?>
                <input type="hidden" name="wrh_flush_permalinks" value="1">
                <?php submit_button('Flush Permalinks', 'secondary', 'submit', false); ?>
                <p class="description">Click this if you are getting 404 errors on API endpoints.</p>
            </form>
		</div>
		<?php
	}
}
