<?php
defined( 'ABSPATH' ) || exit;

/** Mirror the existing WordPress sitemap pages with the theme's exclusions intact. */
final class Pera_ML_Persian_Sitemap extends WP_Sitemaps_Provider {
	private $source;
	private $router;

	public function __construct( $name, $type, $source, $router ) {
		$this->name = $name;
		$this->object_type = $type;
		$this->source = $source;
		$this->router = $router;
	}

	public function get_object_subtypes() {
		return $this->source->get_object_subtypes();
	}

	public function get_max_num_pages( $object_subtype = '' ) {
		return $this->source->get_max_num_pages( $object_subtype );
	}

	public function get_url_list( $page_num, $object_subtype = '' ) {
		$items = array();
		$types = $this->get_object_subtypes();
		if ( ! isset( $types[ $object_subtype ] ) ) return $items;
		foreach ( $this->source->get_url_list( $page_num, $object_subtype ) as $entry ) {
			if ( empty( $entry['loc'] ) ) continue;
			$url = $this->router->url_for_language( $entry['loc'], 'fa' );
			if ( $url !== $entry['loc'] ) $items[] = array( 'loc' => $url );
		}
		return $items;
	}
}
