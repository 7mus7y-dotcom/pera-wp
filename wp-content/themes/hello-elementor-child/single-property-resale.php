<?php
defined( 'ABSPATH' ) || exit;
if ( ! current_user_can( 'manage_options' ) || empty( $GLOBALS['pera_resale_preview_unit'] ) ) wp_die( 'Preview unavailable.', '', array( 'response'=>404 ) );
require get_stylesheet_directory() . '/single-property.php';
