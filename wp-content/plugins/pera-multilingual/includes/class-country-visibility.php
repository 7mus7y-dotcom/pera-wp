<?php
defined( 'ABSPATH' ) || exit;

/** One rule per original post ID, shared by all translated URLs. */
final class Pera_ML_Country_Visibility {
	const TYPES = array( 'post', 'property', 'page' );
	const META = '_pera_country_rule';
	private $geo;
	private $rules;
	private $denied;
	private $blog;

	public function __construct( $geo ) {
		$this->geo = $geo;
	}

	public function hooks() {
		add_action( 'init', array( $this, 'cache_policy' ), 1 );
		add_filter( 'pre_handle_404', array( $this, 'protect_single' ), -100, 2 );
		add_action( 'pre_get_posts', array( $this, 'filter_query' ), PHP_INT_MAX );
		add_filter( 'posts_where', array( $this, 'where' ), PHP_INT_MAX, 2 );
		add_filter( 'get_previous_post_where', array( $this, 'adjacent' ), PHP_INT_MAX );
		add_filter( 'get_next_post_where', array( $this, 'adjacent' ), PHP_INT_MAX );
		add_filter( 'wp_sitemaps_posts_entry', array( $this, 'sitemap' ), PHP_INT_MAX, 2 );
		add_filter( 'rest_request_before_callbacks', array( $this, 'rest' ), 10, 3 );
		add_filter( 'oembed_response_data', array( $this, 'embed' ), PHP_INT_MAX, 2 );
		add_filter( 'wp_get_nav_menu_items', array( $this, 'menu' ), PHP_INT_MAX );
		add_action( 'pre_get_comments', array( $this, 'comments' ), PHP_INT_MAX );
		foreach ( array( 'added_post_meta', 'updated_post_meta', 'deleted_post_meta' ) as $hook ) {
			add_action( $hook, array( $this, 'invalidate' ), 10, 3 );
		}
	}

	public static function permits( $rule, $country ) {
		if ( ! is_array( $rule ) || empty( $country ) || empty( $rule['countries'] ) || ! is_array( $rule['countries'] ) ) return false;
		$match = in_array( $country, $rule['countries'], true );
		$mode = $rule['mode'] ?? '';
		return ( 'only' === $mode && $match ) || ( 'exclude' === $mode && ! $match );
	}

	public function invalidate( $meta_id, $post_id, $key ) {
		if ( self::META === $key ) {
			$this->rules = null;
			$this->denied = null;
		}
	}

	/** Only fetch explicitly restricted IDs. Never share a visitor's result via an object cache. */
	private function rules() {
		global $wpdb;
		if ( $this->blog !== $wpdb->postmeta ) {
			$this->blog = $wpdb->postmeta;
			$this->rules = $this->denied = null;
		}
		if ( null === $this->rules ) {
			$types = implode( ',', array_fill( 0, count( self::TYPES ), '%s' ) );
			$rows = $wpdb->get_results( $wpdb->prepare(
				"SELECT pm.post_id, pm.meta_value FROM {$wpdb->postmeta} pm
				INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
				WHERE pm.meta_key = %s AND p.post_type IN ($types) AND p.post_status <> 'trash'",
				array_merge( array( self::META ), self::TYPES )
			) );
			if ( ! is_array( $rows ) || $wpdb->last_error ) wp_die( 'Service unavailable', '', array( 'response' => 503 ) );
			$this->rules = $rows;
		}
		return $this->rules;
	}

	public function cache_policy() {
		if ( ! $this->rules() ) return;
		// Any page may include a listing, navigation link, or related article.
		if ( ! defined( 'DONOTCACHEPAGE' ) ) define( 'DONOTCACHEPAGE', true );
		if ( ! headers_sent() ) {
			$this->private_headers();
			header_register_callback( array( $this, 'private_headers' ) );
		}
	}

	public function private_headers() {
		header( 'Cache-Control: private, no-store, max-age=0, must-revalidate', true );
		header( 'CDN-Cache-Control: no-store', true );
		header( 'Surrogate-Control: no-store', true );
		header_remove( 'ETag' );
		header_remove( 'Last-Modified' );
	}

	private function blocked() {
		if ( ( defined( 'WP_CLI' ) && WP_CLI ) || wp_doing_cron() ) return array();
		$rules = $this->rules();
		if ( ! $rules ) return array();
		// Check the current identity each time, including after REST authentication.
		$user = wp_get_current_user();
		if ( $user->exists() && array_intersect( array( 'administrator', 'employee' ), (array) $user->roles ) ) return array();
		if ( null === $this->denied ) {
			$country = $this->geo->country();
			$this->denied = array();
			foreach ( $rules as $row ) {
				if ( ! self::permits( json_decode( $row->meta_value, true ), $country ) ) {
					$id = (int) $row->post_id;
					$this->denied[ $id ] = $id;
				}
			}
		}
		return $this->denied;
	}

	public function visible( $id ) {
		return ! isset( $this->blocked()[ (int) $id ] );
	}

	public function protect_single( $preempt, $query ) {
		// WordPress treats the assigned posts page as an archive, even on its own URL.
		if ( ! $query->is_posts_page && ! $query->is_singular( self::TYPES ) ) return $preempt;
		$id = $query->get_queried_object_id();
		if ( ! $this->visible( $id ) ) {
			// Keep non-page requests empty. REST has its own not-found response.
			if ( $query->is_feed() || $query->is_embed() || $query->is_trackback() || wp_is_json_request() ) {
				nocache_headers();
				status_header( 404 );
				exit;
			}

			// set_404() changes flags but retains the resolved post and loop.
			// Clear them before set_404 hooks, globals and the theme can read them.
			$query->posts = array();
			$query->post = null;
			$query->post_count = 0;
			$query->found_posts = 0;
			$query->max_num_pages = 0;
			$query->queried_object = null;
			$query->queried_object_id = 0;
			$query->is_posts_page = false;
			$query->query = array( 'error' => '404' );
			$query->query_vars = $query->fill_query_vars( $query->query );
			$GLOBALS['post'] = null;
			// Do not let WordPress redirect a denied slug to a guessed permalink.
			remove_action( 'template_redirect', 'redirect_canonical' );
			remove_action( 'template_redirect', 'wp_old_slug_redirect' );
			$query->set_404();
			nocache_headers();
			status_header( 404 );
			// Preempt core status handling, then let the normal 404 template load.
			return true;
		}
		if ( '1' === get_post_meta( $id, '_pera_nosnippet', true ) && ! headers_sent() ) {
			header( 'X-Robots-Tag: nosnippet', false );
		}
		return $preempt;
	}

	public function filter_query( $query ) {
		// Resolve direct requests before denying them, avoiding slug guessing and geo redirects.
		if ( $query->is_main_query() && $query->is_singular() ) return;
		$ids = $this->blocked();
		if ( ! $ids ) return;
		// get_posts() normally suppresses SQL filters. Core ignores post__not_in with post__in.
		if ( ! $query->get( 'suppress_filters' ) ) return;
		if ( isset( $ids[ absint( $query->get( 'p' ) ) ] ) || isset( $ids[ absint( $query->get( 'page_id' ) ) ] ) ) {
			$query->set( 'page_id', 0 );
			$query->set( 'p', 0 );
			$query->set( 'post__in', array( 0 ) );
			return;
		}
		$include = $query->get( 'post__in' );
		if ( $include ) {
			$allowed = array_diff( array_map( 'absint', (array) $include ), $ids );
			$query->set( 'post__in', $allowed ? array_values( $allowed ) : array( 0 ) );
		} else {
			$query->set( 'post__not_in', array_values( array_unique( array_merge( (array) $query->get( 'post__not_in' ), $ids ) ) ) );
		}
	}

	public function where( $where, $query ) {
		global $wpdb;
		if ( $query->is_main_query() && $query->is_singular() ) return $where;
		$ids = $this->blocked();
		return $ids ? $where . " AND {$wpdb->posts}.ID NOT IN (" . implode( ',', $ids ) . ')' : $where;
	}

	public function adjacent( $where ) {
		$ids = $this->blocked();
		return $ids ? $where . ' AND p.ID NOT IN (' . implode( ',', $ids ) . ')' : $where;
	}

	public function sitemap( $entry, $post ) {
		return $this->visible( $post->ID ) ? $entry : false;
	}

	public function embed( $data, $post ) {
		return $this->visible( $post->ID ) ? $data : false;
	}

	public function menu( $items ) {
		return array_values( array_filter( $items, function ( $item ) {
			return 'post_type' !== $item->type || $this->visible( $item->object_id );
		} ) );
	}

	public function comments( $query ) {
		$ids = $this->blocked();
		if ( ! $ids ) return;
		$vars = &$query->query_vars;
		$vars['post__not_in'] = array_merge( (array) ( $vars['post__not_in'] ?? array() ), $ids );
		if ( ! empty( $vars['post__in'] ) ) $vars['post__in'] = array_values( array_diff( $vars['post__in'], $ids ) ) ?: array( 0 );
	}

	public function rest( $response, $handler, $request ) {
		if ( ! $this->blocked() ) return $response;
		$route = $request->get_route();
		$id = 0;
		foreach ( self::TYPES as $type ) {
			$object = get_post_type_object( $type );
			if ( ! $object ) continue;
			$base = '/' . ( $object->rest_namespace ?: 'wp/v2' ) . '/' . ( $object->rest_base ?: $type );
			if ( preg_match( '~^' . preg_quote( $base, '~' ) . '/([0-9]+)(?:/|$)~i', $route, $match ) ) {
				$id = (int) $match[1];
				// The REST controller may resolve an ID parameter ahead of the path.
				if ( isset( $request['id'] ) && ! $this->visible( (int) $request['id'] ) ) {
					return new WP_Error( 'rest_not_found', 'Not found.', array( 'status' => 404 ) );
				}
				break;
			}
		}
		if ( preg_match( '~^/wp/v2/comments/([0-9]+)~i', $route, $match ) ) {
			$comment = get_comment( (int) $match[1] );
			if ( $comment ) $id = (int) $comment->comment_post_ID;
		}
		if ( $id && ! $this->visible( $id ) ) return new WP_Error( 'rest_not_found', 'Not found.', array( 'status' => 404 ) );
		return $response;
	}
}

function pera_ml_country_visible( $id ) {
	return $GLOBALS['pera_ml_country_visibility']->visible( $id );
}
