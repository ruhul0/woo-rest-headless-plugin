<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WRH_Menus {

	public function __construct() {
		add_action( 'rest_api_init', [ $this, 'register_routes' ] );
	}

	public function register_routes() {
		register_rest_route( 'wrh/v1', '/menus', [
			[
                'methods'  => 'GET',
                'callback' => [ $this, 'get_menus' ],
                'permission_callback' => '__return_true'
            ],
            [
                'methods'  => 'POST',
                'callback' => [ $this, 'create_menu' ],
                'permission_callback' => [ $this, 'check_permission' ]
            ]
		] );

        // Get Single Menu by Slug/Location/ID
        register_rest_route( 'wrh/v1', '/menus/(?P<id>[a-zA-Z0-9_-]+)', [
			[ 
                'methods'  => 'GET',
                'callback' => [ $this, 'get_single_menu' ],
                'permission_callback' => '__return_true'
            ],
            [
                'methods'  => 'DELETE',
                'callback' => [ $this, 'delete_menu' ],
                'permission_callback' => [ $this, 'check_permission' ]
            ]
		] );

        // Add Item to Menu
        register_rest_route( 'wrh/v1', '/menus/items', [
            'methods' => 'POST',
            'callback' => [ $this, 'add_menu_item' ],
            'permission_callback' => [ $this, 'check_permission' ]
        ]);

        // Bulk Update Items (Reorder/Reparent)
        register_rest_route( 'wrh/v1', '/menus/items/bulk', [
            'methods' => 'POST',
            'callback' => [ $this, 'bulk_update_items' ],
            'permission_callback' => [ $this, 'check_permission' ]
        ]);

        // Delete Item
        register_rest_route( 'wrh/v1', '/menus/items/(?P<id>\d+)', [
            'methods' => 'DELETE',
            'callback' => [ $this, 'delete_menu_item' ],
            'permission_callback' => [ $this, 'check_permission' ]
        ]);
	}

    public function check_permission() {
        return current_user_can( 'manage_options' );
    }

	public function get_menus() {
		$menus = wp_get_nav_menus();
		return $menus;
	}

    public function create_menu( $request ) {
        $params = $request->get_json_params();
        $name = isset($params['title']) ? $params['title'] : '';
        if ( ! $name ) return new WP_Error('missing_title', 'Title required', ['status'=>400]);

        $menu_id = wp_create_nav_menu( $name );
        if ( is_wp_error( $menu_id ) ) return $menu_id;

        return get_term( $menu_id, 'nav_menu' );
    }

    public function delete_menu( $request ) {
        $id = $request['id'];
        $menu = wp_get_nav_menu_object( $id );
        if ( ! $menu ) return new WP_Error('not_found', 'Menu not found', ['status'=>404]);
        
        $result = wp_delete_nav_menu( $menu->term_id );
        return ['success' => $result];
    }

    public function get_single_menu( $request ) {
        $id_or_slug = $request['id'];
        $menu_obj = wp_get_nav_menu_object( $id_or_slug );
        
        // Try location if not found
        if ( ! $menu_obj ) {
            $locations = get_nav_menu_locations();
            if ( isset( $locations[ $id_or_slug ] ) ) {
                $menu_obj = get_term( $locations[ $id_or_slug ], 'nav_menu' );
            }
        }

        if ( ! $menu_obj ) {
            return new WP_Error( 'no_menu', 'Menu not found', [ 'status' => 404 ] );
        }

        $menu_id = $menu_obj->term_id;
        $items = wp_get_nav_menu_items( $menu_id );
        
        // Return flat items with hierarchy info for admin to rebuild, or tree?
        // Admin builder works best with flat list + Parent ID
        // Frontend works best with tree.
        // Let's return raw items but structured nicely.
        
        $formatted = [];
        foreach($items as $item) {
            $formatted[] = [
                'id' => $item->ID,
                'title' => $item->title,
                'url' => $item->url,
                'parentId' => $item->menu_item_parent == "0" ? null : $item->menu_item_parent,
                'order' => $item->menu_order,
                'type' => $item->type,
                'object_id' => $item->object_id
            ];
        }

        return [
            'id' => $menu_obj->term_id,
            'name' => $menu_obj->name,
            'slug' => $menu_obj->slug,
            'items' => $formatted
        ];
    }

    public function add_menu_item( $request ) {
        $params = $request->get_json_params();
        $menu_id = isset($params['menuId']) ? $params['menuId'] : 0;
        $title = isset($params['title']) ? $params['title'] : 'New Item';
        $url = isset($params['url']) ? $params['url'] : '#';
        $parent = isset($params['parentId']) ? $params['parentId'] : 0;

        $item_data = [
            'menu-item-title' => $title,
            'menu-item-url' => $url,
            'menu-item-status' => 'publish',
            'menu-item-parent-id' => $parent
        ];

        $item_id = wp_update_nav_menu_item( $menu_id, 0, $item_data );

        if ( is_wp_error( $item_id ) ) return $item_id;

        return [
            'id' => $item_id,
            'title' => $title,
            'url' => $url,
            'parentId' => $parent,
            'order' => 0 // Default
        ];
    }

    public function delete_menu_item( $request ) {
        $id = $request['id'];
        wp_delete_post( $id, true );
        return ['success' => true];
    }

    public function bulk_update_items( $request ) {
        $params = $request->get_json_params();
        $items = isset($params['items']) ? $params['items'] : [];
        
        foreach ( $items as $item ) {
            $post_id = $item['id'];
            $args = [
                'ID' => $post_id,
                'menu_order' => $item['order'],
            ];
            
            // Only update parent if provided (sometimes we just reorder)
            if ( isset( $item['parentId'] ) ) {
                update_post_meta( $post_id, '_menu_item_menu_item_parent', $item['parentId'] );
            }
            
            wp_update_post( $args );
        }

        return ['success' => true];
    }
}
