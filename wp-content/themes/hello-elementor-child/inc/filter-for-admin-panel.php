<?php
/**
 * Admin-only filters/actions (wp-admin list tables, quick edit, columns, sorting).
 *
 * NOTE: This file is the single home for wp-admin customisations.
 */

if ( ! defined( 'ABSPATH' ) ) {
  exit;
}

if ( defined( 'PERA_ADMIN_PANEL_FILTERS_LOADED' ) ) {
  return;
}

define( 'PERA_ADMIN_PANEL_FILTERS_LOADED', true );

/* ==============================
 * Admin Only Boot
 * ============================== */

if ( ! is_admin() ) {
  return;
}

if ( ! function_exists( 'pera_block_employee_admin_access' ) ) {
  function pera_debug_employee_admin_block_log( string $reason ): void {
    if ( ! ( defined( 'WP_DEBUG' ) && WP_DEBUG && defined( 'PERA_CRM_DEBUG_ADMIN_BLOCK' ) && PERA_CRM_DEBUG_ADMIN_BLOCK ) ) {
      return;
    }

    $throttle_key = 'pera_crm_admin_block_log_' . get_current_user_id() . '_' . md5( $reason );
    if ( get_transient( $throttle_key ) ) {
      return;
    }
    set_transient( $throttle_key, 1, 10 );

    $request_uri = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( (string) $_SERVER['REQUEST_URI'] ) ) : '';
    $action      = isset( $_POST['action'] ) ? sanitize_key( wp_unslash( (string) $_POST['action'] ) ) : '';
    error_log( '[PERA CRM admin block] reason=' . $reason . ' uri=' . $request_uri . ' action=' . $action );
  }

  function pera_employee_is_allowed_admin_post_crm_action(): bool {
    global $pagenow;

    $request_uri  = isset( $_SERVER['REQUEST_URI'] ) ? (string) $_SERVER['REQUEST_URI'] : '';
    $request_path = $request_uri !== '' ? (string) parse_url( $request_uri, PHP_URL_PATH ) : '';
    $is_admin_post = ( isset( $pagenow ) && 'admin-post.php' === $pagenow )
      || false !== strpos( $request_path, 'admin-post.php' );

    if ( ! $is_admin_post ) {
      return false;
    }

    $method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_text_field( wp_unslash( (string) $_SERVER['REQUEST_METHOD'] ) ) ) : '';
    if ( 'POST' !== $method ) {
      return false;
    }

    $action = isset( $_POST['action'] ) ? sanitize_key( wp_unslash( (string) $_POST['action'] ) ) : '';
    if ( '' === $action ) {
      return false;
    }

    $allowed_actions = array(
      'peracrm_add_note',
      'peracrm_add_reminder',
      'peracrm_mark_reminder_done',
      'peracrm_update_reminder_status',
      'peracrm_save_client_profile',
      'peracrm_save_party_status',
      'peracrm_convert_to_client',
      'peracrm_create_deal',
      'peracrm_update_deal',
      'peracrm_delete_deal',
      'peracrm_delete_client',
      'peracrm_reassign_client_advisor',
      'peracrm_pipeline_move_stage',
      'peracrm_pipeline_bulk_action',
      'peracrm_pipeline_export_csv',
      'peracrm_toggle_favourite',
      'peracrm_front_create_lead',
    );

    return in_array( $action, $allowed_actions, true );
  }

  function pera_block_employee_admin_access(): void {
    if ( ! is_user_logged_in() ) {
      return;
    }

    if ( pera_current_user_can_access_wp_admin() ) {
      return;
    }

    $user = wp_get_current_user();
    if ( ! $user || ! $user->exists() ) {
      return;
    }

    if ( defined( 'DOING_AJAX' ) && DOING_AJAX ) {
      return;
    }

    if ( wp_doing_cron() ) {
      return;
    }

    if ( function_exists( 'wp_is_json_request' ) && wp_is_json_request() ) {
      return;
    }

    if ( pera_employee_is_allowed_admin_post_crm_action() ) {
      return;
    }

    pera_debug_employee_admin_block_log( 'non_admin_wp_admin_blocked' );

    $redirect_url = home_url( '/' );

    if (
      ( function_exists( 'peracrm_user_can_access_crm' ) && peracrm_user_can_access_crm() )
      || current_user_can( 'edit_crm_clients' )
      || pera_is_employee()
    ) {
      $redirect_url = home_url( '/crm/' );
    }

    wp_safe_redirect( $redirect_url );
    exit;
  }
}

add_action( 'admin_init', 'pera_block_employee_admin_access', 1 );

if ( ! function_exists( 'pera_admin_bootstrap' ) ) {
  function pera_admin_bootstrap(): void {
    /* ==============================
     * Property List Table (Columns + Sorting)
     * ============================== */
    add_filter( 'manage_property_posts_columns', 'pera_admin_property_columns', 999 );
    add_action( 'manage_property_posts_custom_column', 'pera_admin_property_column_content', 10, 2 );
    add_filter( 'manage_edit-property_sortable_columns', 'pera_admin_property_sortable_columns' );
    add_action( 'pre_get_posts', 'pera_admin_property_sortable_orderby' );
    add_action( 'pre_get_posts', 'pera_admin_property_search_flag_query', 20 );
    add_filter( 'posts_join', 'pera_admin_property_search_posts_join', 10, 2 );
    add_filter( 'posts_search', 'pera_admin_property_search_posts_search', 10, 2 );
    add_filter( 'posts_distinct', 'pera_admin_property_search_posts_distinct', 10, 2 );
    add_filter( 'post_row_actions', 'pera_admin_property_row_actions', 10, 2 );

    /* ==============================
     * Property editor (read-only post reference)
     * ============================== */
    add_action( 'post_submitbox_minor_actions', 'pera_admin_property_post_id' );
    add_action( 'admin_enqueue_scripts', 'pera_admin_property_post_id_assets' );

    /* ==============================
     * Quick Edit (District add + Specials removal)
     * ============================== */
    add_action( 'quick_edit_custom_box', 'pera_admin_property_quick_edit_fields', 10, 2 );
    add_action( 'save_post_property', 'pera_admin_property_quick_edit_save', 10, 2 );
    add_action( 'admin_enqueue_scripts', 'pera_admin_property_quick_edit_assets' );
    add_action( 'bulk_edit_custom_box', 'pera_admin_property_bulk_edit_fields', 10, 2 );

    /**
     * Specials appears in Quick Edit because the taxonomy is registered with
     * show_in_quick_edit enabled (WP defaults to true unless explicitly disabled).
     * We suppress it for property rows using quick_edit_show_taxonomy.
     */
    add_filter( 'quick_edit_show_taxonomy', 'pera_admin_hide_special_quick_edit', 10, 3 );

    /* ==============================
     * Admin Uploads
     * ============================== */
    add_filter( 'upload_mimes', 'pera_allow_svg_uploads' );
  }
}

add_action( 'admin_init', 'pera_admin_bootstrap', 5 );

/* ==============================
 * Property editor post ID
 * ============================== */

if ( ! function_exists( 'pera_admin_property_post_id' ) ) {
  function pera_admin_property_post_id( WP_Post $post ): void {
    if ( 'property' !== $post->post_type || 'auto-draft' === $post->post_status || $post->ID <= 0 || ! current_user_can( 'edit_post', $post->ID ) ) {
      return;
    }
    ?>
    <p id="pera-property-post-id" class="description">
      <strong><?php esc_html_e( 'Post ID:', 'hello-elementor-child' ); ?></strong>
      <code id="pera-property-post-id-value"><?php echo esc_html( (string) $post->ID ); ?></code>
      <button type="button" class="button button-small" id="pera-property-post-id-copy"
        data-copied="<?php echo esc_attr__( 'Copied!', 'hello-elementor-child' ); ?>"
        data-copy-failed="<?php echo esc_attr__( 'Select the ID and copy it manually.', 'hello-elementor-child' ); ?>"
        disabled><?php esc_html_e( 'Copy', 'hello-elementor-child' ); ?></button>
    </p>
    <span id="pera-property-post-id-status" role="status" aria-live="polite"></span>
    <?php
  }
}

if ( ! function_exists( 'pera_admin_property_post_id_assets' ) ) {
  function pera_admin_property_post_id_assets( string $hook_suffix ): void {
    if ( 'post.php' !== $hook_suffix ) {
      return;
    }

    $screen = get_current_screen();
    if ( ! $screen || 'property' !== $screen->post_type ) {
      return;
    }

    wp_enqueue_script(
      'pera-admin-property-post-id',
      get_stylesheet_directory_uri() . '/assets/js/admin-property-post-id.js',
      array(),
      pera_get_asset_version( '/assets/js/admin-property-post-id.js' ),
      true
    );

    wp_enqueue_style(
      'pera-admin-property-post-id',
      get_stylesheet_directory_uri() . '/assets/css/admin-property-post-id.css',
      array(),
      pera_get_asset_version( '/assets/css/admin-property-post-id.css' )
    );
  }
}

/* ==============================
 * Property Columns
 * ============================== */

if ( ! function_exists( 'pera_admin_property_columns' ) ) {
  function pera_admin_property_columns( array $columns ): array {

    // If plugin already added any obvious project-name column, do nothing.
    foreach ( $columns as $key => $label ) {
      $k = strtolower( (string) $key );
      $l = strtolower( (string) $label );

      if (
        $k === 'project_name' ||
        $k === 'project-name' ||
        $k === 'pera_project_name' ||
        ( strpos( $k, 'project' ) !== false && strpos( $k, 'name' ) !== false ) ||
        $l === 'project name' ||
        $l === 'project_name'
      ) {
        return $columns;
      }
    }

    // Otherwise, inject after Title.
    $new = array();
    foreach ( $columns as $key => $label ) {
      $new[ $key ] = $label;
      if ( $key === 'title' ) {
        $new['pera_project_name'] = 'Project name';
      }
    }

    return $new;
  }
}

if ( ! function_exists( 'pera_admin_property_column_content' ) ) {
  function pera_admin_property_column_content( string $column, int $post_id ): void {
    if ( $column !== 'pera_project_name' ) {
      return;
    }

    $project_name = '';

    if ( function_exists( 'get_field' ) ) {
      $project_name = (string) get_field( 'project_name', $post_id );
    }

    if ( $project_name === '' ) {
      $project_name = (string) get_post_meta( $post_id, 'project_name', true );
    }

    echo esc_html( $project_name );
  }
}

if ( ! function_exists( 'pera_admin_property_sortable_columns' ) ) {
  function pera_admin_property_sortable_columns( array $columns ): array {
    $columns['pera_project_name'] = 'pera_project_name';
    return $columns;
  }
}

if ( ! function_exists( 'pera_admin_property_sortable_orderby' ) ) {
  function pera_admin_property_sortable_orderby( WP_Query $query ): void {
    if ( ! is_admin() || ! $query->is_main_query() ) {
      return;
    }

    $orderby = $query->get( 'orderby' );
    if ( $orderby !== 'pera_project_name' ) {
      return;
    }

    $query->set( 'meta_key', 'project_name' );
    $query->set( 'orderby', 'meta_value' );
  }
}

if ( ! function_exists( 'pera_admin_property_row_actions' ) ) {
  function pera_admin_property_row_actions( array $actions, WP_Post $post ): array {
    if ( $post->post_type !== 'property' ) {
      return $actions;
    }

    if ( ! taxonomy_exists( 'district' ) ) {
      return $actions;
    }

    $district_id = 0;
    $district_terms = wp_get_post_terms( $post->ID, 'district', array( 'fields' => 'ids' ) );
    if ( ! is_wp_error( $district_terms ) && ! empty( $district_terms ) ) {
      $district_id = (int) $district_terms[0];
    }

    $district_marker = '<span class="pera-district-term" data-district-id="' . esc_attr( $district_id ) . '" style="display:none;"></span>';
    if ( isset( $actions['edit'] ) ) {
      $actions['edit'] .= $district_marker;
    } else {
      $actions['pera_district'] = $district_marker;
    }

    return $actions;
  }
}

/* ==============================
 * Property Admin Search (project_name)
 * ============================== */

if ( ! function_exists( 'pera_is_property_admin_search_query' ) ) {
  function pera_is_property_admin_search_query( WP_Query $query ): bool {
    global $pagenow;

    if ( ! is_admin() || ! $query->is_main_query() ) {
      return false;
    }

    if ( wp_doing_ajax() ) {
      return false;
    }

    $screen_post_type = '';
    if ( isset( $_GET['post_type'] ) ) {
      $screen_post_type = sanitize_key( wp_unslash( (string) $_GET['post_type'] ) );
    }

    $query_post_type = $query->get( 'post_type' );
    if ( is_array( $query_post_type ) ) {
      $query_post_type = reset( $query_post_type );
    }
    $query_post_type = sanitize_key( (string) $query_post_type );

    if ( $query_post_type !== 'property' && $screen_post_type !== 'property' ) {
      return false;
    }

    if ( $pagenow !== 'edit.php' ) {
      return false;
    }

    $search_term = (string) $query->get( 's' );
    if ( trim( $search_term ) === '' ) {
      return false;
    }

    return true;
  }
}

if ( ! function_exists( 'pera_admin_property_search_flag_query' ) ) {
  function pera_admin_property_search_flag_query( WP_Query $query ): void {
    if ( ! pera_is_property_admin_search_query( $query ) ) {
      return;
    }

    $query->set( 'pera_admin_project_name_search', 1 );
  }
}

if ( ! function_exists( 'pera_admin_property_search_posts_join' ) ) {
  function pera_admin_property_search_posts_join( string $join, WP_Query $query ): string {
    if ( ! $query->get( 'pera_admin_project_name_search' ) ) {
      return $join;
    }

    if ( strpos( $join, 'pera_admin_pm_project_name' ) !== false ) {
      return $join;
    }

    global $wpdb;
    $join .= " LEFT JOIN {$wpdb->postmeta} AS pera_admin_pm_project_name
               ON ({$wpdb->posts}.ID = pera_admin_pm_project_name.post_id
               AND pera_admin_pm_project_name.meta_key = 'project_name') ";

    return $join;
  }
}

if ( ! function_exists( 'pera_admin_property_search_posts_search' ) ) {
  function pera_admin_property_search_posts_search( string $search, WP_Query $query ): string {
    if ( ! $query->get( 'pera_admin_project_name_search' ) ) {
      return $search;
    }

    $search_term = trim( (string) $query->get( 's' ) );
    if ( $search_term === '' || $search === '' ) {
      return $search;
    }

    global $wpdb;

    $like         = '%' . $wpdb->esc_like( $search_term ) . '%';
    $project_like = $wpdb->prepare( 'pera_admin_pm_project_name.meta_value LIKE %s', $like );

    // Core sends a leading "AND" search fragment. Remove that prefix once,
    // then safely wrap the original core search + project_name condition.
    $core_search = ltrim( $search );
    if ( stripos( $core_search, 'AND ' ) === 0 ) {
      $core_search = ltrim( substr( $core_search, 4 ) );
    }

    if ( $core_search === '' ) {
      return $search;
    }

    return " AND ( {$core_search} OR ({$project_like}) ) ";
  }
}

if ( ! function_exists( 'pera_admin_property_search_posts_distinct' ) ) {
  function pera_admin_property_search_posts_distinct( string $distinct, WP_Query $query ): string {
    if ( ! $query->get( 'pera_admin_project_name_search' ) ) {
      return $distinct;
    }

    return 'DISTINCT';
  }
}

/* ==============================
 * Quick Edit (District + Specials)
 * ============================== */

if ( ! function_exists( 'pera_admin_property_quick_edit_fields' ) ) {
  function pera_admin_property_quick_edit_fields( string $column_name, string $post_type ): void {
    if ( $post_type !== 'property' ) {
      return;
    }

    static $printed = false;
    if ( $printed ) {
      return;
    }
    $printed = true;

    if ( ! taxonomy_exists( 'district' ) ) {
      return;
    }

    $dropdown = wp_dropdown_categories( array(
      'taxonomy'         => 'district',
      'name'             => 'pera_district_term',
      'show_option_none' => '— No district —',
      'option_none_value'=> '0',
      'hide_empty'       => 0,
      'hierarchical'     => 1,
      'show_count'       => 0,
      'echo'             => 0,
    ) );

    if ( ! $dropdown ) {
      return;
    }
    ?>
    <!-- PERA DEBUG: district quick edit rendered -->
    <fieldset class="inline-edit-col-right">
      <div class="inline-edit-col">
        <label class="alignleft">
          <span class="title">District</span>
          <span class="input-text-wrap">
            <?php echo $dropdown; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
          </span>
        </label>
      </div>
    </fieldset>
    <?php
  }
}

if ( ! function_exists( 'pera_admin_property_bulk_edit_fields' ) ) {
  function pera_admin_property_bulk_edit_fields( string $column_name, string $post_type ): void {
    if ( $post_type !== 'property' ) {
      return;
    }

    static $printed = false;
    if ( $printed ) {
      return;
    }
    $printed = true;

    if ( ! taxonomy_exists( 'district' ) ) {
      return;
    }

    $terms = get_terms( array(
      'taxonomy'   => 'district',
      'hide_empty' => 0,
    ) );

    if ( is_wp_error( $terms ) ) {
      return;
    }

    $walker  = new Walker_CategoryDropdown();
    $options = $walker->walk(
      $terms,
      0,
      array(
        'taxonomy'     => 'district',
        'hide_empty'   => 0,
        'hierarchical' => 1,
        'show_count'   => 0,
        'selected'     => 0,
      )
    );
    ?>
    <fieldset class="inline-edit-col-right">
      <div class="inline-edit-col">
        <label class="alignleft">
          <span class="title">District</span>
          <select name="pera_bulk_district_term" class="pera-bulk-district-select">
            <option value="-1">— No Change —</option>
            <option value="0">— No district —</option>
            <?php echo $options; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
          </select>
        </label>
      </div>
    </fieldset>
    <?php
  }
}

if ( ! function_exists( 'pera_admin_property_quick_edit_assets' ) ) {
  function pera_admin_property_quick_edit_assets( string $hook_suffix ): void {
    if ( $hook_suffix !== 'edit.php' ) {
      return;
    }

    $screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
    if ( ! $screen || $screen->post_type !== 'property' ) {
      return;
    }

    wp_enqueue_script(
      'pera-admin-property-quickedit',
      get_stylesheet_directory_uri() . '/assets/js/admin-property-quickedit.js',
      array( 'jquery', 'inline-edit-post' ),
      pera_get_asset_version( '/assets/js/admin-property-quickedit.js' ),
      true
    );

    $terms = get_terms(
      array(
        'taxonomy'   => 'district',
        'hide_empty' => 0,
      )
    );

    $district_ancestors = array();
    if ( ! is_wp_error( $terms ) ) {
      foreach ( $terms as $term ) {
        $district_ancestors[ $term->term_id ] = array_map(
          'intval',
          get_ancestors( $term->term_id, 'district', 'taxonomy' )
        );
      }
    }

    wp_localize_script(
      'pera-admin-property-quickedit',
      'PERA_DISTRICT_ANCESTORS',
      $district_ancestors
    );
  }
}

if ( ! function_exists( 'pera_admin_property_quick_edit_save' ) ) {
  function pera_admin_property_quick_edit_save( int $post_id, WP_Post $post ): void {
    if ( $post->post_type !== 'property' ) {
      return;
    }

    if ( isset( $_POST['pera_bulk_district_term'] ) ) {
      return;
    }

    if ( ! taxonomy_exists( 'district' ) ) {
      return;
    }

    if ( ! isset( $_POST['pera_district_term'] ) ) {
      return;
    }

    if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
      return;
    }

    if ( wp_is_post_revision( $post_id ) ) {
      return;
    }

    if ( ! current_user_can( 'edit_post', $post_id ) ) {
      return;
    }

    if (
      ! isset( $_POST['_inline_edit'] ) ||
      ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_inline_edit'] ) ), 'inlineeditnonce' )
    ) {
      return;
    }

    $term_id = absint( wp_unslash( $_POST['pera_district_term'] ) );
    if ( $term_id > 0 ) {
      // WordPress does not auto-assign parent terms; include ancestors for consistent display/filtering.
      $ancestors = get_ancestors( $term_id, 'district', 'taxonomy' );
      $term_ids  = array_unique( array_merge( array( $term_id ), $ancestors ) );
      $term_ids  = array_map( 'intval', $term_ids );

      wp_set_object_terms( $post_id, $term_ids, 'district', false );
      return;
    }

    wp_set_object_terms( $post_id, array(), 'district', false );
  }
}

if ( ! function_exists( 'pera_admin_hide_special_quick_edit' ) ) {
  function pera_admin_hide_special_quick_edit( bool $show, string $taxonomy, string $post_type ): bool {
    if ( $post_type === 'property' && $taxonomy === 'special' ) {
      return false;
    }

    return $show;
  }
}

/* ==============================
 * Admin Uploads
 * ============================== */

if ( ! function_exists( 'pera_allow_svg_uploads' ) ) {
  function pera_allow_svg_uploads( array $mimes ): array {
    $mimes['svg']  = 'image/svg+xml';
    $mimes['svgz'] = 'image/svg+xml';
    return $mimes;
  }
}
