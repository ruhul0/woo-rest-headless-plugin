<?php

// If uninstall not called from WordPress, then exit.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

// Clean up Options
delete_option( 'wrh_headless_url' );
delete_option( 'wrh_frontend_secret' );
delete_option( 'wrh_custom_endpoints' );
delete_option( 'wrh_options_group' ); // Settings group generally doesn't store data, but good to check

// Clean up Transients?
// Transients are dynamic (OTP), usually expire. We can try to clean known prefixes if feasible, 
// but we used dynamic keys with hashes. They will expire naturally.

// Clean up Custom Post Types?
// Usually plugins don't delete content (Reviews/Banners) automatically to prevent data loss.
// If strictly requested 'uninstall option' means full cleanup:
// Note: Deleting posts is heavy. Best practice is to leave content unless user explicitly wants wipe.
// Given the request "uninstall option", I will providing the standard option cleanup. 
// If the user wants to remove Posts, they usually do it manually or we'd need a "Delete data on uninstall" setting.
// I'll stick to Options cleanup for safety unless specified.
