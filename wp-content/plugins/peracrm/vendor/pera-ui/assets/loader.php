<?php
defined( 'ABSPATH' ) || exit;

// Consumer plugins can bundle the assets directory and call this after plugins_loaded.
if ( ! function_exists( 'pera_ui_v1_load' ) ) {
    function pera_ui_v1_load( string $base, string $version ): void {
        if ( defined( 'PERA_UI_VERSION' ) && 1 === (int) PERA_UI_VERSION ) {
            $base = PERA_UI_ASSETS;
            $version = PERA_UI_VERSION;
        }
        $base = trailingslashit( $base );
        $deps = array();
        foreach ( array( 'identity', 'typography', 'layout', 'buttons', 'cards', 'forms', 'tables', 'navigation', 'notifications', 'modals', 'utilities' ) as $part ) {
            $handle = 'pera-ui-v1-' . $part;
            wp_register_style( $handle, $base . 'css/' . $part . '.css', $deps, $version );
            $deps = array( $handle );
        }
        wp_register_style( 'pera-ui-v1', false, $deps, $version );
        wp_enqueue_style( 'pera-ui-v1' );
        wp_enqueue_script( 'pera-ui-v1', $base . 'js/appearance.js', array(), $version, false );
    }
}
