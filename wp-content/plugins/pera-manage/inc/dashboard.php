<?php
defined( 'ABSPATH' ) || exit;

final class Pera_Manage_Dashboard {
    public static function url( $view, $args = array() ) {
        return add_query_arg( array_merge( array( 'view' => $view ), $args ), home_url( '/manage/' ) );
    }

    public static function cards( array $cards ): void {
        echo '<div class="pera-grid pm-stats">';
        foreach ( $cards as $card ) {
            echo '<a class="pera-card pera-stat pm-stat" href="' . esc_url( $card[2] ) . '"><span>' . esc_html( $card[0] ) . '</span><strong>' . esc_html( is_int( $card[1] ) ? number_format_i18n( $card[1] ) : $card[1] ) . '</strong></a>';
        }
        echo '</div>';
    }

    public static function business(): void {
        if ( ! function_exists( 'peracrm_user_can_access_crm' ) || ! peracrm_user_can_access_crm() ) return;
        $cards = array();
        if ( function_exists( 'pera_crm_resolve_performance_range' ) && function_exists( 'pera_crm_get_performance_assigned_party_ids' ) && function_exists( 'pera_crm_user_is_employee' ) && function_exists( 'peracrm_party_get_status_by_ids' ) ) {
            $effective = function_exists( 'peracrm_get_effective_crm_user_id' ) ? (int) peracrm_get_effective_crm_user_id() : get_current_user_id();
            $scoped = pera_crm_user_is_employee( $effective ) || ( function_exists( 'peracrm_is_impersonating_crm_user' ) && peracrm_is_impersonating_crm_user() );
            if ( ! $scoped || ( $effective > 0 && function_exists( 'peracrm_client_get_assigned_advisor_id' ) ) ) {
                $ids = pera_crm_get_performance_assigned_party_ids( pera_crm_resolve_performance_range( '30d' ), $scoped ? $effective : 0 );
                if ( $scoped ) $ids = array_values( array_filter( $ids, static function ( $id ) use ( $effective ) { return peracrm_client_get_assigned_advisor_id( $id ) === $effective; } ) );
                $qualified = 0; $viewings = 0;
                foreach ( array_chunk( $ids, 200 ) as $batch ) {
                    $map = peracrm_party_get_status_by_ids( $batch );
                    foreach ( $batch as $id ) {
                        $party = $map[$id] ?? array();
                        if ( 'junk_lead' === ( $party['disposition'] ?? '' ) ) continue;
                        if ( 'qualified' === ( $party['lead_pipeline_stage'] ?? '' ) ) ++$qualified;
                        if ( 'viewing_arranged' === ( $party['lead_pipeline_stage'] ?? '' ) ) ++$viewings;
                    }
                }
                foreach ( array( 'new_leads' => array( 'New assigned leads', count( $ids ) ), 'qualified' => array( 'Currently qualified', $qualified ), 'viewings' => array( 'Currently viewing arranged', $viewings ) ) as $key => $item ) {
                    $cards[] = array( $item[0], $item[1], add_query_arg( array( 'range' => '30d', 'metric' => $key ), home_url( '/crm/performance/' ) ) );
                }
                echo '<h2 class="pera-heading">Assigned leads created in the last 30 days</h2><p>Qualification and viewing figures reflect current pipeline stages, not events during the period.</p>';
                self::cards( $cards );
            }
        }
        if ( function_exists( 'pera_crm_get_overdue_reminders_count_for_current_user' ) ) {
            echo '<h2 class="pera-heading">Requires attention – all dates</h2>';
            self::cards( array( array( 'Overdue CRM reminders', pera_crm_get_overdue_reminders_count_for_current_user(), home_url( '/crm/tasks/' ) ) ) );
        }
    }

    private static function property_query( string $key, int $page = 1, bool $count_only = false ): WP_Query {
        $args = array( 'post_type' => 'property', 'post_status' => 'publish', 'posts_per_page' => $count_only ? 1 : 20, 'paged' => $page, 'fields' => 'ids', 'update_post_meta_cache' => false, 'update_post_term_cache' => false, 'ignore_sticky_posts' => true, 'orderby' => 'modified', 'order' => 'DESC' );
        if ( in_array( $key, array( '30', '60', '90' ), true ) ) {
            $args['date_query'] = array( array( 'column' => 'post_modified', 'before' => current_datetime()->modify( '-' . $key . ' days' )->format( 'Y-m-d H:i:s' ) ) );
        } elseif ( 'sold' === $key ) {
            $args['meta_query'] = array( array( 'key' => 'sold_out', 'value' => 'Sold out', 'compare' => 'LIKE' ) );
        } else {
            $fields = array( 'price' => 'v2_price_usd_min', 'image' => 'main_image', 'units' => 'v2_units' );
            $field = $fields[$key];
            $args['meta_query'] = array( 'relation' => 'OR', array( 'key' => $field, 'compare' => 'NOT EXISTS' ), array( 'key' => $field, 'value' => 0, 'type' => 'NUMERIC', 'compare' => '<=' ) );
        }
        return new WP_Query( $args );
    }

    public static function property_health( bool $detail = false ): void {
        if ( ! current_user_can( 'manage_options' ) ) return;
        $labels = array( '30' => 'Not updated in 30 days', '60' => 'Not updated in 60 days', '90' => 'Not updated in 90 days', 'price' => 'Missing indexed USD price', 'image' => 'Missing main image', 'units' => 'Missing V2 units', 'sold' => 'Marked sold out' );
        echo '<h2 class="pera-heading">Property inventory health</h2><p>Published properties only. Age is based on the last WordPress modification, not price verification.</p>';
        $cards = array();
        foreach ( $labels as $key => $label ) {
            if ( ! $detail && in_array( (string) $key, array( '30', '60' ), true ) ) continue;
            $count = self::property_query( (string) $key, 1, true )->found_posts;
            $cards[] = array( $label, (int) $count, self::url( 'property-health', array( 'check' => $key ) ) );
        }
        self::cards( $cards );
        if ( ! $detail ) return;
        $key = isset( $_GET['check'] ) && is_string( $_GET['check'] ) ? sanitize_key( wp_unslash( $_GET['check'] ) ) : '90';
        if ( ! isset( $labels[$key] ) ) $key = '90';
        $page = isset( $_GET['pg'] ) && is_scalar( $_GET['pg'] ) ? max( 1, absint( $_GET['pg'] ) ) : 1;
        $query = self::property_query( $key, $page );
        echo '<h2 class="pera-heading">' . esc_html( $labels[$key] ) . '</h2>';
        // The health query returns IDs; hydrate only the current page for the shared inventory renderer.
        $query->posts = array_values( array_filter( array_map( 'get_post', $query->posts ) ) );
        Pera_Manage::table( $query, 'property-health', array( 'check' => $key ), 'updated', 'desc', false );
        echo '<div class="pm-pagination">';
        if ( $page > 1 ) echo '<a href="' . esc_url( self::url( 'property-health', array( 'check' => $key, 'pg' => $page - 1 ) ) ) . '">Previous</a>';
        echo '<span>Page ' . esc_html( $page ) . ' of ' . esc_html( max( 1, $query->max_num_pages ) ) . '</span>';
        if ( $page < $query->max_num_pages ) echo '<a href="' . esc_url( self::url( 'property-health', array( 'check' => $key, 'pg' => $page + 1 ) ) ) . '">Next</a>';
        echo '</div>';
    }

    private static function table( string $heading, string $column, array $rows ): void {
        echo '<h2 class="pera-heading">' . esc_html( $heading ) . '</h2><div class="pm-table-wrap pera-scroll" tabindex="0"><table class="pm-table pera-table"><thead><tr><th scope="col">Item</th><th scope="col">' . esc_html( $column ) . '</th></tr></thead><tbody>';
        foreach ( $rows as $row ) echo '<tr><td><a href="' . esc_url( $row[2] ) . '">' . esc_html( $row[0] ) . '</a></td><td>' . esc_html( $row[1] ) . '</td></tr>';
        if ( ! $rows ) echo '<tr><td colspan="2">No matching items.</td></tr>';
        echo '</tbody></table></div>';
    }

    public static function top_content(): void {
        if ( ! current_user_can( 'manage_options' ) || ! function_exists( 'pera_analytics_get_period_page_rollup' ) || ! function_exists( 'pera_analytics_get_reporting_window' ) ) return;
        $window = pera_analytics_get_reporting_window( '30d' )['current'];
        $rollup = pera_analytics_get_period_page_rollup( $window['start'], $window['end'] );
        $totals = array();
        foreach ( $rollup as $row ) {
            $id = url_to_postid( home_url( '/' . ltrim( $row['page_path'], '/' ) ) );
            if ( ! $id || 'publish' !== get_post_status( $id ) || ! in_array( get_post_type( $id ), array( 'property', 'post' ), true ) ) continue;
            $totals[$id] = ( $totals[$id] ?? 0 ) + (int) $row['visits'];
        }
        arsort( $totals );
        foreach ( array( 'property' => 'Top properties', 'post' => 'Top articles' ) as $type => $label ) {
            $rows = array();
            foreach ( $totals as $id => $visits ) {
                if ( get_post_type( $id ) !== $type ) continue;
                $rows[] = array( get_the_title( $id ), number_format_i18n( $visits ), get_permalink( $id ) );
                if ( count( $rows ) === 5 ) break;
            }
            self::table( $label . ' – last 30 days', 'Resolved page visits', $rows );
        }
        echo '<p class="pm-note pera-notice">Only analytics paths resolved to published WordPress objects are included. Enquiry attribution is not inferred.</p>';
    }

    public static function translations(): void {
        if ( ! current_user_can( 'manage_options' ) ) return;
        if ( ! class_exists( 'Pera_ML_Translation_Health' ) || ! class_exists( 'Pera_ML_Plugin' ) ) { echo '<p>Translation Health unavailable.</p>'; return; }
        $p = Pera_ML_Plugin::instance();
        $health = new Pera_ML_Translation_Health( $p->status(), $p->storage(), $p->ui(), $p->registry() );
        $inventory = $health->inventory();
        $groups = array();
        foreach ( $inventory['rows'] as $row ) {
            $lang = $row['language']; $type = $row['object_type'];
            if ( ! isset( $groups[$lang][$type] ) ) $groups[$lang][$type] = array( 'current' => 0, 'missing' => 0, 'stale' => 0 );
            $groups[$lang][$type][$row['status']]++;
        }
        echo '<h2 class="pera-heading">Translation Health</h2><div class="pm-table-wrap pera-scroll" tabindex="0"><table class="pm-table pera-table"><thead><tr><th>Language</th><th>Content type</th><th>Current</th><th>Missing</th><th>Stale</th><th>Coverage</th></tr></thead><tbody>';
        foreach ( $groups as $lang => $types ) foreach ( $types as $type => $counts ) {
            echo '<tr><td>' . esc_html( $lang ) . '</td><td>' . esc_html( $type ) . '</td>';
            foreach ( $counts as $count ) echo '<td>' . esc_html( number_format_i18n( $count ) ) . '</td>';
            echo '<td>' . esc_html( number_format_i18n( 100 * $counts['current'] / max( 1, array_sum( $counts ) ), 1 ) ) . '%</td></tr>';
        }
        echo '</tbody></table></div>';
        $rows = array();
        foreach ( $inventory['rows'] as $row ) {
            if ( 'current' === $row['status'] || ! in_array( $row['object_type'], array( 'post', 'page', 'property', 'team' ), true ) ) continue;
            $url = get_edit_post_link( $row['object_id'], 'raw' );
            if ( ! $url ) continue;
            $rows[] = array( $row['title'] . ' — ' . $row['field'], $row['language'] . ' / ' . $row['status'], $url );
            if ( count( $rows ) >= 50 ) break;
        }
        self::table( 'First 50 incomplete content fields', 'Language / status', $rows );
    }

    public static function system_health(): void {
        if ( ! current_user_can( 'manage_options' ) ) return;
        echo '<h2 class="pera-heading">Website health</h2>';
        $rows = array(
            array( 'WordPress version', get_bloginfo( 'version' ), admin_url( 'site-health.php' ) ),
            array( 'PHP version', PHP_VERSION, admin_url( 'site-health.php' ) ),
            array( 'WordPress cron', defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON ? 'Built-in runner disabled; external runner not verified' : 'Built-in runner enabled', admin_url( 'site-health.php' ) ),
        );
        self::table( 'System information', 'Status', $rows );
        echo '<p class="pm-note pera-notice">Backup, SES, external scheduler and deployment health are not verified by this dashboard.</p>';
    }
}
