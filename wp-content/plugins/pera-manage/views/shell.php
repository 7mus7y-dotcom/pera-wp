<?php
defined( 'ABSPATH' ) || exit;
$icons = array(
    'overview' => 'home', 'properties' => 'building', 'content' => 'notes',
    'property-health' => 'shield-check', 'translations' => 'map',
    'users' => 'users', 'tools' => 'filter-sliders', 'performance' => 'chart',
);
$icon = static function ( string $name ) use ( $ui ): void {
    echo '<svg class="pera-icon" aria-hidden="true"><use href="' . esc_url( $ui . 'icons/symbols.svg#po-i-' . $name ) . '"></use></svg>';
};
?><!doctype html>
<html <?php language_attributes(); ?> data-pera-ui data-pera-preference data-pera-preference-key="pera-manage:appearance">
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow,noarchive">
<link rel="icon" href="<?php echo esc_url( get_stylesheet_directory_uri() . '/logos-icons/favicon-32x32.png' ); ?>">
<title><?php echo esc_html( $section_title . ' | ' . get_bloginfo( 'name' ) ); ?></title>
<?php wp_print_styles( array( 'pera-manage-css' ) ); ?>
<?php wp_print_scripts( array( 'pera-ui-v1' ) ); ?>
</head>
<body class="pm-root">
<a class="pm-skip pera-btn" href="#pm-main">Skip to content</a>
<aside class="pera-rail pm-rail">
    <div class="pm-brand">
        <a href="<?php echo esc_url( self::url() ); ?>"><img src="<?php echo esc_url( $ui . 'pera.svg' ); ?>" alt="Pera Property">Manage</a>
        <button type="button" id="pm-toggle" aria-controls="pm-links" aria-expanded="false" hidden><?php $icon( 'bars' ); ?> Menu</button>
    </div>
    <div id="pm-links">
        <nav class="pera-nav" aria-label="Management menu">
            <span class="pm-group">Website</span>
            <?php foreach ( $navigation as $key => $label ) : ?>
            <a href="<?php echo esc_url( self::url( $key ) ); ?>" <?php echo $view === $key ? 'aria-current="page"' : ''; ?>><?php $icon( $icons[ $key ] ); echo esc_html( $label ); ?></a>
            <?php endforeach; ?>
            <?php if ( self::can_edit_in_admin() ) : ?>
            <span class="pm-group">Design systems</span>
            <a href="<?php echo esc_url( home_url( '/manage/website-design-system/' ) ); ?>"><?php $icon( 'gallery-stack' ); ?>Website design system</a>
            <?php if ( function_exists( 'pera_ui_gallery_url' ) ) : ?>
            <a href="<?php echo esc_url( pera_ui_gallery_url() ); ?>"><?php $icon( 'floor-plan' ); ?>Plugin design system</a>
            <?php endif; ?>
            <?php endif; ?>
            <span class="pm-group">Shortcuts</span>
            <?php if ( self::can_edit_in_admin() ) : ?>
            <a href="<?php echo esc_url( admin_url() ); ?>"><?php $icon( 'wp-admin' ); ?>WP Admin</a>
            <?php endif; ?>
            <?php if ( self::crm_access() ) : ?>
            <a href="<?php echo esc_url( home_url( '/crm/' ) ); ?>"><?php $icon( 'users' ); ?>CRM</a>
            <?php endif; ?>
            <a href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php $icon( 'property' ); ?>View website</a>
        </nav>
        <div class="pm-user">
            <strong><?php echo esc_html( wp_get_current_user()->display_name ); ?></strong>
            <a href="<?php echo esc_url( wp_logout_url( home_url( '/' ) ) ); ?>">Log out</a>
        </div>
    </div>
</aside>
<main id="pm-main" class="pm-content" tabindex="-1">
    <header class="pera-row pera-between pm-head">
        <div>
            <span class="pera-label">Website management</span>
            <h1 class="pera-title"><?php echo esc_html( $section_title ); ?></h1>
        </div>
        <div class="pm-modes" role="group" aria-label="Appearance">
            <?php foreach ( array( 'system' => 'wp-admin', 'light' => 'sun', 'dark' => 'moon' ) as $mode => $symbol ) : ?>
            <button type="button" class="pera-btn pera-btn--ghost" data-pera-mode="<?php echo esc_attr( $mode ); ?>"><?php $icon( $symbol ); echo esc_html( ucfirst( $mode ) ); ?></button>
            <?php endforeach; ?>
        </div>
    </header>
