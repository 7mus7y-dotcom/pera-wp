<?php
/**
 * Plugin Name: Pera Manage
 * Description: Website administration hub with optional staff access planning.
 * Version: 0.4.0
 */
defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/inc/dashboard.php';

final class Pera_Manage {
    private const VERSION = '0.4.0';
    private const CAPS_VERSION = '0.3.0';
    private const ACCESS_CAP = 'pera_access_manage_dashboard';

    public static function grant_access(): void {
        foreach ( array( 'administrator', 'manager', 'employee' ) as $name ) {
            $role = get_role( $name );
            if ( $role && ! $role->has_cap( self::ACCESS_CAP ) ) $role->add_cap( self::ACCESS_CAP );
        }
        update_option( 'pera_manage_role_caps_version', self::CAPS_VERSION, false );
    }

    public static function boot(): void {
        register_activation_hook( __FILE__, array( __CLASS__, 'grant_access' ) );
        add_action( 'init', static function (): void {
            if ( get_option( 'pera_manage_role_caps_version' ) !== self::CAPS_VERSION ) self::grant_access();
        }, 30 );
        add_filter( 'login_redirect', array( __CLASS__, 'login_redirect' ), 99, 3 );
        // Bypass WordPress content routing: this is a private, plugin-owned shell.
        add_action( 'template_redirect', array( __CLASS__, 'route' ), -200 );
        add_filter( 'robots_txt', array( __CLASS__, 'robots' ), 10, 2 );
    }

    /** This intentionally grants no editing capability of its own. */
    private static function allowed(): bool {
        // The theme currently redirects non-managers away from wp-admin.
        return current_user_can( self::ACCESS_CAP );
    }

    private static function can_edit_in_admin(): bool {
        return current_user_can( 'manage_options' );
    }

    public static function login_redirect( $redirect_to, $requested_redirect_to, $user ) {
        if ( ! $user instanceof WP_User || ! user_can( $user, self::ACCESS_CAP ) ) return $redirect_to;
        // Public login forms submit their legacy client landing pages as explicit targets.
        // Treat those as defaults for staff, but preserve genuine deep links.
        $dashboard = home_url( '/manage/' );
        if ( ! is_string( $requested_redirect_to ) || '' === trim( $requested_redirect_to ) ) return $dashboard;

        $target = wp_validate_redirect( $requested_redirect_to, '' );
        if ( '' === $target ) return $dashboard;

        $path = wp_parse_url( $target, PHP_URL_PATH );
        $home_path = trailingslashit( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ) );
        if ( is_string( $path ) && 0 === strpos( $path, $home_path ) ) {
            $relative = trim( substr( $path, strlen( $home_path ) ), '/' );
            // Match canonical and language-prefixed client landing routes only.
            if ( preg_match( '~^(?:[a-z]{2,3}(?:-[a-zA-Z]{2,8})*/)?(?:my-favourites|client-portal)$~i', $relative ) ) {
                return $dashboard;
            }
        }

        return $redirect_to;
    }

    private static function request_section(): string {
        if ( self::users_path() ) return 'users';
        if ( self::performance_path() ) return 'performance';
        $view = isset( $_GET['view'] ) && is_string( $_GET['view'] )
            ? sanitize_key( wp_unslash( $_GET['view'] ) ) : 'overview';
        return in_array( $view, array( 'overview', 'properties', 'content', 'translations', 'tools', 'property-health' ), true )
            ? $view : 'overview';
    }

    private static function canonical_path(): string {
        $home_path = (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH );
        return trailingslashit( $home_path ) . 'manage/';
    }

    private static function users_path(): bool {
        $path = wp_parse_url( wp_unslash( (string) ( $_SERVER['REQUEST_URI'] ?? '' ) ), PHP_URL_PATH );
        return is_string( $path ) && untrailingslashit( $path ) === self::canonical_path() . 'users';
    }

    private static function performance_path(): bool {
        $uri = isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( (string) $_SERVER['REQUEST_URI'] ) : '';
        $path = wp_parse_url( $uri, PHP_URL_PATH );
        return is_string( $path ) && untrailingslashit( $path ) === self::canonical_path() . 'performance';
    }

    private static function matched_path(): bool {
        $uri = isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( (string) $_SERVER['REQUEST_URI'] ) : '';
        $path = wp_parse_url( $uri, PHP_URL_PATH );
        if ( ! is_string( $path ) ) return false;
        return untrailingslashit( $path ) === untrailingslashit( self::canonical_path() );
    }

    public static function robots( string $output, bool $public ): string {
        return $output . "\nDisallow: /manage/\n";
    }

    public static function route(): void {
        $path = wp_parse_url( wp_unslash( (string) ( $_SERVER['REQUEST_URI'] ?? '' ) ), PHP_URL_PATH );
        $guide = is_string( $path ) && untrailingslashit( $path ) === self::canonical_path() . 'website-design-system';
        $users = self::users_path();
        if ( ! $guide && ! $users && ! self::matched_path() && ! self::performance_path() ) return;

        // A path gate is required before any private query is executed.
        if ( ! defined( 'DONOTCACHEPAGE' ) ) define( 'DONOTCACHEPAGE', true );
        nocache_headers();
        header( 'Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0', true );
        header( 'X-Robots-Tag: noindex, nofollow, noarchive', true );
        header( 'Vary: Cookie', false );

        if ( ! is_user_logged_in() ) {
            wp_safe_redirect( wp_login_url( $users ? self::url( 'users' ) : ( $guide ? home_url( '/manage/website-design-system/' ) : ( self::performance_path() ? self::url( 'performance' ) : self::url() ) ) ) );
            exit;
        }
        $admin_only = $users || $guide || in_array( self::request_section(), array( 'performance', 'property-health', 'translations', 'tools' ), true );
        if ( ! self::allowed() || ( $admin_only && ! self::can_edit_in_admin() ) ) {
            status_header( 403 );
            wp_die( esc_html__( 'You do not have permission to access website management.', 'pera-manage' ), '', array( 'response' => 403 ) );
        }

        if ( $users ) {
            if ( ! class_exists( 'Pera\\Core\\AccessPlans' ) ) {
                wp_die( 'Pera Core is required for access planning.', '', array( 'response' => 503 ) );
            }
            if ( 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
                if ( isset( $_POST['staff_action'] ) ) {
                    \Pera\Core\Staff::submit( self::url( 'users' ) );
                }
                \Pera\Core\AccessPlans::submit( self::url( 'users' ) );
            }
        }

        global $wp_query;
        if ( $wp_query instanceof WP_Query ) $wp_query->is_404 = false;
        status_header( 200 );
        if ( $guide ) {
            require __DIR__ . '/views/website-design-system.php';
            exit;
        }
        if ( 'overview' === self::request_section() && isset( $_GET['recent_fragment'] ) && '1' === $_GET['recent_fragment'] ) {
            self::recent_table();
            exit;
        }
        self::render();
        exit;
    }

    private static function url( string $view = 'overview', array $args = array() ): string {
        if ( 'users' === $view ) return add_query_arg( $args, home_url( '/manage/users/' ) );
        if ( 'performance' === $view ) return add_query_arg( $args, home_url( '/manage/performance/' ) );
        $args = array_merge( $view === 'overview' ? array() : array( 'view' => $view ), $args );
        return add_query_arg( $args, home_url( '/manage/' ) );
    }

    /** Allowlisted server-side ordering for paginated property and editorial inventories. */
    private static function sort_state(): array {
        $sort = isset( $_GET['sort'] ) && is_string( $_GET['sort'] )
            ? sanitize_key( wp_unslash( $_GET['sort'] ) ) : 'updated';
        if ( ! in_array( $sort, array( 'title', 'published', 'updated' ), true ) ) $sort = 'updated';
        $default_direction = 'title' === $sort ? 'asc' : 'desc';
        $direction = isset( $_GET['direction'] ) && is_string( $_GET['direction'] )
            ? strtolower( sanitize_key( wp_unslash( $_GET['direction'] ) ) ) : $default_direction;
        if ( ! in_array( $direction, array( 'asc', 'desc' ), true ) ) $direction = $default_direction;
        return array( $sort, $direction );
    }

    private static function sort_query_args( string $sort, string $direction ): array {
        $orderby = array( 'title' => 'title', 'published' => 'date', 'updated' => 'modified' );
        return array( 'orderby' => $orderby[ $sort ], 'order' => strtoupper( $direction ) );
    }

    private static function sort_header( string $label, string $sort_key, string $view, array $filters, string $active_sort, string $direction ): void {
        $active = $active_sort === $sort_key;
        $next_direction = $active
            ? ( 'asc' === $direction ? 'desc' : 'asc' )
            : ( 'title' === $sort_key ? 'asc' : 'desc' );
        $params = array_merge( $filters, array( 'sort' => $sort_key, 'direction' => $next_direction ) );
        // Do not keep pagination when changing the sort: page 1 establishes the new order.
        unset( $params['pg'] );
        echo '<th scope="col" aria-sort="' . esc_attr( $active ? ( 'asc' === $direction ? 'ascending' : 'descending' ) : 'none' ) . '">';
        echo '<a class="pm-sort-link" href="' . esc_url( self::url( $view, $params ) ) . '">';
        echo esc_html( $label ) . '<span class="pm-sort-arrow" aria-hidden="true">' . ( $active ? ( 'asc' === $direction ? '↑' : '↓' ) : '↕' ) . '</span>';
        echo '</a></th>';
    }

    private static function count( string $type, string $status ): int {
        $counts = wp_count_posts( $type, 'readable' );
        return $counts && isset( $counts->$status ) ? (int) $counts->$status : 0;
    }

    private static function properties(): void {
        $search = isset( $_GET['s'] ) && is_string( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
        $status = isset( $_GET['status'] ) && is_string( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : 'all';
        if ( ! in_array( $status, array( 'all', 'publish', 'draft', 'pending', 'future' ), true ) ) $status = 'all';
        if ( ! self::can_edit_in_admin() ) $status = 'publish';
        $kind = isset( $_GET['kind'] ) && is_string( $_GET['kind'] ) ? sanitize_key( wp_unslash( $_GET['kind'] ) ) : 'all';
        if ( ! in_array( $kind, array( 'all', 'project', 'resales' ), true ) ) $kind = 'all';
        $page = isset( $_GET['pg'] ) ? max( 1, absint( $_GET['pg'] ) ) : 1;
        list( $sort, $direction ) = self::sort_state();
        $args = array(
            'post_type' => 'property',
            'post_status' => ! self::can_edit_in_admin() ? 'publish' : ( 'all' === $status ? array( 'publish', 'draft', 'pending', 'future', 'private' ) : $status ),
            'posts_per_page' => 20,
            'paged' => $page,
            's' => $search,
        );
        $args = array_merge( $args, self::sort_query_args( $sort, $direction ) );
        if ( 'all' !== $kind && taxonomy_exists( 'special' ) ) {
            $args['tax_query'] = array( array( 'taxonomy' => 'special', 'field' => 'slug', 'terms' => $kind ) );
        }
        // Extend only this property query, preserving the native search and filters.
        $args['pera_manage_project_search'] = true;
        $project_search = static function ( $sql, $query ) use ( $search ) {
            if ( ! $query->get( 'pera_manage_project_search' ) || '' === $search || '' === trim( $sql ) ) return $sql;
            global $wpdb;
            $native = preg_replace( '/^\s*AND\s+/i', '', trim( $sql ), 1 );
            $match = $wpdb->prepare( "EXISTS (SELECT 1 FROM {$wpdb->postmeta} pm_project WHERE pm_project.post_id = {$wpdb->posts}.ID AND pm_project.meta_key = %s AND pm_project.meta_value LIKE %s)", 'project_name', '%' . $wpdb->esc_like( $search ) . '%' );
            return ' AND ( (' . $native . ') OR ' . $match . ' ) ' . ( is_user_logged_in() ? '' : " AND {$wpdb->posts}.post_password = '' " );
        };
        add_filter( 'posts_search', $project_search, 10, 2 );
        try {
            $query = new WP_Query( $args );
        } finally {
            remove_filter( 'posts_search', $project_search, 10 );
        }

        echo '<div class="pm-title-row pera-row pera-between"><div><p>Find listings and open their existing WordPress editor.</p></div>';
        if ( self::can_edit_in_admin() ) self::link_button( admin_url( 'post-new.php?post_type=property' ), 'Add property' );
        echo '</div><form class="pm-filters pera-card pera-row" method="get" action="' . esc_url( self::url() ) . '">';
        echo '<input type="hidden" name="view" value="properties"><input type="hidden" name="sort" value="' . esc_attr( $sort ) . '"><input type="hidden" name="direction" value="' . esc_attr( $direction ) . '"><label class="pera-field">Search <input class="pera-input" type="search" name="s" value="' . esc_attr( $search ) . '" placeholder="Title, project name or keyword"></label>';
        echo '<label class="pera-field">Status <select class="pera-input" name="status">';
        foreach ( self::can_edit_in_admin() ? array( 'all' => 'All', 'publish' => 'Published', 'draft' => 'Draft', 'pending' => 'Pending', 'future' => 'Scheduled' ) : array( 'publish' => 'Published' ) as $key => $label ) {
            echo '<option value="' . esc_attr( $key ) . '"' . selected( $status, $key, false ) . '>' . esc_html( $label ) . '</option>';
        }
        echo '</select></label><label class="pera-field">Type <select class="pera-input" name="kind">';
        foreach ( array( 'all' => 'All types', 'project' => 'Projects', 'resales' => 'Resales' ) as $key => $label ) {
            echo '<option value="' . esc_attr( $key ) . '"' . selected( $kind, $key, false ) . '>' . esc_html( $label ) . '</option>';
        }
        echo '</select></label><button class="pera-btn pera-btn--primary" type="submit">Filter</button></form>';
        $filters = array( 's' => $search, 'status' => $status, 'kind' => $kind );
        self::table( $query, 'properties', $filters, $sort, $direction );
        self::pagination( $query, 'properties', array_merge( $filters, array( 'sort' => $sort, 'direction' => $direction ) ) );
        wp_reset_postdata();
    }

    private static function content(): void {
        $type = isset( $_GET['type'] ) && 'page' === sanitize_key( wp_unslash( $_GET['type'] ) ) ? 'page' : 'post';
        $search = isset( $_GET['s'] ) && is_string( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
        $status = isset( $_GET['status'] ) && is_string( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : 'all';
        if ( ! in_array( $status, array( 'all', 'publish', 'draft', 'pending', 'future' ), true ) ) $status = 'all';
        if ( ! self::can_edit_in_admin() ) $status = 'publish';
        $page = isset( $_GET['pg'] ) ? max( 1, absint( $_GET['pg'] ) ) : 1;
        list( $sort, $direction ) = self::sort_state();
        $query = new WP_Query( array_merge( array( 'post_type' => $type, 'post_status' => 'all' === $status ? array( 'publish', 'draft', 'pending', 'future', 'private' ) : $status, 'posts_per_page' => 20, 'paged' => $page, 's' => $search ), self::sort_query_args( $sort, $direction ) ) );
        echo '<div class="pm-title-row pera-row pera-between"><div><p>Articles and pages use the existing WordPress editor.</p></div>';
        if ( self::can_edit_in_admin() ) self::link_button( admin_url( 'post-new.php?post_type=' . $type ), 'Add ' . ( 'post' === $type ? 'article' : 'page' ) );
        echo '</div><form class="pm-filters pera-card pera-row" method="get" action="' . esc_url( self::url() ) . '"><input type="hidden" name="view" value="content"><input type="hidden" name="sort" value="' . esc_attr( $sort ) . '"><input type="hidden" name="direction" value="' . esc_attr( $direction ) . '">';
        echo '<label class="pera-field">Content type <select class="pera-input" name="type"><option value="post"' . selected( $type, 'post', false ) . '>Articles</option><option value="page"' . selected( $type, 'page', false ) . '>Pages</option></select></label>';
        echo '<label class="pera-field">Status <select class="pera-input" name="status">';
        foreach ( self::can_edit_in_admin() ? array( 'all' => 'All', 'publish' => 'Published', 'draft' => 'Draft', 'pending' => 'Pending', 'future' => 'Scheduled' ) : array( 'publish' => 'Published' ) as $key => $label ) {
            echo '<option value="' . esc_attr( $key ) . '"' . selected( $status, $key, false ) . '>' . esc_html( $label ) . '</option>';
        }
        echo '</select></label><label class="pera-field">Search <input class="pera-input" type="search" name="s" value="' . esc_attr( $search ) . '" placeholder="Title or keyword"></label><button class="pera-btn pera-btn--primary" type="submit">Filter</button></form>';
        $filters = array( 'type' => $type, 'status' => $status, 's' => $search );
        self::table( $query, 'content', $filters, $sort, $direction );
        self::pagination( $query, 'content', array_merge( $filters, array( 'sort' => $sort, 'direction' => $direction ) ) );
        wp_reset_postdata();
    }

    /** Properties use canonical ACF main_image; articles/pages use featured images. */
    private static function image_html( WP_Post $post ): string {
        $id = 0;
        if ( 'property' === $post->post_type ) {
            $raw = get_post_meta( $post->ID, 'main_image', true );
            if ( is_numeric( $raw ) ) $id = absint( $raw );
            if ( ! $id && function_exists( 'get_field' ) ) {
                $image = get_field( 'main_image', $post->ID );
                if ( is_numeric( $image ) ) $id = absint( $image );
                elseif ( is_array( $image ) ) $id = absint( $image['ID'] ?? $image['id'] ?? 0 );
            }
        }
        if ( ! $id ) $id = (int) get_post_thumbnail_id( $post->ID );
        if ( $id ) {
            $img = wp_get_attachment_image( $id, 'thumbnail', false, array( 'loading' => 'lazy', 'alt' => '' ) );
            if ( $img ) return '<span class="pm-thumb" aria-hidden="true">' . $img . '</span>';
        }
        return '<span class="pm-thumb pm-thumb--empty" aria-hidden="true">No image</span>';
    }

    public static function table( WP_Query $query, string $view = 'properties', array $filters = array(), string $sort = 'updated', string $direction = 'desc', bool $sortable = true ): void {
        $show_project = 'properties' === $view;
        echo '<div class="pm-table-wrap pera-scroll" tabindex="0" role="region" aria-label="Content inventory"><table class="pm-table pera-table pm-inventory"><thead><tr>';
        if ( $sortable ) self::sort_header( 'Title', 'title', $view, $filters, $sort, $direction ); else echo '<th scope="col">Title</th>';
        if ( $show_project ) echo '<th scope="col">Project name</th>';
        echo '<th scope="col">Status</th>';
        if ( $sortable ) self::sort_header( 'Published', 'published', $view, $filters, $sort, $direction ); else echo '<th scope="col">Published</th>';
        if ( $sortable ) self::sort_header( 'Updated', 'updated', $view, $filters, $sort, $direction ); else echo '<th scope="col">Updated</th>';
        echo '<th scope="col">Actions</th></tr></thead><tbody>';
        if ( ! $query->have_posts() ) echo '<tr><td colspan="' . ( $show_project ? 6 : 5 ) . '">No matching items.</td></tr>';
        foreach ( $query->posts as $post ) {
            if ( ! self::can_edit_in_admin() && 'publish' !== $post->post_status ) continue;
            $edit = get_edit_post_link( $post->ID, 'raw' );
            $view = 'publish' === $post->post_status
                ? get_permalink( $post )
                : ( self::can_edit_in_admin() && current_user_can( 'edit_post', $post->ID )
                    ? get_preview_post_link( $post )
                    : '' );
            echo '<tr><td><div class="pm-entry">' . self::image_html( $post ) . '<div class="pm-entry-copy"><strong>' . esc_html( get_the_title( $post ) ?: '(Untitled)' ) . '</strong><span class="pm-sub">#' . (int) $post->ID . '</span></div></div></td>';
            if ( $show_project ) echo '<td data-label="Project">' . esc_html( (string) get_post_meta( $post->ID, 'project_name', true ) ?: '—' ) . '</td>';
            $tone = 'publish' === $post->post_status ? 'success' : ( in_array( $post->post_status, array( 'pending', 'draft' ), true ) ? 'warning' : 'info' );
            echo '<td data-label="Status"><span class="pera-badge" data-tone="' . esc_attr( $tone ) . '">' . esc_html( get_post_status_object( $post->post_status )->label ?? ucfirst( $post->post_status ) ) . '</span></td>';
            echo '<td data-label="Published">' . ( 'publish' === $post->post_status ? esc_html( get_the_date( 'j M Y', $post ) ) : '<span class="pm-date-empty" aria-label="Not published">—</span>' ) . '</td>';
            echo '<td data-label="Updated">' . esc_html( get_the_modified_date( 'j M Y', $post ) ) . '</td><td class="pm-row-actions">';
            if ( self::can_edit_in_admin() && current_user_can( 'edit_post', $post->ID ) && $edit ) echo '<a href="' . esc_url( $edit ) . '">Edit</a> ';
            if ( $view ) echo '<a href="' . esc_url( $view ) . '" target="_blank" rel="noopener noreferrer">View</a>';
            echo '</td></tr>';
        }
        echo '</tbody></table></div>';
    }

    private static function pagination( WP_Query $query, string $view, array $params ): void {
        if ( $query->max_num_pages < 2 ) return;
        $current = isset( $_GET['pg'] ) ? max( 1, absint( $_GET['pg'] ) ) : 1;
        echo '<nav class="pm-pagination" aria-label="Pagination">';
        for ( $i = max( 1, $current - 2 ); $i <= min( (int) $query->max_num_pages, $current + 2 ); $i++ ) {
            $args = array_merge( $params, array( 'pg' => $i ) );
            echo '<a ' . ( $i === $current ? 'aria-current="page"' : '' ) . ' href="' . esc_url( self::url( $view, $args ) ) . '">' . (int) $i . '</a>';
        }
        echo '</nav>';
    }

    private static function link_button( string $url, string $text ): void {
        echo '<a class="pera-btn pera-btn--primary" href="' . esc_url( $url ) . '">' . esc_html( $text ) . '</a>';
    }

    private static function traffic_chart(): void {
        $window = pera_analytics_get_reporting_window( '30d' );
        $daily = pera_analytics_get_daily_totals_for_window( $window['current']['start'], $window['current']['end'] );
        $totals = pera_analytics_get_period_totals( $window['current']['start'], $window['current']['end'] );
        pera_analytics_enqueue_report_scripts();
        wp_localize_script( 'pera-site-performance-chart', 'peraPerformanceChartData', array(
            'labels' => array_column( $daily, 'summary_date' ),
            'visits' => array_map( 'intval', array_column( $daily, 'visits' ) ),
            'uniqueVisitors' => array_map( 'intval', array_column( $daily, 'unique_visitors' ) ),
            'visitsLabel' => 'Visits',
            'uniqueVisitorsLabel' => 'Unique visitors',
        ) );
        echo '<section class="pm-traffic pera-card" aria-labelledby="pm-traffic-heading"><div class="pm-traffic-heading"><h2 class="pera-heading" id="pm-traffic-heading">Website traffic – last 30 days</h2><a href="' . esc_url( self::url( 'performance', array( 'period' => '30d' ) ) ) . '">Full Site Performance report →</a></div>';
        echo '<p><strong>' . esc_html( number_format_i18n( $totals['visits'] ) ) . '</strong> visits · <strong>' . esc_html( number_format_i18n( $totals['uniques'] ) ) . '</strong> unique visitors</p>';
        echo '<div class="pm-traffic-chart"><canvas id="pera-visits-by-day-chart" role="img" aria-label="Daily visits and unique visitors over the last 30 days"></canvas></div></section>';
    }

    private static function overview(): void {
        echo '<div class="pm-title-row pera-row pera-between"><div><p>Quick access to the tools you use every day.</p></div>';
        if ( self::can_edit_in_admin() ) {
            echo '<div class="pm-overview-actions pera-row">';
            self::link_button( admin_url( 'post-new.php?post_type=property' ), 'Add property' );
            self::link_button( admin_url( 'post-new.php' ), 'Add article' );
            echo '<a class="pera-btn pera-btn--secondary" href="' . esc_url( admin_url() ) . '">WP Admin</a></div>';
        }
        echo '</div><div class="pera-grid pm-stats">';
        foreach ( array(
            array( 'Published properties', self::count( 'property', 'publish' ), self::url( 'properties', array( 'status' => 'publish' ) ) ),
            array( 'Draft properties', self::can_edit_in_admin() ? self::count( 'property', 'draft' ) : 0, self::url( 'properties', array( 'status' => 'draft' ) ) ),
            array( 'Published articles', self::count( 'post', 'publish' ), self::url( 'content', array( 'type' => 'post', 'status' => 'publish' ) ) ),
            array( 'Draft articles', self::can_edit_in_admin() ? self::count( 'post', 'draft' ) : 0, self::url( 'content', array( 'type' => 'post', 'status' => 'draft' ) ) ),
        ) as $stat ) {
            if ( ! self::can_edit_in_admin() && 0 === strpos( $stat[0], 'Draft' ) ) continue;
            echo '<a class="pera-card pera-stat pm-stat" href="' . esc_url( $stat[2] ) . '"><span>' . esc_html( $stat[0] ) . '</span><strong>' . number_format_i18n( $stat[1] ) . '</strong></a>';
        }
        echo '</div>';
        if ( self::can_edit_in_admin() && function_exists( 'pera_analytics_get_reporting_window' ) && function_exists( 'pera_analytics_get_daily_totals_for_window' ) && function_exists( 'pera_analytics_enqueue_report_scripts' ) ) {
            self::traffic_chart();
        }
        Pera_Manage_Dashboard::business();
        Pera_Manage_Dashboard::property_health();
        echo '<h2 class="pera-heading">Quick actions</h2><div class="pera-grid pm-actions">';
        $actions = array(
            array( 'Find a property', self::url( 'properties' ) ),
            array( 'Add a property', admin_url( 'post-new.php?post_type=property' ) ),
            array( 'Browse articles', self::url( 'content', array( 'type' => 'post' ) ) ),
            array( 'New article', admin_url( 'post-new.php' ) ),
            array( 'Translation tools', self::url( 'translations' ) ),
            array( 'Site Performance', self::url( 'performance' ) ),
        );
        if ( ! self::can_edit_in_admin() ) $actions = array_filter( $actions, static function ( $item ) { return ! in_array( $item[0], array( 'Add a property', 'New article', 'Translation tools', 'Site Performance' ), true ); } );
        if ( self::crm_access() ) $actions[] = array( 'Open CRM', home_url( '/crm/' ) );
        foreach ( $actions as $item ) echo '<a class="pera-card pm-action" href="' . esc_url( $item[1] ) . '">' . esc_html( $item[0] ) . ' <span aria-hidden="true">→</span></a>';
        echo '</div><h2 class="pera-heading">Recently updated content</h2>';
        $recent = self::recent_type();
        echo '<nav class="pm-recent-tabs" aria-label="Recently updated content">';
        foreach ( array( 'property' => 'Properties', 'post' => 'Articles', 'page' => 'Pages' ) as $type => $label ) {
            echo '<a class="pera-btn ' . ( $recent === $type ? 'pera-btn--primary' : 'pera-btn--secondary' ) . '"' . ( $recent === $type ? ' aria-current="page"' : '' ) . ' href="' . esc_url( self::url( 'overview', array( 'recent' => $type ) ) ) . '">' . esc_html( $label ) . '</a>';
        }
        echo '</nav><div id="pm-recent-results" aria-live="polite">';
        self::recent_table();
        echo '</div>';
        Pera_Manage_Dashboard::top_content();
        Pera_Manage_Dashboard::system_health();
    }

    private static function recent_type(): string {
        $recent = isset( $_GET['recent'] ) && is_string( $_GET['recent'] ) ? sanitize_key( wp_unslash( $_GET['recent'] ) ) : 'property';
        return in_array( $recent, array( 'property', 'post', 'page' ), true ) ? $recent : 'property';
    }

    private static function recent_table(): void {
        $recent = self::recent_type();
        $query = new WP_Query( array( 'post_type' => $recent, 'post_status' => self::can_edit_in_admin() ? array( 'publish', 'draft', 'pending' ) : 'publish', 'posts_per_page' => 6, 'orderby' => 'modified', 'order' => 'DESC', 'no_found_rows' => true ) );
        self::table( $query, 'property' === $recent ? 'properties' : 'content', array(), 'updated', 'desc', false );
    }

    private static function crm_access(): bool {
        return function_exists( 'peracrm_user_can_access_crm' ) && peracrm_user_can_access_crm();
    }

    private static function translations(): void {
        if ( ! self::can_edit_in_admin() ) { echo '<p>Only administrators can use the existing WordPress translation tools.</p>'; return; }
        echo '<p>Translation actions remain in the existing WordPress property and article editors.</p><div class="pera-grid pm-actions">';
        foreach ( array( array( 'Properties', admin_url( 'edit.php?post_type=property' ) ), array( 'Articles', admin_url( 'edit.php' ) ), array( 'Pages', admin_url( 'edit.php?post_type=page' ) ) ) as $item ) {
            echo '<a class="pera-card pm-action" href="' . esc_url( $item[1] ) . '">' . esc_html( $item[0] ) . ' <span aria-hidden="true">→</span></a>';
        }
        echo '</div><p class="pm-note pera-notice">Open an item and use its existing Pera Multilingual panel.</p>';
        Pera_Manage_Dashboard::translations();
    }

    private static function tools(): void {
        if ( ! self::can_edit_in_admin() ) { echo '<p>Only administrators can use WordPress site tools.</p>'; return; }
        echo '<p>Links to existing administrative screens; no maintenance actions are executed here.</p><div class="pera-grid pm-actions">';
        foreach ( array( array( 'WordPress dashboard', admin_url() ), array( 'Media Library', admin_url( 'upload.php' ) ), array( 'Site Performance', self::url( 'performance' ) ), array( 'Site Health', admin_url( 'site-health.php' ) ), array( 'Menus', admin_url( 'nav-menus.php' ) ) ) as $item ) {
            echo '<a class="pera-card pm-action" href="' . esc_url( $item[1] ) . '">' . esc_html( $item[0] ) . ' <span aria-hidden="true">→</span></a>';
        }
        echo '</div>';
    }

    private static function render(): void {
        $view = self::request_section();
        $local = plugin_dir_url( __FILE__ ) . 'vendor/pera-ui/assets/';
        if ( function_exists( 'pera_ui_enqueue' ) && defined( 'PERA_UI_VERSION' ) && 1 === (int) PERA_UI_VERSION ) {
            pera_ui_enqueue();
            $ui = PERA_UI_ASSETS;
        } else {
            require_once __DIR__ . '/vendor/pera-ui/assets/loader.php';
            pera_ui_v1_load( $local, '1.1.0' );
            $ui = $local;
        }
        // Content-based versioning prevents stale browser/CDN CSS after a style-only deploy.
        $manage_css_path = plugin_dir_path( __FILE__ ) . 'assets/manage.css';
        $manage_css_version = is_readable( $manage_css_path )
            ? substr( md5_file( $manage_css_path ), 0, 12 )
            : self::VERSION;
        wp_enqueue_style( 'pera-manage-css', plugin_dir_url( __FILE__ ) . 'assets/manage.css', array( 'pera-ui-v1' ), $manage_css_version );
        wp_enqueue_script( 'pera-manage-js', plugin_dir_url( __FILE__ ) . 'assets/manage.js', array(), (string) md5_file( __DIR__ . '/assets/manage.js' ), true );

        $sections = array(
            'users' => 'Users & access',
            'overview' => 'Website overview',
            'properties' => 'Properties',
            'content' => 'Articles & pages',
            'translations' => 'Translations',
            'tools' => 'Site tools',
            'performance' => 'Site Performance',
            'property-health' => 'Property health',
        );
        $section_title = $sections[ $view ] ?? $sections['overview'];
        $navigation = array(
            'overview' => 'Overview',
            'properties' => 'Properties',
            'content' => 'Articles & pages',
        );
        if ( self::can_edit_in_admin() ) {
            $navigation['property-health'] = 'Property health';
            $navigation['translations'] = 'Translations';
            $navigation['tools'] = 'Site tools';
            $navigation['performance'] = 'Site Performance';
            if ( class_exists( 'Pera\\Core\\AccessPlans' ) ) $navigation['users'] = 'Users & access';
        }
        require __DIR__ . '/views/shell.php';
        switch ( $view ) {
            case 'users': require __DIR__ . '/views/users.php'; break;
            case 'properties': self::properties(); break;
            case 'content': self::content(); break;
            case 'translations': self::translations(); break;
            case 'property-health': Pera_Manage_Dashboard::property_health( true ); break;
            case 'tools': self::tools(); break;
            case 'performance':
                self::link_button( self::url(), 'Back to management' );
                if ( function_exists( 'pera_analytics_render_admin_page' ) && function_exists( 'pera_analytics_enqueue_report_scripts' ) ) {
                    pera_analytics_enqueue_report_scripts();
                    pera_analytics_render_admin_page( true );
                } else {
                    echo '<p>Site Performance is currently unavailable.</p>';
                }
                break;
            default: self::overview(); break;
        }
?>
</main>
<?php if ( function_exists( 'do_action' ) ) do_action( 'pera_manage_footer' ); ?>
<?php wp_print_scripts( wp_script_is( 'pera-site-performance-chart', 'enqueued' ) ? array( 'pera-manage-js', 'pera-site-performance-chart' ) : array( 'pera-manage-js' ) ); ?>
</body></html><?php
    }
}
Pera_Manage::boot();
