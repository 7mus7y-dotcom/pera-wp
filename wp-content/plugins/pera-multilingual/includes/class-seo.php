<?php
defined( 'ABSPATH' ) || exit;

final class Pera_ML_SEO {
	private $registry; private $router; private $storage;
	public function __construct( $registry, $router, $storage ) { $this->registry = $registry; $this->router = $router; $this->storage = $storage; }
	public function hooks() {
		add_action( 'wp_sitemaps_init', array( $this, 'persian_sitemaps' ), 20 );
		add_action( 'template_redirect', array( $this, 'protect_persian_preview' ), -110 );
		add_action( 'wp_head', array( $this, 'alternates' ), 2 );
		add_filter( 'pre_get_document_title', array( $this, 'document_title' ), 50 );
		add_filter( 'rank_math/frontend/canonical', array( $this, 'canonical' ) );
	}
	public function persian_sitemaps( $server ) {
		if ( ! isset( $this->registry->publicly_available()['fa'] ) ) return;
		require_once __DIR__ . '/class-persian-sitemap.php';
		foreach ( array( 'posts' => 'post', 'taxonomies' => 'term' ) as $name => $type ) {
			$source = $server->registry->get_provider( $name );
			if ( ! $source ) continue;
			$key = 'fa' . $name;
			$server->registry->add_provider( $key, new Pera_ML_Persian_Sitemap( $key, $type, $source, $this->router ) );
		}
	}

	public function protect_persian_preview() {
		if ( 'fa' !== $this->router->current_language() || isset( $this->registry->publicly_available()['fa'] ) ) return;
		if ( ! defined( 'DONOTCACHEPAGE' ) ) define( 'DONOTCACHEPAGE', true );
		nocache_headers();
		header( 'X-Robots-Tag: noindex, nofollow', true );
		if ( ! current_user_can( 'edit_others_posts' ) ) {
			status_header( 404 );
			exit;
		}
	}
	public function current_url() { $uri = isset( $_SERVER['REQUEST_URI'] ) ? strtok( wp_unslash( (string) $_SERVER['REQUEST_URI'] ), '?' ) : '/'; return home_url( $uri ); }
	public function canonical( $canonical = '' ) { return $this->router->is_translated() ? $this->current_url() : $canonical; }
	public function document_title( $title ) {
		if ( ! $this->router->is_translated() || ! is_singular() ) return $title;
		$id = get_queried_object_id(); $source = get_post_meta( $id, 'seo_title', true );
		if ( '' === $source ) $source = function_exists( 'get_post_field' ) ? get_post_field( 'post_title', $id ) : get_the_title( $id );
		$translated = $source;
		if ( function_exists( 'pera_ml_field' ) ) {
			$translated = pera_ml_field( $id, 'seo_title', $source );
		} else {
			// Keep the service independently testable while applying the same
			// stored/non-blank contract as the public field reader.
			$row = $this->storage->get( 'post', $id, 'meta:seo_title', $this->router->current_language(), $source );
			if ( is_array( $row ) && ( ! isset( $row['status'] ) || in_array( $row['status'], array( 'current', 'stale' ), true ) ) && isset( $row['translated_text'] ) && is_string( $row['translated_text'] ) && '' !== trim( (string) $row['translated_text'] ) ) {
				$translated = $row['translated_text'];
			}
		}
		return (string) $translated !== (string) $source ? wp_strip_all_tags( $translated ) : $title;
	}
	public function alternates() {
		if ( is_404() || is_admin() ) return;
		$current = $this->current_url();
		foreach ( $this->registry->publicly_available() as $code => $language ) {
			$hreflang = isset( $language['hreflang'] ) ? $language['hreflang'] : $code;
			echo '<link rel="alternate" hreflang="' . esc_attr( $hreflang ) . '" href="' . esc_url( $this->router->url_for_language( $current, $code ) ) . '" />' . "\n";
		}
		echo '<link rel="alternate" hreflang="x-default" href="' . esc_url( $this->router->url_for_language( $current, 'en' ) ) . '" />' . "\n";
	}
}
