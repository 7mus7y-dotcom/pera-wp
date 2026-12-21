<?php
/** Standalone regression checks. No database or network required. */
define( 'ABSPATH', __DIR__ );
define( 'PERA_ML_GEO_COUNTRY_SOURCE', 'server' );
require dirname( __DIR__ ) . '/includes/class-geo-redirect.php';
require dirname( __DIR__ ) . '/includes/class-country-visibility.php';
require dirname( __DIR__ ) . '/admin/class-country-visibility-box.php';

class VisibilityDB {
	public $postmeta = 'wp_postmeta';
	public $posts = 'wp_posts';
	public $last_error = '';
	public function prepare( $sql, $value ) {
		check_visibility( count( $value ) === substr_count( $sql, '%s' ) && in_array( 'page', $value, true ), 'Page rule SQL' );
		return $sql;
	}
	public function get_results( $sql ) {
		$rows = array();
		foreach ( $GLOBALS['meta'] as $id => $values ) {
			if ( isset( $values[ Pera_ML_Country_Visibility::META ] ) ) {
				$rows[] = (object) array( 'post_id' => $id, 'meta_value' => $values[ Pera_ML_Country_Visibility::META ] );
			}
		}
		return $rows;
	}
}
class VisibilityUser {
	public $roles = array();
	public function exists() { return (bool) $this->roles; }
}
class VisibilityQuery {
	public $vars = array();
	public $query, $query_vars, $post, $posts, $post_count, $found_posts, $max_num_pages, $queried_object, $queried_object_id;
	public $main = false;
	public $not_found = false;
	public function is_feed() { return false; }
	public function is_embed() { return false; }
	public function is_trackback() { return false; }
	public function fill_query_vars( $vars ) { return $vars; }
	public function set_404() {
		$this->not_found = true;
		$this->single = false;
	}
	public $single = false;
	public $is_posts_page = false;
	public $id = 11;
	public $type = 'post';
	public function get( $key ) { return $this->vars[ $key ] ?? ''; }
	public function set( $key, $value ) { $this->vars[ $key ] = $value; }
	public function is_main_query() { return $this->main || $this->single; }
	public function is_singular( $types = array() ) { return $this->single && ( ! $types || in_array( $this->type, $types, true ) ); }
	public function get_queried_object_id() { return $this->id; }
}
class VisibilityRequest extends ArrayObject {
	public $route;
	public function get_route() { return $this->route; }
}
class WP_Error {
	public $status;
	public function __construct( $code, $message, $data ) { $this->status = $data['status']; }
}
function wp_doing_cron() { return false; }
function wp_get_current_user() { return $GLOBALS['user']; }
function wp_is_post_revision() { return false; }
function wp_verify_nonce( $value, $action ) { return $action === $value; }
function wp_unslash( $value ) { return $value; }
function current_user_can( $cap, $id ) { return 'edit_post' === $cap && $GLOBALS['edit']; }
function wp_json_encode( $value ) { return json_encode( $value ); }
function update_post_meta( $id, $key, $value ) { $GLOBALS['meta'][ $id ][ $key ] = $value; }
function delete_post_meta( $id, $key ) { unset( $GLOBALS['meta'][ $id ][ $key ] ); }
function get_post_meta( $id, $key ) { return $GLOBALS['meta'][ $id ][ $key ] ?? ''; }
function get_post_type_object( $type ) { return (object) array( 'rest_base' => array( 'post' => 'posts', 'property' => 'listings', 'page' => 'pages' )[ $type ], 'rest_namespace' => 'wp/v2' ); }
function absint( $n ) { return abs( (int) $n ); }
function wp_is_json_request() { return false; }
function nocache_headers() { $GLOBALS['no_cache'] = true; }
function status_header( $status ) { $GLOBALS['http_status'] = $status; }
function remove_action( $hook, $callback ) { $GLOBALS['removed'][ $hook ][] = $callback; }
function check_denial( $policy, $original ) {
	$query = clone $original;
	$query->post = $query->queried_object = (object) array( 'ID' => $query->id );
	$query->posts = array( $query->post );
	$query->post_count = $query->found_posts = $query->max_num_pages = 1;
	$query->query = $query->query_vars = array( 'p' => $query->id, 'name' => 'restricted' );
	$query->queried_object_id = $query->id;
	$saved = $GLOBALS['post'] ?? null;
	$GLOBALS['post'] = $query->post;
	$GLOBALS['no_cache'] = false;
	$GLOBALS['http_status'] = 0;
	$GLOBALS['removed'] = array();
	check_visibility( true === $policy->protect_single( false, $query ) && $query->not_found && ! $query->is_posts_page, 'Theme 404' );
	check_visibility( 404 === $GLOBALS['http_status'] && $GLOBALS['no_cache'], 'Uncached HTTP 404' );
	check_visibility( ! $GLOBALS['post'] && ! $query->post && ! $query->posts && ! $query->queried_object && ! $query->queried_object_id, 'No restricted post in template' );
	check_visibility( ! $query->post_count && ! $query->found_posts && ! $query->max_num_pages, 'Empty 404 loop' );
	check_visibility( array( 'error' => '404' ) === $query->query_vars && $query->query === $query->query_vars, 'Clear direct query identifiers' );
	check_visibility( array( 'redirect_canonical', 'wp_old_slug_redirect' ) === $GLOBALS['removed']['template_redirect'], 'Disable permalink guesses' );
	$GLOBALS['post'] = $saved;
}
function check_visibility( $result, $message ) {
	if ( ! $result ) throw new RuntimeException( $message );
	++$GLOBALS['checks'];
}
function policy_for( $country ) {
	$_SERVER['GEOIP_COUNTRY_CODE'] = $country;
	return new Pera_ML_Country_Visibility( new Pera_ML_Geo_Redirect( null, null ) );
}

$meta = array();
$checks = 0;
$wpdb = new VisibilityDB();
$user = new VisibilityUser();
$box = new Pera_ML_Country_Visibility_Box();
$edit = true;
foreach ( array( 11 => 'post', 22 => 'property', 33 => 'attachment', 44 => 'page' ) as $id => $type ) {
	$_POST = array( 'pera_country_nonce' => 'pera_country_' . $id, 'pera_country_mode' => 'exclude', 'pera_countries' => array( 'TR', 'TR' ), 'pera_nosnippet' => '1' );
	$box->save( $id, (object) array( 'post_type' => $type ) );
}
check_visibility( ! isset( $meta[33] ) && isset( $meta[44]['_pera_country_rule'] ) && '1' === $meta[22]['_pera_nosnippet'], 'Scope and snippet flag' );
$_POST = array( 'pera_country_mode' => 'worldwide', 'pera_country_nonce' => 'incorrect' );
$post = (object) array( 'post_type' => 'post', 'ID' => 11 );
$box->save( 11, $post );
$_POST['pera_country_nonce'] = 'pera_country_11';
$edit = false;
$box->save( 11, $post );
$edit = true;
check_visibility( isset( $meta[11]['_pera_nosnippet'] ), 'Nonce and editor cap required' );
$_SERVER['HTTP_CF_IPCOUNTRY'] = 'US';
$tr = policy_for( 'TR' );
check_visibility( ! $tr->visible( 11 ) && ! $tr->visible( 22 ) && $tr->visible( 33 ), 'Guest and spoofed header' );
foreach ( array( 'subscriber', 'manager', 'editor', 'customer', 'administrator', 'employee' ) as $role ) {
	$user->roles = array( $role );
	$allowed = in_array( $role, array( 'administrator', 'employee' ), true );
	check_visibility( $tr->visible( 11 ) === $allowed && $tr->visible( 22 ) === $allowed && $tr->visible( 44 ) === $allowed, $role );
}
$user->roles = array();
check_visibility( ! $tr->visible( 22 ), 'Logout' );
check_visibility( policy_for( 'IR' )->visible( 11 ), 'Iran can read excluded-Türkiye guide' );
check_visibility( ! policy_for( 'XX' )->visible( 11 ), 'Unknown IP fails closed' );
$only = array( 'mode' => 'only', 'countries' => array( 'IR', 'GB' ) );
foreach ( array( 'IR' => true, 'GB' => true, 'TR' => false, '' => false ) as $country => $expected ) {
	check_visibility( Pera_ML_Country_Visibility::permits( $only, $country ) === $expected, 'Only list ' . $country );
}
check_visibility( ! Pera_ML_Country_Visibility::permits( array( 'mode' => 'exclude', 'countries' => array() ), 'US' ), 'Empty restriction' );
$query = new VisibilityQuery();
$query->set( 'suppress_filters', true );
$query->set( 'post__in', array( 22, 11 ) );
$tr->filter_query( $query );
check_visibility( array( 0 ) === $query->get( 'post__in' ), 'Prevent empty includes from selecting all' );
$query->vars = array( 'suppress_filters' => true, 'p' => 22 );
$tr->filter_query( $query );
check_visibility( 0 === $query->get( 'p' ) && array( 0 ) === $query->get( 'post__in' ), 'Suppressed single-ID query' );
$query->vars = array( 'suppress_filters' => true, 'post__not_in' => array( 9 ) );
$tr->filter_query( $query );
check_visibility( array( 9, 11, 22, 44 ) === $query->get( 'post__not_in' ), 'Keep exclusions' );
check_visibility( false !== strpos( $tr->where( '', $query ), 'wp_posts.ID NOT IN (11,22,44)' ), 'Collection SQL' );
check_visibility( false !== strpos( $tr->adjacent( '' ), 'p.ID NOT IN (11,22,44)' ), 'Adjacent posts' );
check_visibility( ! $tr->sitemap( array( 'loc' => '/guide/' ), $post ) && ! $tr->embed( array( 'title' => 'secret' ), $post ), 'Sitemap and embed' );
$request = new VisibilityRequest();
foreach ( array( '/wp/v2/pages/44', '/wp/v2/posts/11', '/wp/v2/listings/22', '/wp/v2/listings/22/revisions' ) as $route ) {
	$request->route = $route;
	check_visibility( 404 === $tr->rest( null, null, $request )->status, $route );
}
$request->route = '/wp/v2/posts/33';
$request['id'] = 11;
check_visibility( 404 === $tr->rest( null, null, $request )->status, 'ID override' );
$query = new VisibilityQuery();
foreach ( array( 'post', 'property' ) as $type ) {
	$query->type = $type;
	$query->set( 'post_type', $type );
	foreach ( array( true, false ) as $main ) {
		$query->main = $main;
		$where = ' AND wp_posts.post_status = "publish"';
		check_visibility( $where . ' AND wp_posts.ID NOT IN (11,22,44)' === $tr->where( $where, $query ), 'Country exclusion for main and secondary ' . $type . ' archives' );
		check_visibility( $where === policy_for( 'GB' )->where( $where, $query ), 'Permitted archive unchanged' );
	}
}
$query->vars = array( 'suppress_filters' => true, 'post__in' => array( 11, 22, 55 ) );
$tr->filter_query( $query );
check_visibility( array( 55 ) === $query->get( 'post__in' ), 'Keep only the permitted featured item' );
$query = new VisibilityQuery();
$query->single = true;
check_denial( $tr, $query );
$query->type = 'property';
$query->id = 22;
check_denial( $tr, $query );
check_visibility( false === policy_for( 'GB' )->protect_single( false, $query ) && ! $query->not_found, 'Permitted property remains accessible' );
$user->roles = array( 'employee' );
check_visibility( null === $tr->rest( null, null, $request ) && false === $tr->protect_single( false, $query ), 'Employee preview' );
$user->roles = array();
$page = (object) array( 'ID' => 44, 'object_id' => 44, 'type' => 'post_type' );
check_visibility( ! $tr->sitemap( array( 'loc' => '/about/' ), $page ) && ! $tr->menu( array( $page ) ), 'Page discovery' );
$query = new VisibilityQuery();
$query->vars = array( 'suppress_filters' => true, 'page_id' => 44 );
$tr->filter_query( $query );
check_visibility( 0 === $query->get( 'page_id' ) && array( 0 ) === $query->get( 'post__in' ), 'Suppressed page query' );
$query->type = 'page';
$query->id = 44;
$allowed_region = policy_for( 'GB' );
foreach ( array( false, true ) as $index ) {
	$query->single = ! $index;
	$query->is_posts_page = $index;
	check_denial( $tr, $query );
	check_visibility( false === $allowed_region->protect_single( false, $query ), 'Public in permitted region' );
	foreach ( array( 'employee', 'administrator' ) as $role ) {
		$user->roles = array( $role );
		check_visibility( false === $tr->protect_single( false, $query ), 'Page preview ' . $role );
	}
	$user->roles = array();
}
$box->save( 11, $post );
$tr->invalidate( 1, 11, Pera_ML_Country_Visibility::META );
$_SERVER['GEOIP_COUNTRY_CODE'] = 'TR';
check_visibility( $tr->visible( 11 ) && ! $tr->visible( 22 ), 'Restore worldwide' );
echo "Country visibility: $checks checks passed\n";
