<?php
defined( 'ABSPATH' ) || exit;

final class Pera_Manage_Dashboard {
    public static function url( $view, $args = array() ) {
        return add_query_arg( array_merge( array( 'view' => $view ), $args ), home_url( '/manage/' ) );
    }

    public static function cards( array $cards ): void {
        echo '<div class="pm-stats">';
        foreach ( $cards as $card ) {
            echo '<a class="card-shell pm-stat" href="' . esc_url( $card[2] ) . '"><span>' . esc_html( $card[0] ) . '</span><strong>' . esc_html( is_int( $card[1] ) ? number_format_i18n( $card[1] ) : $card[1] ) . '</strong></a>';
        }
        echo '</div>';
    }

    public static function business(): void {
        if ( ! function_exists( 'peracrm_user_can_access_crm' ) || ! peracrm_user_can_access_crm() || ! function_exists( 'pera_crm_get_performance_summary' ) ) return;
        $summary = pera_crm_get_performance_summary( array( 'range_key' => '30d' ) );
        $cards = array();
        foreach ( array( 'new_leads' => 'New CRM leads', 'viewings' => 'Viewings', 'qualified' => 'Qualified leads', 'deals_created' => 'Deals created' ) as $key => $label ) {
            if ( isset( $summary['cards'][$key] ) ) $cards[] = array( $label, (int) $summary['cards'][$key], add_query_arg( array( 'range' => '30d', 'metric' => $key ), home_url( '/crm/performance/' ) ) );
        }
        echo '<h2>Business activity – last 30 days</h2>';
        self::cards( $cards );
        if ( isset( $summary['attention']['overdue'] ) ) self::cards( array( array( 'Overdue CRM reminders', (int) $summary['attention']['overdue'], add_query_arg( array( 'range' => '30d', 'metric' => 'overdue' ), home_url( '/crm/performance/' ) ) ) ) );
    }

    public static function property_checks(): array {
        $checks = array_fill_keys( array( '30', '60', '90', 'price', 'image', 'units', 'sold', 'editorial' ), array() );
        $posts = get_posts( array( 'post_type' => 'property', 'post_status' => 'publish', 'numberposts' => -1, 'suppress_filters' => true ) );
        $now = current_datetime();
        foreach ( $posts as $post ) {
            $id = $post->ID;
            $modified = get_post_datetime( $post, 'modified' );
            foreach ( array( 30, 60, 90 ) as $days ) if ( $modified && $modified < $now->modify( '-' . $days . ' days' ) ) $checks[$days][] = $id;
            if ( (float) get_post_meta( $id, 'v2_price_usd_min', true ) <= 0 ) $checks['price'][] = $id;
            if ( ! absint( get_post_meta( $id, 'main_image', true ) ) ) $checks['image'][] = $id;
            if ( (int) get_post_meta( $id, 'v2_units', true ) <= 0 ) $checks['units'][] = $id;
            if ( in_array( 'Sold out', (array) get_post_meta( $id, 'sold_out', true ), true ) ) $checks['sold'][] = $id;
            if ( '' === trim( wp_strip_all_tags( (string) get_post_meta( $id, 'property_editorial_intro', true ) ) ) ) $checks['editorial'][] = $id;
        }
        return $checks;
    }

    public static function property_health( bool $detail = false ): void {
        if ( ! current_user_can( 'manage_options' ) ) return;
        $labels = array( '30' => 'Not updated in 30 days', '60' => 'Not updated in 60 days', '90' => 'Not updated in 90 days', 'price' => 'Missing indexed USD price', 'image' => 'Missing main image', 'units' => 'Missing V2 units', 'sold' => 'Marked sold out', 'editorial' => 'Missing editorial introduction' );
        $checks = self::property_checks();
        echo '<h2>Property inventory health</h2><p>Published properties only. Age is based on the last WordPress modification, not price verification.</p>';
        $cards = array();
        foreach ( $labels as $key => $label ) {
            if ( ! $detail && in_array( (string) $key, array( '30', '60' ), true ) ) continue;
            $cards[] = array( $label, count( $checks[$key] ), self::url( 'property-health', array( 'check' => $key ) ) );
        }
        self::cards( $cards );
        if ( ! $detail ) return;
        $key = isset( $_GET['check'] ) && is_string( $_GET['check'] ) ? sanitize_key( wp_unslash( $_GET['check'] ) ) : '90';
        if ( ! isset( $labels[$key] ) ) $key = '90';
        $rows = array();
        foreach ( $checks[$key] as $id ) $rows[] = array( get_the_title( $id ), get_post_modified_time( 'Y-m-d', false, $id ), get_edit_post_link( $id, 'raw' ) );
        self::table( $labels[$key], 'Last modified', $rows );
    }

    private static function table( string $heading, string $column, array $rows ): void {
        echo '<h2>' . esc_html( $heading ) . '</h2><div class="pm-table-wrap"><table class="pm-table"><thead><tr><th scope="col">Item</th><th scope="col">' . esc_html( $column ) . '</th></tr></thead><tbody>';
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
        echo '<p class="pm-note">Only analytics paths resolved to published WordPress objects are included. Enquiry attribution is not inferred.</p>';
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
        echo '<h2>Translation Health</h2><div class="pm-table-wrap"><table class="pm-table"><thead><tr><th>Language</th><th>Content type</th><th>Current</th><th>Missing</th><th>Stale</th><th>Coverage</th></tr></thead><tbody>';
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
        echo '<h2>Website health</h2>';
        $rows = array(
            array( 'WordPress version', get_bloginfo( 'version' ), admin_url( 'site-health.php' ) ),
            array( 'PHP version', PHP_VERSION, admin_url( 'site-health.php' ) ),
            array( 'WordPress cron', defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON ? 'Built-in runner disabled; external runner not verified' : 'Built-in runner enabled', admin_url( 'site-health.php' ) ),
        );
        self::table( 'System information', 'Status', $rows );
        echo '<p class="pm-note">Backup, SES, external scheduler and deployment health are not verified by this dashboard.</p>';
    }
}
