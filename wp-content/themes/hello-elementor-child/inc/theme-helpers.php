<?php

/**
 * Localize visitor-facing links in editor-authored HTML at render time.
 *
 * Pera Multilingual remains the authority for deciding whether a URL is local,
 * technical, external, or already localized. Stored ACF content is not mutated.
 *
 * @param string $html Editor-authored HTML.
 * @return string
 */
function pera_localize_visitor_links( $html ) {
  if ( ! is_string( $html ) || '' === $html || ! function_exists( 'pera_ml_url' ) ) {
    return $html;
  }

  return (string) preg_replace_callback(
    '/(<a\b[^>]*\bhref\s*=\s*)(["\'])(.*?)(\2)/is',
    static function ( $matches ) {
      return $matches[1] . $matches[2] . pera_ml_url( html_entity_decode( $matches[3], ENT_QUOTES, 'UTF-8' ) ) . $matches[4];
    },
    $html
  );
}

/**
 * Localize the service card button URL when ACF formats it for the frontend.
 *
 * The field-name-specific hook is the render seam used by the service cards;
 * raw ACF reads and the stored field value remain canonical.
 */
function pera_localize_service_button_link( $value, $post_id ) {
  if ( is_admin() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || ! function_exists( 'pera_ml_url' ) || 'service' !== get_post_type( $post_id ) ) {
    return $value;
  }

  return is_string( $value ) ? pera_ml_url( $value ) : $value;
}
add_filter( 'acf/format_value/name=button_link', 'pera_localize_service_button_link', 20, 2 );
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Get a cache-busting asset version based on file modification time.
 * Falls back to theme version when the file is missing.
 */
function pera_get_asset_version( string $relative_path ): string {
  $path = get_stylesheet_directory() . '/' . ltrim( $relative_path, '/' );

  if ( file_exists( $path ) ) {
    return (string) filemtime( $path );
  }

  return wp_get_theme()->get( 'Version' );
}

if ( ! function_exists( 'pera_is_standalone_auth_page' ) ) {
  /**
   * Detect the theme-owned standalone client auth templates.
   */
  function pera_is_standalone_auth_page(): bool {
    if ( isset( $GLOBALS['pagenow'] ) && 'wp-login.php' === $GLOBALS['pagenow'] ) {
      return false;
    }

    return is_page_template( array(
      'page-client-login.php',
      'page-client-forgot-password.php',
      'page-register.php',
    ) );
  }
}

if ( ! function_exists( 'pera_is_chinese_content' ) ) {
  /**
   * Detect singular Chinese-language content for the HTML lang attribute.
   */
  function pera_is_chinese_content(): bool {
    if ( is_admin() || is_feed() || ! is_singular() ) {
      return false;
    }

    $post_id = get_queried_object_id();

    if ( ! $post_id ) {
      return false;
    }

    if ( is_page_template( 'page-zh-citizenship.php' ) ) {
      return true;
    }

    $slug = get_post_field( 'post_name', $post_id );

    return is_string( $slug ) && 0 === strpos( $slug, 'zh-' );
  }
}


if ( ! function_exists( 'pera_get_term_acf_field' ) ) {
  /**
   * Get an ACF field value for a taxonomy term using resilient candidate keys.
   *
   * @return mixed|null
   */
  function pera_get_term_acf_field( string $field_name, ?WP_Term $term = null ) {
    if ( $field_name === '' || ! function_exists( 'get_field' ) ) {
      return null;
    }

    if ( ! ( $term instanceof WP_Term ) ) {
      $queried = get_queried_object();
      if ( $queried instanceof WP_Term ) {
        $term = $queried;
      }
    }

    if ( ! ( $term instanceof WP_Term ) ) {
      return null;
    }

    if ( empty( $term->taxonomy ) || empty( $term->term_id ) ) {
      return null;
    }

    $term_id    = (int) $term->term_id;
    $candidates = array(
      $term,
      $term->taxonomy . '_' . $term_id,
      'term_' . $term_id,
      $term_id,
    );

    foreach ( $candidates as $candidate ) {
      $value = get_field( $field_name, $candidate );
      if ( $value !== null && $value !== false && $value !== '' && $value !== array() ) {
        return $value;
      }
    }

    return null;
  }
}

if ( ! function_exists( 'pera_get_term_short_label' ) ) {
  /**
   * Get a frontend-friendly taxonomy term label, falling back to the full name.
   *
   * @param mixed $term WP_Term-like object.
   */
  function pera_get_term_short_label( $term ): string {
    if ( ! $term || is_wp_error( $term ) ) {
      return '';
    }

    $label = '';

    if ( function_exists( 'get_field' ) ) {
      $label = get_field( 'short_label', $term );

      if ( ! $label && ! empty( $term->taxonomy ) && ! empty( $term->term_id ) ) {
        $label = get_field( 'short_label', $term->taxonomy . '_' . $term->term_id );
      }
    }

    $label = is_string( $label ) ? trim( $label ) : '';

    return $label !== '' ? $label : (string) ( function_exists( 'pera_ml_term' ) ? pera_ml_term( $term ) : $term->name );
  }
}



if ( ! function_exists( 'pera_get_site_logo_markup' ) ) {
  /**
   * Build site logo markup with custom logo as primary source.
   *
   * @param array $args Optional overrides.
   */
  function pera_get_site_logo_markup( array $args = array() ): string {
    $defaults = array(
      'link_class'  => 'site-logo logo-pera',
      'img_class'   => '',
      'aria_label'  => get_bloginfo( 'name' ),
      'title'       => get_bloginfo( 'name' ),
      'home_url'      => function_exists( 'pera_ml_home_url' ) ? pera_ml_home_url() : home_url( '/' ),
      'fallback_width' => 120,
      'show_since'     => false,
      'since_text'     => 'SINCE 2016',
    );

    $args = wp_parse_args( $args, $defaults );

    $link_class = trim( (string) $args['link_class'] );
    $img_class  = trim( (string) $args['img_class'] );
    $aria_label = (string) $args['aria_label'];
    $title      = (string) $args['title'];
    $home_url      = (string) $args['home_url'];
    $fallback_width = (int) $args['fallback_width'];
    $show_since     = ! empty( $args['show_since'] );
    $since_text     = trim( (string) $args['since_text'] );

    $logo_id    = (int) get_theme_mod( 'custom_logo' );
    $logo_width = $fallback_width > 0 ? $fallback_width : 120;

    if ( $logo_id > 0 ) {
      $image_classes = trim( 'custom-logo pera-site-logo-image ' . $img_class );
      $image_html    = wp_get_attachment_image(
        $logo_id,
        'full',
        false,
        array(
          'class'   => $image_classes,
          'loading' => 'eager',
        )
      );

      if ( $image_html ) {
        $logo_inner = sprintf(
          '<span class="site-logo__mark" aria-hidden="true">%1$s</span>',
          $image_html
        );

        if ( $show_since && $since_text !== '' ) {
          $logo_inner .= sprintf(
            '<span class="site-logo__since">%1$s</span>',
            esc_html( $since_text )
          );
        }

        return sprintf(
          '<a href="%1$s" class="%2$s" aria-label="%3$s" title="%4$s">%5$s</a>',
          esc_url( $home_url ),
          esc_attr( $link_class ),
          esc_attr( $aria_label ),
          esc_attr( $title ),
          $logo_inner
        );
      }
    }

    $logo_path = get_stylesheet_directory() . '/logos-icons/pera-logo.svg';

    if ( file_exists( $logo_path ) ) {
      $logo_inner = sprintf(
        '<span class="site-logo__mark" aria-hidden="true">%1$s</span>',
        file_get_contents( $logo_path )
      );

      if ( $show_since && $since_text !== '' ) {
        $logo_inner .= sprintf(
          '<span class="site-logo__since">%1$s</span>',
          esc_html( $since_text )
        );
      }

      return sprintf(
        '<a href="%1$s" class="%2$s" aria-label="%3$s" title="%4$s">%5$s</a>',
        esc_url( $home_url ),
        esc_attr( $link_class ),
        esc_attr( $aria_label ),
        esc_attr( $title ),
        $logo_inner
      );
    }

    $fallback_logo = sprintf(
      '<span class="site-logo__mark" aria-hidden="true"><img src="%1$s" alt="%2$s" width="%3$d" class="%4$s" /></span>',
      esc_url( get_stylesheet_directory_uri() . '/logos-icons/logo-white.svg' ),
      esc_attr( get_bloginfo( 'name' ) ),
      $logo_width,
      esc_attr( $img_class )
    );

    if ( $show_since && $since_text !== '' ) {
      $fallback_logo .= sprintf(
        '<span class="site-logo__since">%1$s</span>',
        esc_html( $since_text )
      );
    }

    return sprintf(
      '<a href="%1$s" class="%2$s" aria-label="%3$s" title="%4$s">%5$s</a>',
      esc_url( $home_url ),
      esc_attr( $link_class ),
      esc_attr( $aria_label ),
      esc_attr( $title ),
      $fallback_logo
    );
  }
}
/**
 * Helper: are we on a BLOG archive (not property archives)?
 * - Category / Tag / Author / Date archives for posts
 * - Excludes custom post type "property" archives and property taxonomies
 */
 

function pera_is_blog_archive() {
    // Only archives
    if ( ! is_archive() ) {
        return false;
    }

    // Exclude property CPT archive
    if ( is_post_type_archive( 'property' ) ) {
        return false;
    }

    // Exclude property taxonomies
    if ( is_tax( array(
        'property_type',
        'region',
        'district',
        'special',
        'property_tags',
    ) ) ) {
        return false;
    }

    return true;
}

/**
 * Get normalized featured guide post IDs for a category term.
 *
 * @param WP_Term|null $term Category term.
 * @return int[]
 */
function pera_get_category_featured_guide_post_ids( ?WP_Term $term = null ): array {
    if ( ! ( $term instanceof WP_Term ) ) {
        return array();
    }

    if ( ! function_exists( 'pera_get_term_acf_field' ) ) {
        return array();
    }

    $raw_featured_links = pera_get_term_acf_field( 'featured_guide_links', $term );
    if ( ! is_array( $raw_featured_links ) || empty( $raw_featured_links ) ) {
        return array();
    }

    $featured_post_ids = array();

    foreach ( $raw_featured_links as $featured_item ) {
        $candidate_post_id = 0;

        if ( $featured_item instanceof WP_Post ) {
            $candidate_post_id = (int) $featured_item->ID;
        } elseif ( is_numeric( $featured_item ) ) {
            $candidate_post_id = (int) $featured_item;
        } elseif ( is_array( $featured_item ) ) {
            if ( isset( $featured_item['ID'] ) && is_numeric( $featured_item['ID'] ) ) {
                $candidate_post_id = (int) $featured_item['ID'];
            } elseif ( isset( $featured_item['id'] ) && is_numeric( $featured_item['id'] ) ) {
                $candidate_post_id = (int) $featured_item['id'];
            }
        }

        if ( ( function_exists( 'pera_ml_country_visible' ) && ! pera_ml_country_visible( $candidate_post_id ) ) || $candidate_post_id <= 0 ) {
            continue;
        }

        $post_status = get_post_status( $candidate_post_id );
        if ( 'publish' !== $post_status ) {
            continue;
        }

        $featured_post_ids[] = $candidate_post_id;
    }

    if ( empty( $featured_post_ids ) ) {
        return array();
    }

    return array_values( array_unique( $featured_post_ids ) );
}

/**
 * Are we on a PROPERTY archive (CPT or its taxonomies)?
 */
function pera_is_property_archive() {
    return is_post_type_archive( 'property' ) || is_tax( array(
        'property_type',
        'region',
        'district',
        'special',
        'property_tags',
    ) );
}

/**
 * Enqueue the shared V2 property archive CSS bundle.
 *
 * @param bool $needs_slider Whether slider.css should be added as a dependency.
 */
function pera_enqueue_property_archive_assets( bool $needs_slider = false ): void {
  wp_enqueue_style(
    'pera-card-typography',
    get_stylesheet_directory_uri() . '/css/card-typography.css',
    array( 'pera-main-css' ),
    pera_get_asset_version( '/css/card-typography.css' )
  );

  wp_enqueue_style(
    'pera-property-css',
    get_stylesheet_directory_uri() . '/css/property.css',
    array( 'pera-main-css' ),
    pera_get_asset_version( '/css/property.css' )
  );

  $deps = array( 'pera-main-css', 'pera-card-typography' );
  if ( $needs_slider ) {
    $deps[] = 'pera-slider-css';
  }

  wp_enqueue_style(
    'pera-property-card',
    get_stylesheet_directory_uri() . '/css/property-card.css',
    $deps,
    pera_get_asset_version( '/css/property-card.css' )
  );
}

/**
 * Get the current taxonomy archive context (taxonomy + term ID).
 *
 * @param array $allowed_taxonomies Optional allowlist of taxonomies.
 * @return array{taxonomy:string,term_id:int}|array
 */
function pera_get_taxonomy_archive_context( array $allowed_taxonomies = array() ): array {
  if ( ! is_tax() ) {
    return array();
  }

  $qo = get_queried_object();
  if ( ! ( $qo instanceof WP_Term ) || is_wp_error( $qo ) ) {
    return array();
  }

  $taxonomy = isset( $qo->taxonomy ) ? (string) $qo->taxonomy : '';
  $term_id  = isset( $qo->term_id ) ? (int) $qo->term_id : 0;

  if ( $taxonomy === '' || $term_id <= 0 ) {
    return array();
  }

  if ( ! empty( $allowed_taxonomies ) && ! in_array( $taxonomy, $allowed_taxonomies, true ) ) {
    return array();
  }

  return array(
    'taxonomy' => $taxonomy,
    'term_id'  => $term_id,
  );
}

/**
 * Get taxonomy context for property tax term archives.
 *
 * @return array{taxonomy:string,term_id:int}|array
 */
function pera_get_property_tax_archive_context(): array {
  if ( ! is_tax() ) {
    return array();
  }

  $qo = get_queried_object();
  if ( ! ( $qo instanceof WP_Term ) || is_wp_error( $qo ) ) {
    return array();
  }

  $taxonomy = isset( $qo->taxonomy ) ? (string) $qo->taxonomy : '';
  $term_id  = isset( $qo->term_id ) ? (int) $qo->term_id : 0;

  if ( $taxonomy === '' || $term_id <= 0 ) {
    return array();
  }

  if ( ! taxonomy_exists( $taxonomy ) ) {
    return array();
  }

  if ( ! is_object_in_taxonomy( 'property', $taxonomy ) ) {
    return array();
  }

  return array(
    'taxonomy' => $taxonomy,
    'term_id'  => $term_id,
  );
}

/**
 * Force all PROPERTY archives (CPT + taxonomies)
 * to use our archive-property.php template.
 */
function pera_force_property_archive_template( $template ) {

    // Only affect the front end
    if ( is_admin() ) {
        return $template;
    }

    if ( pera_is_property_archive() ) {
        $custom = get_stylesheet_directory() . '/archive-property.php';

        if ( file_exists( $custom ) ) {
            return $custom;
        }
    }

    return $template;
}

/* =======================================================
   PRELOAD MONTSERRAT (ALL PAGES)
   ======================================================= */
function pera_preload_fonts() {
  $base_uri  = get_stylesheet_directory_uri() . '/fonts/';
  $base_path = get_stylesheet_directory() . '/fonts/';
  $fonts     = array(
    'Montserrat-Regular.woff2',
    // Heading weights are requested by CSS when needed.
  );

  foreach ( $fonts as $font ) {
    if ( ! file_exists( $base_path . $font ) ) {
      continue;
    }

    echo '<link rel="preload" as="font" href="' . esc_url( $base_uri . $font ) . '" type="font/woff2" crossorigin>' . "\n";
  }
}

/* =======================================================
   9. Ensure the "Forgot Password" page exists with correct slug and template
   ======================================================= */
function pera_register_forgot_password_page() {

    $page_slug     = 'client-forgot-password';
    $page_title    = 'Forgot Password';
    $template_file = 'page-client-forgot-password.php';

    $existing_page = get_page_by_path( $page_slug );

    if ( ! $existing_page ) {

        $page_id = wp_insert_post( array(
            'post_title'   => $page_title,
            'post_name'    => $page_slug,
            'post_status'  => 'publish',
            'post_type'    => 'page',
        ) );

        if ( ! is_wp_error( $page_id ) ) {
            update_post_meta( $page_id, '_wp_page_template', $template_file );
        }

    } else {

        update_post_meta( $existing_page->ID, '_wp_page_template', $template_file );

        if ( $existing_page->post_name !== $page_slug ) {
            wp_update_post( array(
                'ID'        => $existing_page->ID,
                'post_name' => $page_slug,
            ) );
        }
    }
}


if ( ! function_exists( 'pera_normalize_related_district_term' ) ) {
  /**
   * Normalize an ACF value into a district term.
   *
   * @param mixed $value Raw ACF value.
   * @return WP_Term|null
   */
  function pera_normalize_related_district_term( $value ) {
    if ( $value instanceof WP_Term ) {
      return ( $value->taxonomy === 'district' ) ? $value : null;
    }

    if ( is_numeric( $value ) ) {
      $term = get_term( (int) $value, 'district' );
      return ( $term instanceof WP_Term && ! is_wp_error( $term ) ) ? $term : null;
    }

    if ( is_object( $value ) && isset( $value->term_id ) ) {
      $term_id = (int) $value->term_id;
      if ( $term_id > 0 ) {
        $term = get_term( $term_id, 'district' );
        return ( $term instanceof WP_Term && ! is_wp_error( $term ) ) ? $term : null;
      }
    }

    if ( is_array( $value ) ) {
      if ( isset( $value['term_id'] ) ) {
        $term = get_term( (int) $value['term_id'], 'district' );
        return ( $term instanceof WP_Term && ! is_wp_error( $term ) ) ? $term : null;
      }

      foreach ( $value as $item ) {
        $term = pera_normalize_related_district_term( $item );
        if ( $term instanceof WP_Term ) {
          return $term;
        }
      }
    }

    return null;
  }
}

if ( ! function_exists( 'pera_get_related_guide_district_context' ) ) {
  /**
   * Resolve related district context for a guide-like post.
   *
   * @param int $post_id Post ID.
   * @return array{term:WP_Term|null,field_name:string,raw_type:string}
   */
  function pera_get_related_guide_district_context( int $post_id ): array {
    $context = array(
      'term'      => null,
      'field_name'=> '',
      'raw_type'  => '',
    );

    if ( $post_id <= 0 || ! function_exists( 'get_field' ) ) {
      return $context;
    }

    $field_names = apply_filters(
      'pera_related_guide_district_field_names',
      array( 'related_district', 'guide_district', 'district', 'related_districts' ),
      $post_id
    );

    if ( ! is_array( $field_names ) ) {
      return $context;
    }

    foreach ( $field_names as $field_name ) {
      $field_name = sanitize_key( (string) $field_name );
      if ( $field_name === '' ) {
        continue;
      }

      $raw_value = get_field( $field_name, $post_id );
      if ( empty( $raw_value ) ) {
        continue;
      }

      $term = pera_normalize_related_district_term( $raw_value );
      if ( $term instanceof WP_Term ) {
        $context['term']       = $term;
        $context['field_name'] = $field_name;
        $context['raw_type']   = gettype( $raw_value );
        return $context;
      }
    }

    return $context;
  }
}

if ( ! function_exists( 'pera_render_related_guide_property_block' ) ) {
  /**
   * Render a district-filtered latest property block for guide-like posts.
   *
   * @param int   $post_id Post ID.
   * @param array $args Optional args.
   * @return string
   */
  function pera_render_related_guide_property_block( int $post_id, array $args = array() ): string {
    if ( $post_id <= 0 ) {
      return '';
    }

    $is_guide_like = function_exists( 'pera_schema_is_guide_like_post' )
      ? pera_schema_is_guide_like_post( $post_id )
      : has_category( 'regional-guides', $post_id );

    if ( ! $is_guide_like ) {
      return '';
    }

    $defaults = array(
      'posts_per_page' => 4,
      'show_contact_cta'=> true,
      'container_class' => 'pera-guide-related-properties',
    );

    $args = wp_parse_args( $args, $defaults );
    $district_context = pera_get_related_guide_district_context( $post_id );
    $district_term    = isset( $district_context['term'] ) ? $district_context['term'] : null;

    if ( ! ( $district_term instanceof WP_Term ) || $district_term->taxonomy !== 'district' ) {
      return '';
    }

    $district_link = get_term_link( $district_term );
    if ( is_wp_error( $district_link ) || ! is_string( $district_link ) || $district_link === '' ) {
      return '';
    }

    $query_args = array(
      'post_type'              => 'property',
      'post_status'            => 'publish',
      'posts_per_page'         => max( 1, (int) $args['posts_per_page'] ),
      'ignore_sticky_posts'    => true,
      'no_found_rows'          => true,
      'update_post_meta_cache' => false,
      'update_post_term_cache' => true,
      'tax_query'              => array(
        array(
          'taxonomy'         => 'district',
          'field'            => 'term_id',
          'terms'            => array( (int) $district_term->term_id ),
          'include_children' => true,
        ),
      ),
    );

    $query_args = apply_filters( 'pera_related_guide_property_query_args', $query_args, $district_term, $post_id );

    $properties = new WP_Query( $query_args );

    try {
      if ( ! $properties->have_posts() ) {
        return '';
      }

      ob_start();
      ?>
      <section class="<?php echo esc_attr( $args['container_class'] ); ?>" aria-label="<?php echo esc_attr( sprintf( pera_ml_ui( 'Latest properties for sale in %s', 'theme.related_properties.section_label' ), ( function_exists( 'pera_ml_term' ) ? pera_ml_term( $district_term ) : $district_term->name ) ) ); ?>">
        <h2><?php echo esc_html( sprintf( pera_ml_ui( 'Latest Properties for Sale in %s', 'theme.related_properties.heading' ), ( function_exists( 'pera_ml_term' ) ? pera_ml_term( $district_term ) : $district_term->name ) ) ); ?></h2>

        <div class="cards-slider cards-slider--sidebar cards-slider--snap">
          <div class="slider-track">
            <?php while ( $properties->have_posts() ) : $properties->the_post(); ?>
              <?php
              pera_render_property_card( array(
                'variant'       => 'sidebar',
                'card_classes'  => 'slider-card',
                'show_badges'   => true,
                'show_admin'    => false,
                'show_excerpt'  => true,
                'excerpt_words' => 18,
                'image_size'    => 'large',
              ) );
              ?>
            <?php endwhile; ?>

            <article class="slider-card post-card post-card--cta home-editorial-posts__cta pera-card-shell" aria-label="<?php echo esc_attr( sprintf( pera_ml_ui( 'Property actions for %s', 'theme.related_properties.actions_label' ), ( function_exists( 'pera_ml_term' ) ? pera_ml_term( $district_term ) : $district_term->name ) ) ); ?>">
              <div class="post-card-body">
                <h3 class="post-card-title"><?php echo esc_html( pera_ml_ui( 'Like what you see?', 'theme.inc.theme-helpers.like_what_you_see' ) ); ?></h3>
                <div class="home-editorial-posts__cta-actions">
                  <a class="btn btn--solid btn--blue" href="<?php echo esc_url( $district_link ); ?>"><?php echo esc_html( sprintf( pera_ml_ui( 'See all property for sale in %s', 'theme.related_properties.view_all' ), ( function_exists( 'pera_ml_term' ) ? pera_ml_term( $district_term ) : $district_term->name ) ) ); ?></a>
                  <a class="btn btn--ghost btn--green" href="<?php echo esc_url( home_url( '/contact-us/' ) ); ?>"><?php echo esc_html( pera_ml_ui( 'Contact us', 'theme.inc.theme-helpers.contact_us' ) ); ?></a>
                </div>
              </div>
            </article>
          </div>
        </div>
      </section>
      <?php

      return (string) ob_get_clean();
    } finally {
      wp_reset_postdata();
    }
  }
}

if ( ! function_exists( 'pera_inject_related_properties_into_guide_content' ) ) {
  /**
   * Inject district-matched latest properties into guide post content.
   *
   * @param string $content Post content.
   * @return string
   */
  function pera_inject_related_properties_into_guide_content( string $content ): string {
    if ( is_admin() || is_feed() || wp_doing_ajax() ) {
      return $content;
    }

    if ( ! is_singular( 'post' ) || ! in_the_loop() || ! is_main_query() ) {
      return $content;
    }

    $post_id = (int) get_the_ID();
    if ( $post_id <= 0 ) {
      return $content;
    }

    if ( strpos( $content, 'pera-guide-related-properties' ) !== false ) {
      return $content;
    }

    $block = pera_render_related_guide_property_block( $post_id, array(
      'posts_per_page' => 4,
      'show_contact_cta' => true,
    ) );

    if ( $block === '' ) {
      return $content;
    }

    $insert_after_paragraph = (int) apply_filters(
      'pera_related_guide_properties_insert_after_paragraph',
      10,
      $post_id
    );
    if ( $insert_after_paragraph < 1 ) {
      $insert_after_paragraph = 1;
    }

    $paragraph_closings = array();
    preg_match_all( '/<\/p>/i', $content, $paragraph_closings, PREG_OFFSET_CAPTURE );
    if (
      isset( $paragraph_closings[0] )
      && is_array( $paragraph_closings[0] )
      && isset( $paragraph_closings[0][ $insert_after_paragraph - 1 ][1] )
    ) {
      $match      = (string) $paragraph_closings[0][ $insert_after_paragraph - 1 ][0];
      $match_pos  = (int) $paragraph_closings[0][ $insert_after_paragraph - 1 ][1];
      $insert_pos = $match_pos + strlen( $match );
      return substr( $content, 0, $insert_pos ) . $block . substr( $content, $insert_pos );
    }

    if ( preg_match( '/<h2[^>]*>.*?<\/h2>/is', $content, $matches, PREG_OFFSET_CAPTURE ) ) {
      $match      = $matches[0][0];
      $match_pos  = (int) $matches[0][1];
      $insert_pos = $match_pos + strlen( $match );
      return substr( $content, 0, $insert_pos ) . $block . substr( $content, $insert_pos );
    }

    return $content . $block;
  }

  add_filter( 'the_content', 'pera_inject_related_properties_into_guide_content', 20 );
}

/**
 * Render a route-preserving language navigation when Pera Multilingual is available.
 *
 * @param string $context Either "desktop" or "mobile".
 * @return void
 */
function pera_render_header_language_switcher( $context = 'desktop' ) {
  if ( ! class_exists( 'Pera_ML_Plugin' ) ) {
    return;
  }

  $plugin = Pera_ML_Plugin::instance();
  if ( ! is_callable( array( $plugin, 'registry' ) ) || ! is_callable( array( $plugin, 'router' ) ) ) {
    return;
  }

  $registry  = $plugin->registry();
  $router    = $plugin->router();
  $languages = $registry->publicly_available();
  if ( count( $languages ) < 2 ) {
    return;
  }

  $current_code = $router->current_language();
  $request_uri = isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( (string) $_SERVER['REQUEST_URI'] ) : '/';
  $current_url = home_url( $request_uri );
  $is_offcanvas = 'mobile' === $context;
  $list_id = 'pera-language-options-' . $context;
  $label = pera_ml_ui( 'Select language', 'theme.inc.theme-helpers.select_language' );
  $current_name = $languages[ $current_code ]['native_name'] ?? ( $registry->get( $current_code )['native_name'] ?? $current_code );
  ?>
  <nav class="header-language-switcher header-language-switcher--<?php echo esc_attr( $context ); ?>" aria-label="<?php echo esc_attr( pera_ml_ui( 'Select language', 'theme.inc.theme-helpers.select_language' ) ); ?>">
    <button class="header-language-switcher__toggle" type="button" aria-expanded="false" aria-controls="<?php echo esc_attr( $list_id ); ?>" aria-label="<?php echo esc_attr( $is_offcanvas ? $label . ': ' . $current_name : $label ); ?>">
      <svg class="icon" aria-hidden="true">
        <use href="<?php echo esc_url( get_stylesheet_directory_uri() . '/logos-icons/icons.svg?ver=lucide-languages-1#icon-language' ); ?>"></use>
      </svg>
      <?php if ( $is_offcanvas ) : ?>
        <bdi lang="<?php echo esc_attr( $current_code ); ?>"><?php echo esc_html( $current_name ); ?></bdi>
      <?php endif; ?>
      <span class="header-language-switcher__chevron" aria-hidden="true">▾</span>
    </button>
    <ul id="<?php echo esc_attr( $list_id ); ?>" class="header-language-switcher__list">
      <?php foreach ( $languages as $code => $language ) : ?>
        <li>
          <a
            href="<?php echo esc_url( apply_filters( 'pera_ml_switcher_url', $router->url_for_language( $current_url, $code ), $code ) ); ?>"
            hreflang="<?php echo esc_attr( ! empty( $language['hreflang'] ) ? $language['hreflang'] : $code ); ?>"
            lang="<?php echo esc_attr( $code ); ?>"
            <?php echo $code === $current_code ? 'aria-current="page"' : ''; ?>
          ><?php echo esc_html( $language['native_name'] ); ?></a>
        </li>
      <?php endforeach; ?>
    </ul>
  </nav>
  <?php
}

/** Render a cache-neutral currency selector when the currency plugin is active. */
function pera_render_currency_selector( $context = 'header' ) {
  if ( ! function_exists( 'pera_currency_get_supported' ) || ! class_exists( 'Pera_Currency_Assets' ) ) return;

  $codes = array_keys( pera_currency_get_supported() );
  $codes = array_values( array_intersect( array( 'USD', 'EUR', 'GBP', 'CNY' ), $codes ) );
  if ( count( $codes ) !== 4 ) return;

  $is_offcanvas = 'offcanvas' === $context;
  $list_id      = 'pera-currency-options-' . $context;
  ?>
  <div class="pera-currency-selector pera-currency-selector--<?php echo esc_attr( $context ); ?>" data-pera-currency-selector data-pera-currency-label="<?php echo esc_attr( pera_ml_ui( 'Currency', 'theme.inc.theme-helpers.currency' ) ); ?>">
    <button class="pera-currency-selector__trigger" type="button" aria-expanded="false" aria-controls="<?php echo esc_attr( $list_id ); ?>" aria-label="<?php echo esc_attr( pera_ml_ui( 'Select currency', 'theme.inc.theme-helpers.select_currency' ) ); ?>" data-pera-currency-trigger>
      <svg class="icon" aria-hidden="true">
        <use data-pera-currency-symbol href="<?php echo esc_url( get_stylesheet_directory_uri() . '/logos-icons/icons.svg?ver=currency-1#icon-currency-USD' ); ?>"></use>
      </svg>
      <?php if ( $is_offcanvas ) : ?>
        <bdi data-pera-currency-code>USD</bdi>
      <?php endif; ?>
      <span class="pera-currency-selector__chevron" aria-hidden="true">▾</span>
    </button>
    <div id="<?php echo esc_attr( $list_id ); ?>" class="pera-currency-selector__list" aria-label="<?php echo esc_attr( pera_ml_ui( 'Select currency', 'theme.inc.theme-helpers.select_currency' ) ); ?>">
      <?php foreach ( $codes as $code ) : ?>
        <button type="button" dir="ltr" data-pera-currency-option="<?php echo esc_attr( $code ); ?>"<?php echo 'USD' === $code ? ' aria-current="true" class="is-active"' : ''; ?>><?php echo esc_html( $code ); ?></button>
      <?php endforeach; ?>
    </div>
  </div>
  <?php
}
