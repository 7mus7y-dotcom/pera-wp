<?php
/**
 * Template Name: V2 Property Archive (AJAX)
 * Description: V2 property search page (progressive enhancement: SSR + AJAX).
 */

if ( ! defined( 'ABSPATH' ) ) exit;

$archive_base_candidate = function_exists( 'pera_property_archive_base_url' )
  ? (string) pera_property_archive_base_url()
  : '';

// Do not use get_permalink() on archive templates: it can resolve to the loop's global $post URL.
$archive_base_url = trim( $archive_base_candidate ) !== ''
  ? trailingslashit( $archive_base_candidate )
  : trailingslashit( home_url( '/property/' ) );
$archive_base_url = function_exists( 'pera_ml_url' ) ? pera_ml_url( $archive_base_url ) : $archive_base_url;

// AJAX may add the first price nodes after page load, so enqueue independently of SSR results.
if ( function_exists( 'pera_property_display_price_enqueue_assets' ) ) {
  pera_property_display_price_enqueue_assets();
}

get_header();

/* ------------------------------------------------------------
   HERO TITLE / DESCRIPTION (page template safe)
   - Do NOT reference $property_query here (it is created later)
------------------------------------------------------------ */
$property_archive_settings_page_id = function_exists( 'pera_get_property_archive_settings_page_id' )
  ? pera_get_property_archive_settings_page_id()
  : 0;

$property_archive_get_field = static function ( string $field_name ) use ( $property_archive_settings_page_id ) {
  if ( ! $property_archive_settings_page_id || ! function_exists( 'get_field' ) ) {
    return '';
  }

  $value = get_field( $field_name, $property_archive_settings_page_id );

  return is_string( $value ) ? trim( $value ) : $value;
};

$archive_title_fallback       = pera_ml_ui( 'Property for sale in Istanbul', 'theme.template.archive_property.title_fallback' );
$archive_description_fallback = pera_ml_ui( 'With access to a wide range of property for sale in Istanbul, from central apartments to family homes, villas and investment opportunities, we can help you find options that match your budget and requirements. Tell us what you are looking for — including your preferred areas, property type, budget and purchase goals — and our team will prepare a focused shortlist for you.', 'theme.template.archive_property.description_fallback' );
$archive_intro_fallback = pera_ml_ui( 'Explore property for sale in Istanbul, from central apartments to family homes and Bosphorus villas. Compare locations, property types and asking prices, then narrow your search by bedrooms and budget. Buying a home or investing? Share your preferred districts and purchase plans with our team for a tailored shortlist.', 'theme.template.archive_property.intro_fallback' );

$archive_title = (string) $property_archive_get_field( 'archive_h1' );
if ( $archive_title === '' ) {
  $archive_title = $archive_title_fallback;
}

$archive_subtitle = (string) $property_archive_get_field( 'archive_subtitle' );

$archive_intro_content = (string) $property_archive_get_field( 'archive_intro_content' );
if ( $archive_intro_content === '' ) {
  $archive_intro_content = $archive_intro_fallback;
}

$archive_description = $archive_subtitle !== '' ? $archive_subtitle : wp_strip_all_tags( $archive_intro_content );

// ------------------------------------------------------------
// 1) PAGED RESOLUTION (robust for /page/N/ and ?paged=N)
// ------------------------------------------------------------
$paged = max(
  1,
  (int) get_query_var( 'paged' ),
  (int) get_query_var( 'page' ),
  isset( $_GET['paged'] ) ? absint( $_GET['paged'] ) : 0
);


/* ------------------------------------------------------------
   2) READ FILTERS FROM QUERY STRING (GET)
   (These variables drive:
   - SSR query for SEO pagination
   - initial UI state for controls
------------------------------------------------------------ */

// Property type (single-select taxonomy slug)
$current_type = isset( $_GET['property_type'] )
  ? sanitize_title( wp_unslash( (string) $_GET['property_type'] ) )
  : '';

// District (multi-select)
$normalize_tax_slugs = static function ( $raw ) {
  $values = array();

  if ( is_array( $raw ) ) {
    foreach ( $raw as $item ) {
      $decoded_item = rawurldecode( wp_unslash( (string) $item ) );
      foreach ( explode( ',', $decoded_item ) as $piece ) {
        $values[] = $piece;
      }
    }
  } elseif ( is_string( $raw ) ) {
    $decoded_raw = rawurldecode( wp_unslash( $raw ) );
    $values      = explode( ',', $decoded_raw );
  }

  $values = array_map(
    static function ( $value ) {
      return sanitize_title( trim( (string) $value ) );
    },
    $values
  );

  $values = array_values( array_unique( array_filter( $values ) ) );

  return $values;
};

$current_district = array();
if ( isset( $_GET['district'] ) ) {
  $current_district = $normalize_tax_slugs( $_GET['district'] );
}

// Tags (multi-select)
$current_tag = array();
if ( isset( $_GET['property_tags'] ) ) {
  $current_tag = $normalize_tax_slugs( $_GET['property_tags'] );
}

// Bedrooms (V2 single radio)
$selected_beds = isset($_GET['v2_beds'])
  ? sanitize_text_field( wp_unslash( (string) $_GET['v2_beds'] ) )
  : '';


// Keyword
$current_keyword = isset( $_GET['s'] )
  ? sanitize_text_field( wp_unslash( (string) $_GET['s'] ) )
  : '';
$current_keyword = trim( $current_keyword );

$current_keyword_is_post_id = ( $current_keyword !== '' ) && preg_match( '/^\d+$/', $current_keyword );
$current_keyword_post_id    = $current_keyword_is_post_id ? absint( $current_keyword ) : 0;

// Taxonomy archive context (property tax term archives).
$taxonomy_context = function_exists( 'pera_get_property_tax_archive_context' )
  ? pera_get_property_tax_archive_context()
  : array();
  
  // Sort (match V1: date_desc/date_asc/price_asc/price_desc)
$sort = isset( $_GET['sort'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['sort'] ) ) : 'date_desc';
$allowed_sorts = array( 'date_desc', 'date_asc', 'price_asc', 'price_desc' );
if ( ! in_array( $sort, $allowed_sorts, true ) ) {
  $sort = 'date_desc';
}

$hide_sold = isset( $_GET['hide_sold'] )
  && ! is_array( $_GET['hide_sold'] )
  && '1' === (string) wp_unslash( $_GET['hide_sold'] );

$current_completion_timeframe = isset( $_GET['completion_timeframe'] ) && is_string( $_GET['completion_timeframe'] )
  ? pera_property_archive_normalize_completion_timeframe( wp_unslash( $_GET['completion_timeframe'] ) )
  : 'any';
$completion_timeframe_options = array(
  'any'             => pera_ml_ui( 'Any completion date', 'theme.template.archive_property.completion_any' ),
  'key_ready'       => pera_ml_ui( 'Key-ready', 'theme.template.archive_property.completion_key_ready' ),
  'within_6_months'  => pera_ml_ui( 'Within 6 months', 'theme.template.archive_property.completion_within_6_months' ),
  'within_12_months' => pera_ml_ui( 'Within 12 months', 'theme.template.archive_property.completion_within_12_months' ),
  'within_24_months' => pera_ml_ui( 'Within 24 months', 'theme.template.archive_property.completion_within_24_months' ),
);


/* ------------------------------------------------------------
   3) GLOBAL PRICE BOUNDS (V2 meta range)
------------------------------------------------------------ */
if ( function_exists( 'pera_v2_get_price_bounds' ) ) {
  $bounds = pera_v2_get_price_bounds();
  $global_min_price = isset( $bounds['min'] ) ? (int) $bounds['min'] : 100000;
  $global_max_price = isset( $bounds['max'] ) ? (int) $bounds['max'] : 5000000;
} else {
  $global_min_price = 100000;
  $global_max_price = 5000000;
}

/* ------------------------------------------------------------
   4) PRICE QS + SLIDER POSITIONS
   IMPORTANT:
   - slider UI can show bounds even when no price filter is active
   - hidden inputs should be empty unless HAS_PRICE_QS or user touches slider (JS)
------------------------------------------------------------ */
$qs_min = ( isset( $_GET['min_price'] ) && $_GET['min_price'] !== '' ) ? absint( $_GET['min_price'] ) : 0;
$qs_max = ( isset( $_GET['max_price'] ) && $_GET['max_price'] !== '' ) ? absint( $_GET['max_price'] ) : 0;
$has_price_qs = ( $qs_min > 0 || $qs_max > 0 );

// Default to global bounds when not specified
$slider_min = ( $qs_min > 0 ) ? $qs_min : $global_min_price;
$slider_max = ( $qs_max > 0 ) ? $qs_max : $global_max_price;

// Defensive swap/clamp
if ( $slider_min > $slider_max ) {
  $tmp = $slider_min;
  $slider_min = $slider_max;
  $slider_max = $tmp;
}

$slider_min = max( $global_min_price, (int) $slider_min );
$slider_max = min( $global_max_price, (int) $slider_max );

/* ------------------------------------------------------------
   SSR QUERY (SEO pagination baseline)
   - Mirrors the V2 AJAX filtering logic closely
   - Supports:
     district[] (IN)
     property_type (single)
     property_tags[] (IN)
     v2_beds (radio, via v2_index_flat token)
     min_price/max_price (via v2_price_usd_min/max overlap logic)
     keyword (s)
   - IMPORTANT: define meta_query as an array before pushing to it
------------------------------------------------------------ */

$ctx = array(
  'paged'                      => $paged,
  'current_district'           => $current_district,
  'current_tag'                => $current_tag,
  'current_type'               => $current_type,
  'selected_beds'              => $selected_beds,
  'current_keyword'            => $current_keyword,
  'allow_draft_search'         => true,
  'current_keyword_is_post_id' => $current_keyword_is_post_id,
  'current_keyword_post_id'    => $current_keyword_post_id,
  'taxonomy_context'           => $taxonomy_context,
  'has_price_qs'               => $has_price_qs,
  'qs_min'                     => $qs_min,
  'qs_max'                     => $qs_max,
	'hide_sold'                  => $hide_sold,
  'completion_timeframe'       => $current_completion_timeframe,
  'sort'                       => $sort,
);

$args = pera_property_archive_build_args_from_context( $ctx );

$property_query = new WP_Query( $args );
$initial_count_text = sprintf(
  pera_ml_ui( '%d properties found', 'theme.template.archive_property.properties_found' ),
  (int) $property_query->found_posts
);
                            
$debug_enabled = pera_is_frontend_admin_equivalent() && isset( $_GET['pera_debug'] ) && (string) $_GET['pera_debug'] === '1';
$debug_html = '';
if ( $debug_enabled ) {
  $qo = get_queried_object();
  $debug_data = array(
    'queried_taxonomy' => ( $qo instanceof WP_Term ) ? (string) $qo->taxonomy : '',
    'queried_term_id'  => ( $qo instanceof WP_Term ) ? (int) $qo->term_id : 0,
    'query_args'       => $args,
  );
  $debug_html = '<pre class="pera-debug">' . esc_html( print_r( $debug_data, true ) ) . '</pre>';
}

?>


<main id="primary" class="site-main pera-lean pera-v2-archive content-rail">

<?php
/* ======================================================
   SEARCH-AWARE ARCHIVE HEADING (SAFE)
   - No dependency on $property_query
   ====================================================== */

// Detect whether this is a filtered/search result
$is_filtered_search = function_exists( 'pera_property_archive_is_filtered_request' )
  ? pera_property_archive_is_filtered_request( $_GET )
  : false;
$is_clean_main_property_archive = function_exists( 'pera_property_archive_is_clean_main_archive' )
  ? pera_property_archive_is_clean_main_archive()
  : ( is_post_type_archive( 'property' ) && ! is_tax() && ! is_search() && ! is_paged() && empty( $_GET ) );
$listings_section_heading = $is_clean_main_property_archive
  ? pera_ml_ui( 'Explore available properties', 'theme.template.archive_property.explore_available_properties' )
  : pera_ml_ui( 'Available Properties', 'theme.template.archive_property.available_properties' );

// Build heading (no count here — count belongs in #results-count. change heading based on taxonomy pages and search)
if ( $is_filtered_search ) {
  $hero_title = pera_ml_ui( 'Here are your search results', 'theme.template.archive_property.search_results_title' );
  $hero_desc  = pera_ml_ui( 'Use the filters below to refine your results.', 'theme.template.archive_property.search_results_description' );
} elseif ( $is_clean_main_property_archive ) {
  $hero_title = $archive_title;
  $hero_desc  = $archive_intro_content;
} else {
  $hero_title = $archive_title_fallback;
  $hero_desc  = $archive_description_fallback;
}

$hero_desc_html = '';

if ( $is_clean_main_property_archive && trim( wp_strip_all_tags( (string) $archive_intro_content ) ) !== '' ) {
  $hero_desc_html = wpautop( wp_kses_post( $archive_intro_content ) );

  if ( class_exists( 'WP_HTML_Tag_Processor' ) ) {
    $hero_desc_processor = new WP_HTML_Tag_Processor( $hero_desc_html );

    while ( $hero_desc_processor->next_tag( 'p' ) ) {
      $hero_desc_processor->add_class( 'text-light' );
    }

    $hero_desc_html = $hero_desc_processor->get_updated_html();
  } else {
    $hero_desc_html = preg_replace_callback(
      '/<p(\s[^>]*)?>/i',
      static function ( array $matches ): string {
        $attributes = $matches[1] ?? '';

        if ( preg_match( "/\\sclass=([\"'])(.*?)\\1/i", $attributes, $class_matches ) ) {
          $classes = preg_split( '/\s+/', trim( $class_matches[2] ) );
          $classes = is_array( $classes ) ? $classes : array();

          if ( ! in_array( 'text-light', $classes, true ) ) {
            $classes[] = 'text-light';
          }

          $updated_class_attribute = ' class=' . $class_matches[1] . esc_attr( trim( implode( ' ', array_filter( $classes ) ) ) ) . $class_matches[1];
          $updated_attributes      = str_replace( $class_matches[0], $updated_class_attribute, $attributes );

          return '<p' . $updated_attributes . '>';
        }

        return '<p' . $attributes . ' class="text-light">';
      },
      $hero_desc_html
    );
  }
} elseif ( trim( wp_strip_all_tags( (string) $hero_desc ) ) !== '' ) {
  $hero_desc_html = '<p class="text-light">' . esc_html( wp_strip_all_tags( (string) $hero_desc ) ) . '</p>';
}

$qo = get_queried_object();


$related_taxonomy_groups = array();
$related_taxonomy_total  = 0;
$related_terms_flat      = array();
$term_description_html   = '';
$regional_guide_url      = '';
$district_archive_subtitle           = '';
$district_archive_body               = '';
$generic_archive_subtitle            = '';
$generic_archive_body                = '';
$property_type_landing_field = static function ( string $field ) use ( $qo ): string {
    if ( ! ( $qo instanceof WP_Term ) || 'property_type' !== $qo->taxonomy ) {
        return '';
    }

    $source = get_term_meta( $qo->term_id, $field, true );
    if ( ! is_string( $source ) || '' === trim( $source ) ) {
        return '';
    }

    return trim( function_exists( 'pera_ml_term_meta' ) ? (string) pera_ml_term_meta( $qo, 'meta:' . $field, $source ) : $source );
};

$listings_section_heading = $property_type_landing_field( 'archive_listings_heading' ) ?: $listings_section_heading;
$property_type_enquiry_heading = $property_type_landing_field( 'archive_cta_heading' );
$property_type_enquiry_text = $property_type_landing_field( 'archive_cta_text' );
$property_type_enquiry_label = $property_type_landing_field( 'archive_cta_button_label' );

if ( $qo instanceof WP_Term ) {
  $term_description_raw = function_exists( 'pera_ml_term' ) ? pera_ml_term( $qo, 'description' ) : term_description( $qo );

  if ( trim( wp_strip_all_tags( $term_description_raw ) ) !== '' ) {
    $term_description_html = wpautop( wp_kses_post( $term_description_raw ) );
  }

  if ( function_exists( 'get_field' ) ) {
    $regional_guide = get_field( 'regional_guide', $qo );

    if ( $regional_guide ) {
      $regional_guide_permalink = get_permalink( (int) $regional_guide );

      if ( is_string( $regional_guide_permalink ) && $regional_guide_permalink !== '' ) {
        $regional_guide_url = $regional_guide_permalink;
      }
    }

    if ( $qo->taxonomy === 'district' ) {
      $district_term_acf_key = 'district_' . (int) $qo->term_id;

      $district_archive_subtitle_source = (string) get_field( 'district_archive_subtitle', $district_term_acf_key );
      $district_archive_body_source     = (string) get_field( 'district_archive_body', $district_term_acf_key );
      $district_archive_subtitle = function_exists( 'pera_ml_term_meta' ) ? (string) pera_ml_term_meta( $qo, 'meta:district_archive_subtitle', $district_archive_subtitle_source ) : $district_archive_subtitle_source;
      $district_archive_body     = function_exists( 'pera_ml_term_meta' ) ? (string) pera_ml_term_meta( $qo, 'meta:district_archive_body', $district_archive_body_source ) : $district_archive_body_source;
    }
  }

  $generic_archive_subtitle_source = (string) get_term_meta( (int) $qo->term_id, 'archive_subtitle', true );
  $generic_archive_body_source     = (string) get_term_meta( (int) $qo->term_id, 'archive_body_content', true );
  $generic_archive_subtitle = function_exists( 'pera_ml_term_meta' ) ? (string) pera_ml_term_meta( $qo, 'meta:archive_subtitle', $generic_archive_subtitle_source ) : $generic_archive_subtitle_source;
  $generic_archive_body     = function_exists( 'pera_ml_term_meta' ) ? (string) pera_ml_term_meta( $qo, 'meta:archive_body_content', $generic_archive_body_source ) : $generic_archive_body_source;

  if ( $qo->taxonomy === 'district' && trim( $district_archive_body ) !== '' ) {
    $term_description_html = wpautop( wp_kses_post( $district_archive_body ) );
  } elseif ( trim( wp_strip_all_tags( $generic_archive_body ) ) !== '' ) {
    $term_description_html = wpautop( wp_kses_post( $generic_archive_body ) );
  }

}

if ( ( is_tax( array( 'district', 'region', 'property_tags' ) ) || ( $qo instanceof WP_Term && in_array( $qo->taxonomy, array( 'district', 'region', 'property_tags' ), true ) ) ) && ( $qo instanceof WP_Term ) ) {
  $normalize_related_terms = static function ( $raw, string $taxonomy ): array {
    if ( ! is_array( $raw ) ) {
      $raw = empty( $raw ) ? array() : array( $raw );
    }

    $terms = array();

    foreach ( $raw as $item ) {
      $term = null;

      if ( $item instanceof WP_Term ) {
        $term = $item;
      } elseif ( is_numeric( $item ) ) {
        $fetched = get_term( (int) $item, $taxonomy );
        if ( $fetched instanceof WP_Term && ! is_wp_error( $fetched ) ) {
          $term = $fetched;
        }
      }

      if ( ! ( $term instanceof WP_Term ) || is_wp_error( $term ) || $term->taxonomy !== $taxonomy ) {
        continue;
      }

      $terms[ $term->term_id ] = $term;
    }

    return array_values( $terms );
  };

  $acf_object_ref = $qo->taxonomy . '_' . $qo->term_id;

  $related_districts_raw = function_exists( 'get_field' ) ? get_field( 'related_districts', $acf_object_ref ) : array();
  $related_regions_raw   = function_exists( 'get_field' ) ? get_field( 'related_regions', $acf_object_ref ) : array();
  $related_tags_raw      = function_exists( 'get_field' ) ? get_field( 'related_tags', $acf_object_ref ) : array();

  $related_taxonomy_groups = array(
    'district' => array(
      'heading' => pera_ml_ui( 'Related districts', 'theme.template.archive_property.related_districts' ),
      'label'   => 'district',
      'terms'   => $normalize_related_terms( $related_districts_raw, 'district' ),
    ),
    'region' => array(
      'heading' => pera_ml_ui( 'Related regions', 'theme.template.archive_property.related_regions' ),
      'label'   => 'region',
      'terms'   => $normalize_related_terms( $related_regions_raw, 'region' ),
    ),
    'property_tags' => array(
      'heading' => pera_ml_ui( 'Related tags', 'theme.template.archive_property.related_tags' ),
      'label'   => 'tag',
      'terms'   => $normalize_related_terms( $related_tags_raw, 'property_tags' ),
    ),
  );

  foreach ( $related_taxonomy_groups as $group ) {
    $related_taxonomy_total += count( $group['terms'] );

    foreach ( $group['terms'] as $related_term ) {
      $related_terms_flat[] = array(
        'term'  => $related_term,
        'label' => $group['label'],
      );
    }
  }
}

if ( ! $is_filtered_search && ( $qo instanceof WP_Term ) && ! is_wp_error( $qo ) ) {
  $manual_heading = function_exists( 'pera_get_property_archive_term_manual_heading' )
    ? pera_get_property_archive_term_manual_heading( $qo )
    : '';

  if ( $manual_heading !== '' ) {
    $hero_title = $manual_heading;
  } elseif ( $qo->taxonomy === 'district' && function_exists( 'pera_get_district_archive_heading' ) ) {
    $hero_title = pera_get_district_archive_heading( $qo );
  } elseif ( $qo->taxonomy === 'region' && function_exists( 'pera_get_region_archive_heading' ) ) {
    $hero_title = pera_get_region_archive_heading( $qo );
  } elseif ( $qo->taxonomy === 'property_tags' ) {
    $property_tags_archive_h1 = (string) get_term_meta( $qo->term_id, 'archive_h1_title', true );
    $hero_title               = trim( $property_tags_archive_h1 ) !== '' && function_exists( 'pera_ml_term_meta' )
      ? pera_ml_term_meta( $qo, 'meta:archive_h1_title', $property_tags_archive_h1 )
      : ( trim( $property_tags_archive_h1 ) !== '' ? $property_tags_archive_h1 : ( function_exists( 'pera_ml_term' ) ? pera_ml_term( $qo, 'name' ) : $qo->name ) );
  } elseif ( $qo->taxonomy === 'property_type' && function_exists( 'pera_get_property_type_archive_heading' ) ) {
    $hero_title = pera_get_property_type_archive_heading( $qo );
  } else {
    $hero_title = ( function_exists( 'pera_ml_term' ) && $qo instanceof WP_Term ? pera_ml_term( $qo ) : $qo->name );
  }

  $term_excerpt = (string) get_term_meta( $qo->term_id, 'term_excerpt', true );

  if ( trim( wp_strip_all_tags( $term_excerpt ) ) !== '' && function_exists( 'pera_ml_term_meta' ) ) {
    $term_excerpt = (string) pera_ml_term_meta( $qo, 'meta:term_excerpt', $term_excerpt );
  }

  if ( trim( wp_strip_all_tags( $term_excerpt ) ) === '' ) {
    $term_excerpt = (string) get_term_meta( $qo->term_id, 'pera_term_excerpt', true );
    if ( trim( wp_strip_all_tags( $term_excerpt ) ) !== '' && function_exists( 'pera_ml_term_meta' ) ) {
      $term_excerpt = (string) pera_ml_term_meta( $qo, 'meta:pera_term_excerpt', $term_excerpt );
    }
  }

  if ( $qo->taxonomy === 'district' && trim( wp_strip_all_tags( $district_archive_subtitle ) ) !== '' ) {
    $hero_desc_html = '<p class="text-light">' . esc_html( trim( $district_archive_subtitle ) ) . '</p>';
  } elseif ( trim( wp_strip_all_tags( $generic_archive_subtitle ) ) !== '' ) {
    $hero_desc_html = '<p class="text-light">' . esc_html( trim( $generic_archive_subtitle ) ) . '</p>';
  } elseif ( trim( wp_strip_all_tags( $term_excerpt ) ) !== '' ) {
    $excerpt_html = wpautop( wp_kses_post( $term_excerpt ) );

    // Ensure paragraphs get text-light class
    $excerpt_html = str_replace('<p>', '<p class="text-light">', $excerpt_html);

    $hero_desc_html = $excerpt_html;
  } else {
    $term_desc_raw      = function_exists( 'pera_ml_term' ) ? pera_ml_term( $qo, 'description' ) : term_description( $qo->term_id, $qo->taxonomy );
    $term_desc_fallback = wp_trim_words( wp_strip_all_tags( (string) $term_desc_raw ), 35, '…' );

    if ( trim( $term_desc_fallback ) !== '' ) {
      $hero_desc_html = '<p class="text-light">' . esc_html( $term_desc_fallback ) . '</p>';
    } else {
      $hero_desc_html = '';
    }
  }
}


?>

    <!-- HERO -->
    <section class="hero hero--left hero--compact property-archive-hero">
          <?php
            // Taxonomy hero image (ACF term field). Expected: image array or ID.
            $term        = get_queried_object();
            $term_id     = ( isset($term->term_id) ) ? (int) $term->term_id : 0;
        
            // ACF term field key format: {taxonomy}_{term_id}
            $acf_ref     = ( $term_id && ! empty($term->taxonomy) ) ? ($term->taxonomy . '_' . $term_id) : '';
        
            $district_image = ( function_exists('get_field') && $acf_ref )
              ? get_field('district_image', $acf_ref)
              : null;
        
            // Support ACF returning array or ID
            $district_img_id = 0;
            if ( is_array($district_image) && ! empty($district_image['ID']) ) {
              $district_img_id = (int) $district_image['ID'];
            } elseif ( is_numeric($district_image) ) {
              $district_img_id = (int) $district_image;
            }
        
            // Optional fallback (use any attachment ID you like, or 0 for no image)
            $fallback_img_id = 55482;
            $hero_img_id     = $district_img_id ?: $fallback_img_id;
          ?>


        
          <?php if ( $hero_img_id ) : ?>
            <div class="hero__media" aria-hidden="true">
              <?php
                echo wp_get_attachment_image(
                  $hero_img_id,
                  'full',
                  false,
                  array(
                    'class'         => 'hero-media',
                    'loading'       => 'eager',
                    'decoding'      => 'async',
                    'fetchpriority' => 'high',
                  )
                );
              ?>
              <div class="hero-overlay" aria-hidden="true"></div>
            </div>
          <?php endif; ?>
        
          <div class="hero-content">
        
            <h1><?php echo esc_html( $hero_title ); ?></h1>
        
                <?php if ( $hero_desc_html !== '' ) : ?>
                  <?php echo $hero_desc_html; ?>
                <?php endif; ?>

        
          </div>
        </section>

    <!-- FILTER BAR + RESULTS WRAPPER -->
    <section class="section section-soft property-archive-intro-panel">
        <div class="container overlap-hero-archive">
            <?php
            $featured_guides = array();
            if ( is_tax( 'property_type' ) && ! is_paged() && function_exists( 'pera_get_category_featured_guide_post_ids' ) ) {
                $featured_guides = array_filter(
                    pera_get_category_featured_guide_post_ids( get_queried_object() ),
                    static function ( $post_id ) {
                        $guide = get_post( $post_id );
                        return $guide instanceof WP_Post && 'post' === $guide->post_type && '' === $guide->post_password;
                    }
                );
                $featured_guides = array_slice( $featured_guides, 0, 3 );
            }
            ?>
            <?php if ( $featured_guides ) : ?>
                <section class="content-panel-box" aria-labelledby="property-type-featured-guides">
                    <h2 id="property-type-featured-guides"><?php echo esc_html( $property_type_landing_field( 'featured_links_heading' ) ?: pera_ml_ui( 'Start with these guides', 'theme.template.archive.start_with_these_guides' ) ); ?></h2>
                    <?php $featured_guides_intro = $property_type_landing_field( 'featured_links_intro' ); ?>
                    <?php if ( '' !== $featured_guides_intro ) : ?>
                        <p class="lead"><?php echo esc_html( $featured_guides_intro ); ?></p>
                    <?php endif; ?>
                    <div class="cards-slider cards-slider--snap cards-slider--grid-lg archive-featured-guides">
                        <?php foreach ( $featured_guides as $guide_id ) : ?>
                            <?php
                            set_query_var( 'pera_featured_guide_card_args', array( 'post_id' => $guide_id, 'card_classes' => 'slider-card' ) );
                            get_template_part( 'parts/post-card-featured-guide' );
                            ?>
                        <?php endforeach; ?>
                        <?php set_query_var( 'pera_featured_guide_card_args', null ); ?>
                    </div>
                </section>
            <?php endif; ?>
            <div class="property-filters-wrapper">
                <header class="section-header">
                            <h2><?php echo esc_html( $listings_section_heading ); ?></h2>
                            <p><?php echo esc_html( pera_ml_ui( 'Use the filters below to refine by district, property type, bedrooms and budget.', 'theme.template.archive_property.use_the_filters_below_to_refine_by_district_property_type_bedrooms_and_b' ) ); ?></p>
                </header>

                <?php if ( $is_clean_main_property_archive ) : ?>
                  <p class="text-soft">
                    <?php echo esc_html( pera_ml_ui( 'Explore properties by district:', 'theme.template.archive_property.explore_districts' ) ); ?>
                    <?php
                      $priority_districts = array(
                        'besiktas' => 'Beşiktaş',
                        'sisli' => 'Şişli',
                        'kadikoy' => 'Kadıköy',
                        'zeytinburnu' => 'Zeytinburnu',
                        'uskudar' => 'Üsküdar',
                        'sariyer' => 'Sarıyer',
                      );
                      $district_links = array();
                      foreach ( $priority_districts as $slug => $name ) {
                        $district_url = home_url( '/district/istanbul/' . $slug . '/' );
                        $district_url = function_exists( 'pera_ml_url' ) ? pera_ml_url( $district_url ) : $district_url;
                        $district_links[] = '<a href="' . esc_url( $district_url ) . '">' . esc_html( $name ) . '</a>';
                      }
                      echo implode( ', ', $district_links );
                    ?>.
                  </p>
                <?php endif; ?>

                <div class="property-filters-toolbar">
                  <button
                    type="button"
                    id="filters-trigger"
                    class="btn btn--solid btn--black property-filters-trigger"
                    aria-haspopup="dialog"
                    aria-controls="property-filter-dialog"
                    aria-expanded="false"
                  >
                    <svg class="icon" aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" focusable="false">
                      <path d="M3 5h18l-7 8v5l-4 1v-6L3 5z" fill="currentColor"></path>
                    </svg>
                    <?php echo esc_html( pera_ml_ui( 'Filters', 'theme.template.archive_property.filters' ) ); ?>
                  </button>

                  <div class="property-sort" data-sort-menu>
                    <button
                      type="button"
                      class="btn btn--solid btn--black property-sort__trigger"
                      aria-haspopup="menu"
                      aria-expanded="false"
                      aria-controls="property-sort-menu"
                      data-sort-trigger
                    >
                      <svg class="icon" aria-hidden="true" width="18" height="18">
                        <use href="#icon-sort" xlink:href="#icon-sort"></use>
                      </svg>
                      <?php echo esc_html( pera_ml_ui( 'Sort', 'theme.template.archive_property.sort' ) ); ?>
                    </button>
                    <div class="property-sort__menu" id="property-sort-menu" role="menu" data-sort-dropdown hidden>
                      <button
                        type="button"
                        class="property-sort__option <?php echo $sort === 'date_desc' ? 'is-active' : ''; ?>"
                        role="menuitemradio"
                        aria-checked="<?php echo $sort === 'date_desc' ? 'true' : 'false'; ?>"
                        data-sort-option
                        data-sort="date_desc"
                      >
                        <?php echo esc_html( pera_ml_ui( 'Newest', 'theme.template.archive_property.newest' ) ); ?>
                      </button>
                      <button
                        type="button"
                        class="property-sort__option <?php echo $sort === 'date_asc' ? 'is-active' : ''; ?>"
                        role="menuitemradio"
                        aria-checked="<?php echo $sort === 'date_asc' ? 'true' : 'false'; ?>"
                        data-sort-option
                        data-sort="date_asc"
                      >
                        <?php echo esc_html( pera_ml_ui( 'Oldest', 'theme.template.archive_property.oldest' ) ); ?>
                      </button>
                      <button
                        type="button"
                        class="property-sort__option <?php echo $sort === 'price_asc' ? 'is-active' : ''; ?>"
                        role="menuitemradio"
                        aria-checked="<?php echo $sort === 'price_asc' ? 'true' : 'false'; ?>"
                        data-sort-option
                        data-sort="price_asc"
                      >
                        <?php echo esc_html( pera_ml_ui( 'Price ↑', 'theme.template.archive_property.price' ) ); ?>
                      </button>
                      <button
                        type="button"
                        class="property-sort__option <?php echo $sort === 'price_desc' ? 'is-active' : ''; ?>"
                        role="menuitemradio"
                        aria-checked="<?php echo $sort === 'price_desc' ? 'true' : 'false'; ?>"
                        data-sort-option
                        data-sort="price_desc"
                      >
                        <?php echo esc_html( pera_ml_ui( 'Price ↓', 'theme.template.archive_property.price_2' ) ); ?>
                      </button>
                    </div>
                  </div>

				  <label class="property-sold-toggle" for="hide-sold-input">
					<span class="property-sold-toggle__label"><?php echo esc_html( pera_ml_ui( 'Hide sold', 'theme.template.archive_property.hide_sold' ) ); ?></span>
					<input
					  class="property-sold-toggle__input"
					  type="checkbox"
					  id="hide-sold-input"
					  name="hide_sold"
					  value="1"
					  form="property-filter-form"
					  <?php checked( $hide_sold ); ?>
					>
					<span class="property-sold-toggle__track" aria-hidden="true"></span>
				  </label>

				  <?php if ( function_exists( 'pera_is_frontend_admin_equivalent' ) && pera_is_frontend_admin_equivalent() ) : ?>
					<form class="property-admin-search" id="property-admin-search-form" role="search">
					  <label class="screen-reader-text" for="property-admin-search-input">
						<?php echo esc_html( pera_ml_ui( 'Search properties by post ID or project name', 'theme.template.archive_property.admin_search_label' ) ); ?>
					  </label>
					  <input
						class="property-admin-search__input"
						type="search"
						id="property-admin-search-input"
						value="<?php echo esc_attr( $current_keyword ); ?>"
						placeholder="<?php echo esc_attr( pera_ml_ui( 'Post ID or project name', 'theme.template.archive_property.admin_search_placeholder' ) ); ?>"
						autocomplete="off"
					  >
					  <button class="property-admin-search__submit" type="submit">
						<svg class="icon" aria-hidden="true" width="18" height="18">
						  <use href="#icon-search" xlink:href="#icon-search"></use>
						</svg>
						<span class="screen-reader-text"><?php echo esc_html( pera_ml_ui( 'Search properties', 'theme.template.archive_property.admin_search_submit' ) ); ?></span>
					  </button>
					</form>
				  <?php endif; ?>
                </div>
                
                <div id="results-count" class="property-results-count pb-md">
    
                    <?php echo esc_html( $initial_count_text ); ?>
                  </div>
                <?php if ( $debug_enabled ) : ?>
                  <div id="pera-debug-output"><?php echo $debug_html; ?></div>
                <?php else : ?>
                  <div id="pera-debug-output"></div>
                <?php endif; ?>

                <div
                  class="property-filter-dialog"
                  id="property-filter-dialog"
                  role="dialog"
                  aria-modal="true"
                  aria-hidden="true"
                  aria-labelledby="property-filters-title"
                >
                  <div class="property-filter-dialog__overlay" data-filter-overlay></div>
                  <div class="property-filter-dialog__panel" role="document">
                    <div class="property-filter-dialog__content">
                      <div class="property-filter-dialog__header">
                        <h3 id="property-filters-title"><?php echo esc_html( pera_ml_ui( 'Filters', 'theme.template.archive_property.filters' ) ); ?></h3>
                        <button
                          type="button"
                          class="btn btn--ghost btn--black property-filter-dialog__close"
                          data-filter-close
                          aria-label="<?php echo esc_attr( pera_ml_ui( 'Close filters', 'theme.template.archive_property.aria_label.close_filters' ) ); ?>"
                        >
                          <svg class="icon" aria-hidden="true" width="16" height="16">
                            <use href="<?php echo esc_url( get_stylesheet_directory_uri() . '/logos-icons/icons.svg#icon-close' ); ?>"></use>
                          </svg>
                          <?php echo esc_html( pera_ml_ui( 'Close', 'theme.template.archive_property.close' ) ); ?>
                        </button>
                      </div>

                      <!-- ======================================
                           FILTER FORM (V2)
                           - Keep names consistent with your JS:
                             v2_beds[] checkboxes
                           ====================================== -->
                    <form id="property-filter-form" 
                          class="property-filters"
                          method="get"
                          action="<?php echo esc_url( $archive_base_url ); ?>"
                        >

                        <input
                          type="hidden"
                          name="archive_base"
                          value="<?php echo esc_attr( trailingslashit( wp_parse_url( $archive_base_url, PHP_URL_PATH ) ?: '/' ) ); ?>"
                        >
                        <input type="hidden" name="sort" id="sort-input" value="<?php echo esc_attr( $sort ); ?>">
                        <input type="hidden" name="district" id="district-csv" value="<?php echo esc_attr( implode( ',', $current_district ) ); ?>">
                        <input type="hidden" name="property_tags" id="property-tags-csv" value="<?php echo esc_attr( implode( ',', $current_tag ) ); ?>">
                        <?php if ( ! empty( $taxonomy_context ) ) : ?>
                          <?php $archive_tax = ( isset( $taxonomy_context['taxonomy'] ) && is_string( $taxonomy_context['taxonomy'] ) ) ? $taxonomy_context['taxonomy'] : ''; ?>
                          <input type="hidden" name="archive_taxonomy" value="<?php echo esc_attr( $archive_tax ); ?>">
                          <input type="hidden" name="archive_term_id" value="<?php echo esc_attr( (int) $taxonomy_context['term_id'] ); ?>">
                        <?php endif; ?>

                        <div class="property-filter-dialog__body">
                        <div class="filter-row">
                            <!-- PRICE RANGE (V2, based on v2_price_usd_min) -->
                            <div class="filter-group">
                              <div class="filter-group__label"><?php echo esc_html( pera_ml_ui( 'Price range', 'theme.template.archive_property.price_range' ) ); ?> <span id="price-currency-code" dir="ltr">(USD)</span></div>
                            
                              <div class="filter-price">
                                <div class="filter-price__slider">
                                  <input
                                    id="price-min-range"
                                    type="range"
                                    min="<?php echo esc_attr($global_min_price); ?>"
                                    max="<?php echo esc_attr($global_max_price); ?>"
                                    step="1000"
                                    value="<?php echo esc_attr($slider_min); ?>"
                                  >
                                  <input
                                    id="price-max-range"
                                    type="range"
                                    min="<?php echo esc_attr($global_min_price); ?>"
                                    max="<?php echo esc_attr($global_max_price); ?>"
                                    step="1000"
                                    value="<?php echo esc_attr($slider_max); ?>"
                                  >
                                </div>
                            
                                <input
                                  id="price-min-hidden"
                                  type="hidden"
                                  name="min_price"
                                  value="<?php echo esc_attr( $has_price_qs ? $slider_min : '' ); ?>"
                                >
                                
                                <input
                                  id="price-max-hidden"
                                  type="hidden"
                                  name="max_price"
                                  value="<?php echo esc_attr( $has_price_qs ? $slider_max : '' ); ?>"
                                >
            
                            
                                <div class="filter-price__summary">
                                  <span id="price-summary-text" dir="ltr">
                                    <?php
                                      $min_label = '$' . number_format( $slider_min, 0, '.', ',' );
                                      $max_label = '$' . number_format( $slider_max, 0, '.', ',' );
                                      echo esc_html("{$min_label} — {$max_label}");
                                    ?>
                                  </span>
                                </div>
                              </div>
                            </div>
            
                            
                            <!-- PROPERTY TYPE (pills, single-select) -->
                            <div class="filter-group">
                                <div class="filter-group__label"><?php echo esc_html( pera_ml_ui( 'Property type', 'theme.template.archive_property.property_type' ) ); ?></div>
                        
                                <div class="filter-pill-row" role="radiogroup" aria-label="<?php echo esc_attr( pera_ml_ui( 'Property type', 'theme.template.archive_property.aria_label.property_type' ) ); ?>">
                            <?php
                              $desired_types = array(
                                'apartments' => pera_ml_vocab( 'Apartment' ),
                                'villas'     => pera_ml_vocab( 'Villa' ),
                              );
                        
                              $all_active = empty( $current_type );
                            ?>
                        
                            <label class="pill pill--outline filter-pill <?php echo $all_active ? 'pill--active' : ''; ?>">
                              <input
                                type="radio"
                                name="property_type"
                                value=""
                                <?php checked( $all_active ); ?>
                              >
                              <span><?php echo esc_html( pera_ml_ui( 'All types', 'theme.template.archive_property.all_types' ) ); ?></span>
                            </label>
                        
                            <?php foreach ( $desired_types as $slug => $label ) :
                              $term = get_term_by( 'slug', $slug, 'property_type' );
                              if ( ! $term || is_wp_error( $term ) ) continue;
                        
                              $is_active = ( $current_type === $term->slug );
                            ?>
                              <label class="pill pill--outline filter-pill <?php echo $is_active ? 'pill--active' : ''; ?>">
                                <input
                                  type="radio"
                                  name="property_type"
                                  value="<?php echo esc_attr( $term->slug ); ?>"
                                  <?php checked( $is_active ); ?>
                                >
                                <span><?php echo esc_html( $label ); ?></span>
                              </label>
                            <?php endforeach; ?>
                          </div>
                            </div>

                             
                            <!-- Bedrooms (V2 driver) -->
                            <div class="filter-group">
                              <div class="filter-group__label"><?php echo esc_html( pera_ml_ui( 'Bedrooms', 'theme.template.archive_property.bedrooms' ) ); ?></div>
                            
                              <div class="filter-pill-row" role="radiogroup" aria-label="<?php echo esc_attr( pera_ml_ui( 'Bedrooms', 'theme.template.archive_property.aria_label.bedrooms' ) ); ?>">
                            
                                <?php
                                  $beds_options  = array(1,2,3,4,5,6);
                                  $selected_beds = isset($_GET['v2_beds']) ? sanitize_text_field( wp_unslash($_GET['v2_beds']) ) : '';
                                  $any_active    = ( $selected_beds === '' );
                                ?>
                        
                            
                                <?php foreach ( $beds_options as $b ) :
                                  $is_active = ( (string) $b === (string) $selected_beds );
                                ?>
                                  <label class="pill pill--outline filter-pill <?php echo $is_active ? 'pill--active' : ''; ?>">
                                    <input
                                      type="radio"
                                      name="v2_beds"
                                      value="<?php echo esc_attr( $b ); ?>"
                                      <?php checked( $is_active ); ?>
                                    >
                                    <span>
                                      <svg class="icon icon-bed" aria-hidden="true">
                                        <use href="<?php echo esc_url( get_stylesheet_directory_uri() . '/logos-icons/icons.svg#icon-bed' ); ?>"></use>
                                      </svg>
                                      <?php echo esc_html( $b ); ?>
                                    </span>
                                  </label>
                                <?php endforeach; ?>
                            
                              </div>
                            </div>

                        </div>

                    <!-- ===== SECOND ROW: COMPLETION + LOCATION + TAGS ===== -->
                    <div class="filter-row filter-row--stacked">
                        <div class="filter-group filter-group--full">
                            <div class="filter-group__label" id="completion-timeframe-label"><?php echo esc_html( pera_ml_ui( 'Completion timeframe', 'theme.template.archive_property.completion_timeframe' ) ); ?></div>
                            <div class="filter-pill-row" role="radiogroup" aria-labelledby="completion-timeframe-label">
                                <?php foreach ( $completion_timeframe_options as $timeframe_value => $timeframe_label ) :
                                    $is_active = $current_completion_timeframe === $timeframe_value;
                                ?>
                                    <label class="pill pill--outline filter-pill <?php echo $is_active ? 'pill--active' : ''; ?>">
                                        <input type="radio" name="completion_timeframe" value="<?php echo esc_attr( $timeframe_value ); ?>" <?php checked( $is_active ); ?>>
                                        <span><?php echo esc_html( $timeframe_label ); ?></span>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                        </div>

                        <!-- LOCATION (district pills) -->
                        <div class="filter-group filter-group--full">
                            <div class="filter-group__label"><?php echo esc_html( pera_ml_ui( 'Location', 'theme.template.archive_property.location' ) ); ?></div>

                            <div class="filter-pill-row">
                                <button
                                    type="button"
                                    class="pill pill--outline filter-pill filter-pill--all <?php echo empty( $current_district ) ? 'pill--active' : ''; ?>"
                                >
                                    <span><?php echo esc_html( pera_ml_ui( 'All locations', 'theme.template.archive_property.all_locations' ) ); ?></span>
                                </button>

                                <?php
                                $districts = get_terms( array(
                                    'taxonomy'   => 'district',
                                    'hide_empty' => true,
                                    'orderby'    => 'name',
                                ) );

                                if ( ! is_wp_error( $districts ) ) :
                                    $districts = array_filter(
                                        $districts,
                                        static function ( $district ) {
                                            return (int) $district->parent !== 0;
                                        }
                                    );
                                    foreach ( $districts as $district ) :
                                        $is_active = in_array( $district->slug, $current_district, true );
                                        ?>
                                        <label class="pill pill--outline filter-pill <?php echo $is_active ? 'pill--active' : ''; ?>">
                                            <input
                                                type="checkbox"
                                                data-tax-filter="district"
                                                value="<?php echo esc_attr( $district->slug ); ?>"
                                                <?php checked( $is_active ); ?>
                                            >
                                            <span><?php echo esc_html( ( function_exists( 'pera_ml_term' ) ? pera_ml_term( $district ) : $district->name ) ); ?> (<?php echo (int) $district->count; ?>)</span>
                                        </label>
                                    <?php endforeach;
                                endif;
                                ?>
                            </div>
                        </div>

                        <!-- TAGS (property_tags pills) -->
                        <div class="filter-group filter-group--full">
                            <div class="filter-group__label"><?php echo esc_html( pera_ml_ui( 'Tags', 'theme.template.archive_property.tags' ) ); ?></div>

                            <div class="filter-pill-row">
                                <button
                                    type="button"
                                    class="pill pill--outline filter-pill filter-pill--all <?php echo empty( $current_tag ) ? 'pill--active' : ''; ?>"
                                >
                                    <span><?php echo esc_html( pera_ml_ui( 'All tags', 'theme.template.archive_property.all_tags' ) ); ?></span>
                                </button>

                                <?php
                                $tags = get_terms( array(
                                    'taxonomy'   => 'property_tags',
                                    'hide_empty' => true,
                                    'orderby'    => 'name',
                                ) );

                                if ( ! is_wp_error( $tags ) ) :
                                    foreach ( $tags as $tag ) :
                                        $is_active = in_array( $tag->slug, $current_tag, true );
                                        $tag_label = function_exists( 'pera_get_term_short_label' )
                                            ? pera_get_term_short_label( $tag )
                                            : $tag->name;
                                        ?>
                                        <label class="pill pill--outline filter-pill <?php echo $is_active ? 'pill--active' : ''; ?>">
                                            <input
                                                type="checkbox"
                                                data-tax-filter="property_tags"
                                                value="<?php echo esc_attr( $tag->slug ); ?>"
                                                <?php checked( $is_active ); ?>
                                            >
                                            <span><?php echo esc_html( $tag_label ); ?> (<?php echo (int) $tag->count; ?>)</span>
                                        </label>
                                    <?php endforeach;
                                endif;
                                ?>
                            </div>
                        </div>

                    </div><!-- /.filter-row -->


                        </div><!-- /.property-filter-dialog__body -->

                        <!-- KEYWORD + ACTIONS -->
                        <div class="filter-row filter-row--footer">
    
                            <div class="filter-group filter-group--grow">
                                <div class="filter-group__label"><?php echo esc_html( pera_ml_ui( 'Keyword', 'theme.template.archive_property.keyword' ) ); ?></div>
                                <input
                                    id="filter-keyword"
                                    type="text"
                                    name="s"
                                    value="<?php echo esc_attr( $current_keyword ); ?>"
                                    placeholder="<?php echo esc_attr( pera_ml_ui( 'Search by title or description', 'theme.template.archive_property.placeholder.search_by_title_or_description' ) ); ?>"
                                >
                            </div>
                            <div class="form-actions">
                                <button type="submit" class="btn btn-primary"><?php echo esc_html( pera_ml_ui( 'Apply', 'theme.template.archive_property.apply' ) ); ?></button>
                                <button
                                  type="button"
                                  id="filter-reset-btn"
                                  class="btn btn--solid btn--black"
                                >
                                  <?php echo esc_html( pera_ml_ui( 'Reset', 'theme.template.archive_property.reset' ) ); ?>
                                </button>

                            
                            </div>
                        
                        </div>
                        
                        
                        
                  </form>
                  </div>
                  </div>
                </div>

                <noscript>
                  <style>
                    .property-filter-dialog{display:block !important;position:static !important;}
                    .property-filter-dialog__overlay{display:none !important;}
                    .property-filter-dialog__panel{position:static !important;max-width:none !important;box-shadow:none !important;}
                  </style>
                </noscript>
            


            






<!-- Results Grid (SSR baseline; AJAX will replace/append) -->
<div id="property-grid" class="cards-grid">
  <?php
  pera_render_property_archive_results(
    $property_query,
    $paged,
    array(
      'variant'             => 'archive',
      'allow_draft_preview' => in_array( 'draft', (array) $args['post_status'], true ),
    ),
    'theme.template.archive_property.no_properties_found'
  );
  ?>
</div>

<?php wp_reset_postdata(); ?>

<?php
// ------------------------------------------------------------
// Pagination: preserve active filters in querystring
// NOTE: add_args supports arrays for district/property_tags (will become district[0]=...)
// That is acceptable, but if you want district[]=slug you need a custom base builder.
// For now, this is correct + stable.
// ------------------------------------------------------------

$add_args = array();

if ( ! empty( $current_district ) ) {
  $add_args['district'] = $current_district;
}
if ( ! empty( $current_tag ) ) {
  $add_args['property_tags'] = $current_tag;
}
if ( $current_type !== '' ) {
  $add_args['property_type'] = $current_type;
}
if ( $selected_beds !== '' ) {
  $add_args['v2_beds'] = $selected_beds;
}
if ( $has_price_qs ) {
  if ( $qs_min > 0 ) $add_args['min_price'] = $qs_min;
  if ( $qs_max > 0 ) $add_args['max_price'] = $qs_max;
}
if ( $current_keyword !== '' ) {
  $add_args['s'] = $current_keyword;
}
if ( $hide_sold ) {
  $add_args['hide_sold'] = '1';
}
if ( 'any' !== $current_completion_timeframe ) {
  $add_args['completion_timeframe'] = $current_completion_timeframe;
}

// Sort (keep it in pagination so next/prev keep the same ordering)
if ( ! empty( $sort ) && $sort !== 'date_desc' ) {
  $add_args['sort'] = $sort;
}

$total_pages = pera_property_archive_total_pages( (int) $property_query->found_posts );
$load_more_done_label = pera_ml_ui( 'That’s it for now, folks.', 'theme.template.archive_property.load_more_complete' );
$pagination_html = function_exists( 'pera_render_property_pagination' )
  ? pera_render_property_pagination( $property_query, (int) $paged, $add_args )
  : '';

?>

<div class="flex-center mt-sm mb-sm">
  <nav
    class="property-pagination <?php echo $pagination_html !== '' ? '' : 'is-hidden'; ?>"
    aria-label="<?php echo esc_attr( pera_ml_ui( 'Property results pages', 'theme.template.archive_property.aria_label.property_results_pages' ) ); ?>"
  >
    <?php if ( $pagination_html !== '' ) : ?>
      <?php echo $pagination_html; ?>
    <?php endif; ?>
  </nav>

    <?php if ( $total_pages > 1 && $paged < $total_pages ) : ?>
      <div class="property-load-more-wrap text-center">
        <button
          type="button"
          class="btn btn--solid btn--green"
          id="load-more-btn"
          data-next-page="<?php echo esc_attr( $paged + 1 ); ?>"
        >
          <?php echo esc_html( pera_ml_ui( 'Load more', 'theme.template.archive_property.load_more' ) ); ?>
        </button>
      </div>
    <?php elseif ( $total_pages <= 1 ) : ?>
      <div class="property-load-more-wrap text-center">
        <button
          type="button"
          class="btn btn--solid btn--green"
          id="load-more-btn"
          data-next-page="2"
          disabled
          aria-disabled="true"
        >
          <?php echo esc_html( $load_more_done_label ); ?>
        </button>
      </div>
    <?php else : ?>
      <!-- Keep button available for JS if you prefer -->
      <div class="property-load-more-wrap text-center">
        <button
          type="button"
          class="btn btn--solid btn--green is-hidden"
          id="load-more-btn"
          data-next-page="2"
        >
          <?php echo esc_html( pera_ml_ui( 'Load more', 'theme.template.archive_property.load_more' ) ); ?>
        </button>
      </div>
    <?php endif; ?>

</div>

<?php if ( $term_description_html !== '' ) : ?>
  <section class="section">
    <div class="entry-content">
      <?php echo $term_description_html; ?>
    </div>
    <?php if ( $regional_guide_url !== '' ) : ?>
      <div class="taxonomy-intro__actions">
        <a class="btn btn--solid btn--green" href="<?php echo esc_url( $regional_guide_url ); ?>">
          <?php echo esc_html( sprintf( pera_ml_ui( 'Read %s area guide', 'theme.template.archive_property.read_area_guide' ), ( function_exists( 'pera_ml_term' ) && $qo instanceof WP_Term ? pera_ml_term( $qo ) : $qo->name ) ) ); ?>
        </a>
      </div>
    <?php endif; ?>
  </section>
<?php endif; ?>

<?php if ( function_exists( 'pera_should_render_property_taxonomy_archive_cta' ) && pera_should_render_property_taxonomy_archive_cta( $qo ) ) : ?>
  <?php
    $taxonomy_archive_cta_heading          = function_exists( 'pera_get_property_taxonomy_archive_cta_heading' ) ? pera_get_property_taxonomy_archive_cta_heading( $qo ) : '';
    $taxonomy_archive_cta_text             = function_exists( 'pera_get_property_taxonomy_archive_cta_text' ) ? pera_get_property_taxonomy_archive_cta_text( $qo ) : '';
    $taxonomy_archive_cta_contact_url      = function_exists( 'pera_ml_url' ) ? pera_ml_url( home_url( '/contact-us/' ) ) : home_url( '/contact-us/' );
    $taxonomy_archive_cta_all_property_url = get_post_type_archive_link( 'property' );

    if ( ! $taxonomy_archive_cta_all_property_url ) {
      $taxonomy_archive_cta_all_property_url = function_exists( 'pera_ml_url' ) ? pera_ml_url( home_url( '/property/' ) ) : home_url( '/property/' );
    }
  ?>
  <?php if ( $taxonomy_archive_cta_heading !== '' || $taxonomy_archive_cta_text !== '' ) : ?>
    <section class="archive-cta section section-soft">
      <div class="container">
        <?php if ( $taxonomy_archive_cta_heading !== '' ) : ?>
          <div class="section-header">
            <h2><?php echo esc_html( $taxonomy_archive_cta_heading ); ?></h2>
          </div>
        <?php endif; ?>

        <?php if ( $taxonomy_archive_cta_text !== '' ) : ?>
          <div class="entry-content">
            <p><?php echo esc_html( $taxonomy_archive_cta_text ); ?></p>
          </div>
        <?php endif; ?>

        <div class="article-cta-actions">
          <a class="btn btn--solid btn--green" href="<?php echo esc_url( $taxonomy_archive_cta_contact_url ); ?>">
            <?php echo esc_html( pera_ml_ui( 'Speak to Pera Property', 'theme.template.archive_property.speak_to_pera_property' ) ); ?>
          </a>
          <a class="btn btn--ghost btn--green" href="<?php echo esc_url( $taxonomy_archive_cta_all_property_url ); ?>">
            <?php echo esc_html( pera_ml_ui( 'View all Istanbul property', 'theme.template.archive_property.view_all_istanbul_property' ) ); ?>
          </a>
          <a class="btn btn--solid btn--blue" href="<?php echo esc_url( function_exists( 'pera_ml_url' ) ? pera_ml_url( home_url( '/book-a-consultancy/' ) ) : home_url( '/book-a-consultancy/' ) ); ?>">
            <?php echo esc_html( pera_ml_ui( 'Book a Consultancy', 'theme.template.archive_property.book_a_consultancy' ) ); ?>
        </a>
        </div>
      </div>
    </section>
  <?php endif; ?>
<?php endif; ?>

<?php
$property_archive_faq_items = ( function_exists( 'pera_property_archive_is_indexable_faq_context' ) && pera_property_archive_is_indexable_faq_context() && function_exists( 'pera_get_property_archive_faq_items' ) )
  ? pera_get_property_archive_faq_items()
  : array();
?>

<?php if ( $related_taxonomy_total > 0 ) : ?>
  <?php
    $is_single_row_related = ( $related_taxonomy_total > 0 && $related_taxonomy_total <= 4 );
  ?>
  <section class="related-taxonomy section <?php echo $is_single_row_related ? 'related-taxonomy--single-row' : ''; ?>">
    <div class="section-header">
      <h2><?php echo esc_html( pera_ml_ui( 'Related areas', 'theme.template.archive_property.related_areas' ) ); ?></h2>
    </div>

    <?php if ( $is_single_row_related ) : ?>
      <div class="related-taxonomy__group pb-md">
        <div class="cards-grid" style="--related-taxonomy-cols: <?php echo esc_attr( (string) $related_taxonomy_total ); ?>;">
          <?php foreach ( $related_terms_flat as $related_item ) : ?>
            <?php
              set_query_var( 'pera_related_taxonomy_card_args', array(
                'term'              => $related_item['term'],
                'context_tax_label' => $related_item['label'],
              ) );
              get_template_part( 'parts/related-taxonomy-card' );
            ?>
          <?php endforeach; ?>
          <?php set_query_var( 'pera_related_taxonomy_card_args', null ); ?>
        </div>
      </div>
    <?php else : ?>
      <?php foreach ( $related_taxonomy_groups as $taxonomy_group ) : ?>
        <?php if ( empty( $taxonomy_group['terms'] ) ) continue; ?>
        <div class="related-taxonomy__group pb-md">
          <h3 class="filter-group__label"><?php echo esc_html( $taxonomy_group['heading'] ); ?></h3>
          <div class="cards-grid">
            <?php foreach ( $taxonomy_group['terms'] as $related_term ) : ?>
              <?php
                set_query_var( 'pera_related_taxonomy_card_args', array(
                  'term'              => $related_term,
                  'context_tax_label' => $taxonomy_group['label'],
                ) );
                get_template_part( 'parts/related-taxonomy-card' );
              ?>
            <?php endforeach; ?>
            <?php set_query_var( 'pera_related_taxonomy_card_args', null ); ?>
          </div>
        </div>
      <?php endforeach; ?>
    <?php endif; ?>
  </section>
<?php endif; ?>



            
                
      </div>
  </div>
</section>

<?php if ( $is_clean_main_property_archive ) : ?>
  <?php
    $archive_bottom_content      = (string) $property_archive_get_field( 'archive_bottom_content' );
    $archive_cta_heading         = (string) $property_archive_get_field( 'archive_cta_heading' );
    $archive_cta_text            = (string) $property_archive_get_field( 'archive_cta_text' );
    $archive_cta_heading = $archive_cta_heading !== ''
      ? $archive_cta_heading
      : pera_ml_ui( 'Get your Istanbul property shortlist', 'theme.template.archive_property.shortlist_heading' );
    $archive_cta_text = $archive_cta_text !== ''
      ? $archive_cta_text
      : pera_ml_ui( 'Tell us your budget, preferred districts, bedroom needs and buying timeframe. We will prepare a tailored shortlist for you to review and help arrange viewings of the homes that suit your plans.', 'theme.template.archive_property.shortlist_text' );
    $archive_whatsapp_message    = (string) $property_archive_get_field( 'archive_whatsapp_message' );
    $archive_whatsapp_message    = $archive_whatsapp_message !== ''
      ? $archive_whatsapp_message
      : pera_ml_ui( 'Hello Pera Property, I am interested in property for sale in Istanbul. My budget, preferred area and requirements are as follows:', 'theme.template.archive_property.whatsapp_fallback_message' );
    $archive_whatsapp_url = pera_get_whatsapp_url( $archive_whatsapp_message );
  ?>
  <section class="archive-seo-content section section-soft">
    <div class="container">
      <?php if ( $archive_bottom_content !== '' ) : ?>
        <?php echo wp_kses_post( wpautop( $archive_bottom_content ) ); ?>
      <?php else : ?>
      <div class="section-header">
        <h2><?php echo esc_html( pera_ml_ui( 'Choosing where to buy in Istanbul', 'theme.template.archive_property.choosing_where_to_buy' ) ); ?></h2>
      </div>
      <p class="text-soft"><?php echo esc_html( pera_ml_ui( 'Start with your daily needs: commute, schools, transport and access to the waterfront. Compare central European-side locations such as Beşiktaş and Şişli with Kadıköy and Üsküdar on the Asian side. Zeytinburnu offers options along the Marmara coast, while Sarıyer includes Bosphorus neighbourhoods and greener residential areas. Building quality, amenities and prices vary within each district, so compare individual homes as well as locations.', 'theme.template.archive_property.compare_locations' ) ); ?></p>
      <p class="text-soft"><?php echo esc_html( pera_ml_ui( 'Before making an offer, review title deed status, building documentation, ongoing fees and the full purchase budget with qualified advisers. For an investment, compare realistic net rental income and resale prospects rather than relying on advertised returns. A shortlist of suitable homes makes it easier to compare these details and arrange viewings.', 'theme.template.archive_property.before_making_an_offer' ) ); ?></p>
      <?php endif; ?>
    </div>
  </section>

  <?php if ( $archive_cta_heading !== '' || $archive_cta_text !== '' ) : ?>
    <section class="archive-cta section section-soft">
      <div class="container">
        <?php if ( $archive_cta_heading !== '' ) : ?>
          <div class="section-header">
            <h2><?php echo esc_html( $archive_cta_heading ); ?></h2>
          </div>
        <?php endif; ?>

        <?php if ( $archive_cta_text !== '' ) : ?>
          <div class="entry-content">
            <?php echo wp_kses_post( wpautop( $archive_cta_text ) ); ?>
          </div>
        <?php endif; ?>

        <div class="btn-group">
          <a class="btn btn--solid btn--green" href="<?php echo esc_url( $archive_whatsapp_url ); ?>" target="_blank" rel="noopener noreferrer">
            <?php echo esc_html( pera_ml_ui( 'Request my shortlist', 'theme.template.archive_property.request_my_shortlist' ) ); ?>
          </a>
          <a class="btn btn--ghost btn--blue" href="<?php echo esc_url( function_exists( 'pera_ml_url' ) ? pera_ml_url( home_url( '/book-a-consultancy/' ) ) : home_url( '/book-a-consultancy/' ) ); ?>">
              <?php echo esc_html( pera_ml_ui( 'Book a Consultancy', 'theme.template.archive_property.book_a_consultancy' ) ); ?>
          </a>
        </div>
      </div>
    </section>
  <?php endif; ?>

<?php endif; ?>

<?php if ( ! empty( $property_archive_faq_items ) && function_exists( 'pera_render_faq_html' ) ) : ?>
  <section class="archive-faq section">
    <div class="container">
      <?php
        $property_archive_faq_heading = $is_clean_main_property_archive
          ? pera_ml_ui( 'Frequently Asked Questions About Property in Istanbul', 'theme.template.archive_property.faq_heading' )
          : ( function_exists( 'pera_get_property_archive_faq_heading' )
              ? pera_get_property_archive_faq_heading()
              : pera_ml_ui( 'Frequently Asked Questions About Property in Istanbul', 'theme.template.archive_property.faq_heading' ) );
        pera_render_faq_html( $property_archive_faq_items, $property_archive_faq_heading );
      ?>
    </div>
  </section>
<?php endif; ?>

<?php if ( ! $is_filtered_search && ! is_paged() && ( $property_type_enquiry_heading !== '' || $property_type_enquiry_text !== '' || $property_type_enquiry_label !== '' ) ) : ?>
  <?php
  $consultancy_url = home_url( '/book-a-consultancy/' );
  $consultancy_url = function_exists( 'pera_ml_url' ) ? pera_ml_url( $consultancy_url ) : $consultancy_url;
  ?>
  <section class="archive-cta section section-soft">
    <div class="container">
      <?php if ( $property_type_enquiry_heading !== '' ) : ?>
        <div class="section-header"><h2><?php echo esc_html( $property_type_enquiry_heading ); ?></h2></div>
      <?php endif; ?>
      <?php if ( $property_type_enquiry_text !== '' ) : ?>
        <div class="entry-content"><?php echo wp_kses_post( wpautop( $property_type_enquiry_text ) ); ?></div>
      <?php endif; ?>
      <div class="article-cta-actions">
        <a class="btn btn--solid btn--green" href="<?php echo esc_url( $consultancy_url ); ?>">
          <?php echo esc_html( $property_type_enquiry_label ?: pera_ml_ui( 'Book a Consultancy', 'theme.template.archive_property.book_a_consultancy' ) ); ?>
        </a>
      </div>
    </div>
  </section>
<?php endif; ?>

</main>

<script>
(function () {
  const form        = document.getElementById('property-filter-form');
  const grid        = document.getElementById('property-grid');
  const countEl     = document.getElementById('results-count');
  const loadMoreBtn = document.getElementById('load-more-btn');
  const resetBtn    = document.getElementById('filter-reset-btn');
  let paginationNav = document.querySelector('.property-pagination');
  const dialog = document.getElementById('property-filter-dialog');
  const dialogTrigger = document.getElementById('filters-trigger');
  const dialogOverlay = dialog ? dialog.querySelector('[data-filter-overlay]') : null;
  const dialogClose = dialog ? dialog.querySelector('[data-filter-close]') : null;
  let closeDialog = null;

  // Price slider bits
  const priceMinRange  = document.getElementById('price-min-range');
  const priceMaxRange  = document.getElementById('price-max-range');
  const priceMinHidden = document.getElementById('price-min-hidden');
  const priceMaxHidden = document.getElementById('price-max-hidden');
  const priceSummary   = document.getElementById('price-summary-text');
  const priceCurrencyCode = document.getElementById('price-currency-code');
  const districtCsvInput = document.getElementById('district-csv');
  const propertyTagsCsvInput = document.getElementById('property-tags-csv');
	const hideSoldInput = document.getElementById('hide-sold-input');
  const keywordInput = form ? form.querySelector('input[name="s"]') : null;
  const completionTimeframeInputs = form ? Array.from(form.querySelectorAll('input[name="completion_timeframe"]')) : [];
  function getCompletionTimeframe() {
    const selected = completionTimeframeInputs.find(input => input.checked);
    return selected ? selected.value : 'any';
  }
  function setCompletionTimeframe(value) {
    const next = completionTimeframeInputs.some(input => input.value === value) ? value : 'any';
    completionTimeframeInputs.forEach(input => {
      input.checked = input.value === next;
      const pill = input.closest('.filter-pill');
      if (pill) pill.classList.toggle('pill--active', input.checked);
    });
  }
  const adminSearchForm = document.getElementById('property-admin-search-form');
  const adminSearchInput = document.getElementById('property-admin-search-input');
  const draftSearchNonce = <?php echo wp_json_encode( pera_property_archive_can_search_drafts() ? wp_create_nonce( 'pera_property_draft_search' ) : '' ); ?>;

  // Sort bits (Step 6)
  const sortInput  = document.getElementById('sort-input');         // hidden input name="sort"
  const sortMenu   = document.querySelector('[data-sort-menu]');
  const sortTrigger = sortMenu ? sortMenu.querySelector('[data-sort-trigger]') : null;
  const sortDropdown = sortMenu ? sortMenu.querySelector('[data-sort-dropdown]') : null;
  const sortOptions = sortMenu ? Array.from(sortMenu.querySelectorAll('[data-sort-option]')) : [];
  const LOAD_MORE_DONE_LABEL = <?php echo wp_json_encode( $load_more_done_label ); ?>;

  // Global bounds from PHP
  const GLOBAL_MIN_PRICE = <?php echo (int) $global_min_price; ?>;
  const GLOBAL_MAX_PRICE = <?php echo (int) $global_max_price; ?>;

  // If URL had min_price/max_price initially
  const HAS_PRICE_QS = <?php echo $has_price_qs ? 'true' : 'false'; ?>;

    if (dialog && dialogTrigger) {
    document.documentElement.classList.add('filters-enhanced');

    const focusableSelector = 'a[href], button:not([disabled]), input, select, textarea, [tabindex]:not([tabindex="-1"])';
    const dialogPanel = dialog.querySelector('.property-filter-dialog__panel');
    const mobileBreakpoint = window.matchMedia('(max-width: 1199px)');

    const getLiveHeaderHeight = () => {
      if (!mobileBreakpoint.matches) return 0;

      const header = document.querySelector('#site-header')
        || document.querySelector('header.site-header')
        || document.querySelector('.site-header');

      if (!header) return 0;

      const rect = header.getBoundingClientRect();
      const style = window.getComputedStyle(header);
      const isVisible = style.display !== 'none' && style.visibility !== 'hidden';

      if (!isVisible) return 0;

      return Math.max(0, Math.round(rect.height || header.offsetHeight || 0));
    };

    const setDrawerHeaderOffset = () => {
      if (!dialogPanel) return;
      const offset = getLiveHeaderHeight();
      dialogPanel.style.setProperty('--filters-header-offset', `${offset}px`);
    };

    setDrawerHeaderOffset();
    window.addEventListener('resize', setDrawerHeaderOffset, { passive: true });
    window.addEventListener('orientationchange', setDrawerHeaderOffset, { passive: true });

    let lastFocused = null;
    let previousBodyOverflow = '';

    const openDialog = () => {
      setDrawerHeaderOffset();
      lastFocused = document.activeElement;
      dialog.classList.add('is-open');
      dialog.setAttribute('aria-hidden', 'false');
      dialogTrigger.setAttribute('aria-expanded', 'true');
      document.body.classList.add('has-open-dialog');
      previousBodyOverflow = document.body.style.overflow;
      document.body.style.overflow = 'hidden';

      const focusTarget = dialog.querySelector('[data-filter-close]') || dialog.querySelector(focusableSelector);
      if (focusTarget) {
        focusTarget.focus();
      }
    };
      
    closeDialog = () => {
      dialog.classList.remove('is-open');
      dialog.setAttribute('aria-hidden', 'true');
      dialogTrigger.setAttribute('aria-expanded', 'false');
      document.body.classList.remove('has-open-dialog');
      document.body.style.overflow = previousBodyOverflow;

      if (lastFocused && typeof lastFocused.focus === 'function') {
        lastFocused.focus();
      }
    };

    dialogTrigger.addEventListener('click', openDialog);
    if (dialogClose) dialogClose.addEventListener('click', closeDialog);
    if (dialogOverlay) dialogOverlay.addEventListener('click', closeDialog);

    document.addEventListener('keydown', (event) => {
      if (!dialog.classList.contains('is-open')) return;
      if (event.key === 'Escape') {
        event.preventDefault();
        closeDialog();
      }
    });
  }

  if (!form || !grid) return;

  const ajaxUrl = "<?php echo esc_js( admin_url('admin-ajax.php') ); ?>";
  const peraMlLanguage = "<?php echo esc_js( function_exists( 'pera_ml_current_language' ) ? pera_ml_current_language() : 'en' ); ?>";
  const peraMlNonce = "<?php echo esc_js( wp_create_nonce( 'pera_ml_property_filter' ) ); ?>";
  const debugParam = new URLSearchParams(window.location.search).get('pera_debug');

  let activeController = null;
  let sliderDebounceT  = null;

  // Default sort (must match PHP allowed sorts)
  const DEFAULT_SORT = 'date_desc';

  // “Price filter active” only after touch, or URL already had it
  let priceTouched = HAS_PRICE_QS;
  let canonicalMinUsd = priceTouched ? parseInt(priceMinHidden.value, 10) : null;
  let canonicalMaxUsd = priceTouched ? parseInt(priceMaxHidden.value, 10) : null;

  function setLoading(on, append) {
    if (loadMoreBtn) loadMoreBtn.disabled = !!on;
    if (on && !append) {
      grid.innerHTML = '<p class="text-soft">' + <?php echo wp_json_encode( pera_ml_ui( 'Loading…', 'theme.template.archive_property.loading' ) ); ?> + '</p>';
    }
  }

  function setLoadMoreDoneState() {
    if (!loadMoreBtn) return;
    loadMoreBtn.textContent = LOAD_MORE_DONE_LABEL;
    loadMoreBtn.disabled = true;
    loadMoreBtn.setAttribute('aria-disabled', 'true');
    loadMoreBtn.classList.remove('is-hidden');
  }

  function setLoadMoreDefaultState() {
    if (!loadMoreBtn) return;
    loadMoreBtn.textContent = <?php echo wp_json_encode( pera_ml_ui( 'Load more', 'theme.template.archive_property.load_more' ) ); ?>;
    loadMoreBtn.disabled = false;
    loadMoreBtn.removeAttribute('aria-disabled');
  }

  function currencyApi() {
    const api = window.PeraCurrency;
    return api && typeof api.selected === 'function' &&
      typeof api.convertInputFromUsd === 'function' &&
      typeof api.convertInputToUsd === 'function' &&
      typeof api.supported === 'function' ? api : null;
  }

  function westernInteger(n) {
    return String(Math.round(Number(n) || 0)).replace(/\B(?=(\d{3})+(?!\d))/g, ',');
  }

  // ---------------------------
  // Read current form state
  // ---------------------------
  function getSelectedV2Bed() {
    const el = form.querySelector('input[name="v2_beds"]:checked');
    return el ? String(el.value || '').trim() : '';
  }

  function getSelectedPropertyType() {
    const el = form.querySelector('input[name="property_type"]:checked');
    return el ? String(el.value || '').trim() : '';
  }

  function getSortValue() {
    // Prefer hidden input if present, else fallback
    const v = sortInput ? String(sortInput.value || '').trim() : '';
    return v || DEFAULT_SORT;
  }

  function getCheckedTaxSlugs(taxonomy) {
    return Array.from(form.querySelectorAll('input[type="checkbox"][data-tax-filter="' + taxonomy + '"]:checked'))
      .map(el => String(el.value || '').trim())
      .filter(Boolean);
  }

  function syncTaxCsvInputs() {
    if (districtCsvInput) {
      districtCsvInput.value = getCheckedTaxSlugs('district').join(',');
    }
    if (propertyTagsCsvInput) {
      propertyTagsCsvInput.value = getCheckedTaxSlugs('property_tags').join(',');
    }
  }

  // ---------------------------
  // PRICE UI SYNC
  // ---------------------------
  function normalizeDisplayPrice(value, boundMin, boundMax) {
    const step = 1000;
    const attainableMax = boundMin + Math.floor(Math.max(0, boundMax - boundMin) / step) * step;
    const clamped = Math.max(boundMin, Math.min(attainableMax, value));
    return boundMin + Math.round((clamped - boundMin) / step) * step;
  }

  function renderPriceUi() {
    if (!priceMinRange || !priceMaxRange || !priceMinHidden || !priceMaxHidden) return;
    const api = currencyApi();
    const code = api ? api.selected() : 'USD';
    const minUsd = canonicalMinUsd === null ? GLOBAL_MIN_PRICE : canonicalMinUsd;
    const maxUsd = canonicalMaxUsd === null ? GLOBAL_MAX_PRICE : canonicalMaxUsd;
    const convertedBoundMin = api ? api.convertInputFromUsd(GLOBAL_MIN_PRICE, code) : null;
    const displayBoundMin = convertedBoundMin ? convertedBoundMin.amount : GLOBAL_MIN_PRICE;
    const displayBoundMax = api ? api.convertInputFromUsd(GLOBAL_MAX_PRICE, code).amount : GLOBAL_MAX_PRICE;
    const convertedDisplayMin = api ? api.convertInputFromUsd(minUsd, code).amount : minUsd;
    const convertedDisplayMax = api ? api.convertInputFromUsd(maxUsd, code).amount : maxUsd;
    const displayMax = normalizeDisplayPrice(convertedDisplayMax, displayBoundMin, displayBoundMax);
    const displayMin = Math.min(displayMax, normalizeDisplayPrice(convertedDisplayMin, displayBoundMin, displayBoundMax));

    priceMinRange.min = String(displayBoundMin);
    priceMinRange.max = String(displayBoundMax);
    priceMaxRange.min = String(displayBoundMin);
    priceMaxRange.max = String(displayBoundMax);
    // Keep mouse, touch, and keyboard changes on attainable values in the display currency.
    priceMinRange.step = priceMaxRange.step = '1000';
    priceMinRange.value = String(displayMin);
    priceMaxRange.value = String(displayMax);
    const displaySpan = displayBoundMax - displayBoundMin;
    const fillLeft = displaySpan > 0 ? ((displayMin - displayBoundMin) / displaySpan) * 100 : 0;
    const fillRight = displaySpan > 0 ? ((displayMax - displayBoundMin) / displaySpan) * 100 : 100;
    const priceSlider = priceMinRange.closest('.filter-price__slider');
    if (priceSlider) {
      priceSlider.style.setProperty('--fill-left', fillLeft + '%');
      priceSlider.style.setProperty('--fill-right', fillRight + '%');
      priceSlider.classList.add('fill-active');
    }
    priceMinHidden.value = priceTouched && canonicalMinUsd !== null ? String(canonicalMinUsd) : '';
    priceMaxHidden.value = priceTouched && canonicalMaxUsd !== null ? String(canonicalMaxUsd) : '';
    const displayCurrency = convertedBoundMin ? convertedBoundMin.currency : 'USD';
    const symbol = api ? api.supported()[displayCurrency].symbol : '$';
    if (priceCurrencyCode) priceCurrencyCode.textContent = '(' + displayCurrency + ')';
    if (priceSummary) priceSummary.textContent = symbol + westernInteger(displayMin) + ' — ' + symbol + westernInteger(displayMax);
  }

  function updateCanonicalPriceFromDisplay() {
    const api = currencyApi();
    let displayMin = parseInt(priceMinRange.value, 10);
    let displayMax = parseInt(priceMaxRange.value, 10);
    if (displayMin > displayMax) displayMin = displayMax;
    let minUsd = api ? api.convertInputToUsd(displayMin, api.selected(), 'min').amount : displayMin;
    let maxUsd = api ? api.convertInputToUsd(displayMax, api.selected(), 'max').amount : displayMax;
    canonicalMinUsd = Math.max(GLOBAL_MIN_PRICE, Math.min(GLOBAL_MAX_PRICE, minUsd));
    canonicalMaxUsd = Math.max(canonicalMinUsd, Math.min(GLOBAL_MAX_PRICE, maxUsd));
    priceTouched = true;
    renderPriceUi();
  }

  function handlePriceInput() {
    updateCanonicalPriceFromDisplay();
    clearTimeout(sliderDebounceT);
    sliderDebounceT = setTimeout(function () {
      runAjaxFilter(1, false);
    }, 500);
  }

  // ---------------------------
  // Build AJAX payload
  // ---------------------------
  function buildPayload(paged) {
    // IMPORTANT: do price sync first so hidden inputs are correct before FormData reads them
    renderPriceUi();
    syncTaxCsvInputs();

    const fd = new FormData(form);
    fd.set('action', 'pera_filter_properties_v2');
    fd.set('pera_ml_lang', peraMlLanguage);
    fd.set('pera_ml_nonce', peraMlNonce);
    if (draftSearchNonce) fd.set('pera_draft_search_nonce', draftSearchNonce);
    fd.set('paged', String(paged));
    fd.set('completion_timeframe', getCompletionTimeframe());

    const basePath = window.location.pathname
        .replace(/\/page\/\d+\/?$/, '/')
        .replace(/\/?$/, '/');
    fd.set('archive_base', basePath);

    // Hygiene: ensure scalar v2_beds (radio)
    fd.delete('v2_beds[]');
    const v2Bed = getSelectedV2Bed();
    if (v2Bed !== '' && /^\d+$/.test(v2Bed)) {
      fd.set('v2_beds', v2Bed);
    } else {
      fd.delete('v2_beds');
    }

    // Hygiene: property_type scalar
    const pType = getSelectedPropertyType();
    if (pType !== '') fd.set('property_type', pType);
    else fd.delete('property_type');

    // Sort: always send (keeps paging stable)
    fd.set('sort', getSortValue());

	if (hideSoldInput && hideSoldInput.checked) fd.set('hide_sold', '1');
	else fd.delete('hide_sold');
    
    if (debugParam === '1') {
      fd.set('pera_debug', '1');
    }


    return fd;
  }

  // ---------------------------
  // Share URL (Step 7)
  // - include ALL active filters
  // - don’t include price if untouched
  // ---------------------------
  
   function buildPagedPath(pageNum) {
      pageNum = parseInt(String(pageNum || '1'), 10);
      if (!pageNum || pageNum < 2) {
        // page 1: base path without /page/N/
        return window.location.pathname.replace(/\/page\/\d+\/?$/, '/');
      }
      // ensure trailing slash
      const base = window.location.pathname.replace(/\/page\/\d+\/?$/, '/').replace(/\/?$/, '/');
      return base + 'page/' + pageNum + '/';
    }
        
    function updateShareUrl(pagedForUrl) {
          const params = new URLSearchParams();
        
          // Beds
          const v2Bed = getSelectedV2Bed();
          if (v2Bed !== '') params.set('v2_beds', v2Bed);
        
          // Type
          const pType = getSelectedPropertyType();
          if (pType !== '') params.set('property_type', pType);
        
          // District / tags (CSV scalar)
          syncTaxCsvInputs();
          const districtCsv = districtCsvInput ? String(districtCsvInput.value || '').trim() : '';
          const tagsCsv = propertyTagsCsvInput ? String(propertyTagsCsvInput.value || '').trim() : '';
          if (districtCsv !== '') params.set('district', districtCsv);
          if (tagsCsv !== '') params.set('property_tags', tagsCsv);
        
          // Keyword
          const keywordVal = keywordInput ? String(keywordInput.value || '').trim() : '';
          if (keywordVal !== '') params.set('s', keywordVal);

          const completionTimeframe = getCompletionTimeframe();
          if (completionTimeframe !== '' && completionTimeframe !== 'any') params.set('completion_timeframe', completionTimeframe);

		  if (hideSoldInput && hideSoldInput.checked) params.set('hide_sold', '1');
        
          // Sort (only if not default)
          const sortVal = getSortValue();
          if (sortVal && sortVal !== DEFAULT_SORT) params.set('sort', sortVal);
        
          // Price only if active
          const minRaw = priceMinHidden ? String(priceMinHidden.value || '').trim() : '';
          const maxRaw = priceMaxHidden ? String(priceMaxHidden.value || '').trim() : '';
          if (minRaw !== '') params.set('min_price', minRaw);
          if (maxRaw !== '') params.set('max_price', maxRaw);
        
          if (debugParam === '1') {
            params.set('pera_debug', '1');
          }

          const pageNum = parseInt(String(pagedForUrl || '1'), 10);
          const path = buildPagedPath(pageNum);
        
          const qs = params.toString();
          const newUrl = path + (qs ? ('?' + qs) : '');
          window.history.replaceState({}, '', newUrl);
        }




  function renderResults(d, { append, paged }) {
    if (d.grid_html) {
      if (append) {
        const temp = document.createElement('div');
        temp.innerHTML = d.grid_html;
        while (temp.firstChild) grid.appendChild(temp.firstChild);
      } else {
        grid.innerHTML = d.grid_html;
      }
    } else if (!append) {
      grid.innerHTML = '<p class="text-soft">' + <?php echo wp_json_encode( pera_ml_ui( 'No results.', 'theme.template.archive_property.no_results' ) ); ?> + '</p>';
    }

    if (window.PeraCurrency && typeof window.PeraCurrency.render === 'function') {
      window.PeraCurrency.render(grid);
    }

    if (countEl) countEl.textContent = d.count_text ? d.count_text : '';

    if (loadMoreBtn) {
      if (d.has_more) {
        setLoadMoreDefaultState();
        loadMoreBtn.dataset.nextPage = String(d.next_page || (paged + 1));
        loadMoreBtn.classList.remove('is-hidden');
      } else {
        setLoadMoreDoneState();
      }
    }

    // Update pagination UI (critical for Next/Prev + active page)
    if (!paginationNav) {
      paginationNav = document.createElement('nav');
      paginationNav.className = 'property-pagination is-hidden';
      paginationNav.setAttribute('aria-label', <?php echo wp_json_encode( pera_ml_ui( 'Property results pages', 'theme.template.archive_property.aria_label.property_results_pages' ) ); ?>);

      const loadMoreWrap = loadMoreBtn ? loadMoreBtn.closest('.property-load-more-wrap') : null;
      if (loadMoreWrap && loadMoreWrap.parentNode) {
        loadMoreWrap.parentNode.insertBefore(paginationNav, loadMoreWrap);
      } else if (grid && grid.parentNode) {
        grid.insertAdjacentElement('afterend', paginationNav);
      }
    }

    if (paginationNav && typeof d.pagination_html === 'string') {
      if (d.pagination_html.trim()) {
        paginationNav.innerHTML = d.pagination_html;
        paginationNav.classList.remove('is-hidden');
      } else {
        paginationNav.innerHTML = '';
        paginationNav.classList.add('is-hidden');
      }
    }
    if (d.debug_html) {
      const debugEl = document.getElementById('pera-debug-output');
      if (debugEl) debugEl.innerHTML = d.debug_html;
    }


    // Keep URL in sync (Step 7)
    updateShareUrl(paged);
  }

  function runAjaxFilter(paged = 1, append = false) {
    if (sliderDebounceT !== null) {
      clearTimeout(sliderDebounceT);
      sliderDebounceT = null;
      if (append) {
        // Pending prices define a new result set, so start at page one.
        paged = 1;
        append = false;
      }
    }
    if (activeController) activeController.abort();
    activeController = new AbortController();

    const payload = buildPayload(paged);

    setLoading(true, append);

    fetch(ajaxUrl, {
      method: 'POST',
      body: payload,
      credentials: 'same-origin',
      signal: activeController.signal
    })
    .then(r => r.json())
    .then(resp => {
      if (sliderDebounceT !== null) return;
      setLoading(false, append);

      if (!resp || !resp.success || !resp.data) {
        if (!append) grid.innerHTML = '<p class="text-soft">' + <?php echo wp_json_encode( pera_ml_ui( 'No results.', 'theme.template.archive_property.no_results' ) ); ?> + '</p>';
        if (countEl) countEl.textContent = '';
        if (loadMoreBtn) setLoadMoreDoneState();
        return;
      }

      renderResults(resp.data, { append, paged });
    })
    .catch(err => {
      if (err && err.name === 'AbortError') return;

      setLoading(false, append);
      if (!append) grid.innerHTML = '<p class="text-soft">' + <?php echo wp_json_encode( pera_ml_ui( 'Error loading results.', 'theme.template.archive_property.error_loading_results' ) ); ?> + '</p>';
      if (loadMoreBtn) setLoadMoreDoneState();
      console.error('V2 AJAX error', err);
    });
  }

  // ---------------------------
  // Step 6: Sort menu binding
  // ---------------------------
  function bindSortMenu() {
    if (!sortInput || !sortOptions.length || !sortTrigger || !sortDropdown || !sortMenu) return;

    function paint() {
      const current = getSortValue();
      sortOptions.forEach(btn => {
        const v = String(btn.dataset.sort || '').trim();
        const isActive = v === current;
        btn.classList.toggle('is-active', isActive);
        btn.setAttribute('aria-checked', isActive ? 'true' : 'false');
      });
    }

    function setMenuOpen(isOpen) {
      sortMenu.classList.toggle('is-open', isOpen);
      sortTrigger.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
      sortDropdown.hidden = !isOpen;
      if (isOpen) {
        const active = sortOptions.find(btn => btn.classList.contains('is-active'));
        const target = active || sortOptions[0];
        if (target) target.focus();
      }
    }

    sortTrigger.addEventListener('click', function (e) {
      e.preventDefault();
      setMenuOpen(!sortMenu.classList.contains('is-open'));
    });

    sortOptions.forEach(btn => {
      btn.addEventListener('click', function (e) {
        e.preventDefault();
        const v = String(btn.dataset.sort || '').trim();
        if (!v) return;

        sortInput.value = v;
        paint();
        runAjaxFilter(1, false);
        setMenuOpen(false);
        sortTrigger.focus();
      });
    });

    document.addEventListener('click', function (e) {
      if (!sortMenu.classList.contains('is-open')) return;
      if (!sortMenu.contains(e.target)) setMenuOpen(false);
    });

    document.addEventListener('keydown', function (e) {
      if (!sortMenu.classList.contains('is-open')) return;
      if (e.key === 'Escape') {
        e.preventDefault();
        setMenuOpen(false);
        sortTrigger.focus();
      }
    });

    if (!sortInput.value) sortInput.value = DEFAULT_SORT;
    paint();
  }

  // ---------------------------
  // Pill rows binder (checkbox + radio)
  // - triggers AJAX on change
  // ---------------------------
  function bindPillRows() {
    const rows = Array.from(form.querySelectorAll('.filter-pill-row'));

    rows.forEach(function (row) {
      const allBtn = row.querySelector('.filter-pill--all');
      const inputs = Array.from(row.querySelectorAll('input[type="checkbox"], input[type="radio"]'));
      if (!inputs.length) return;

      const isRadioRow = inputs.some(i => i.type === 'radio');

      function refreshRowUi() {
        if (isRadioRow) {
          inputs.forEach(function (inp) {
            const pill = inp.closest('.filter-pill');
            if (!pill) return;
            pill.classList.toggle('pill--active', !!inp.checked);
          });

          if (allBtn) {
            const checked = row.querySelector('input[type="radio"]:checked');
            const checkedVal = checked ? String(checked.value || '').trim() : '';
            allBtn.classList.toggle('pill--active', checkedVal === '');
          }
        } else {
          const anyChecked = inputs.some(i => i.checked);
          if (allBtn) allBtn.classList.toggle('pill--active', !anyChecked);

          inputs.forEach(function (inp) {
            const pill = inp.closest('.filter-pill');
            if (!pill) return;
            pill.classList.toggle('pill--active', !!inp.checked);
          });
        }
      }

      inputs.forEach(function (inp) {
        inp.addEventListener('change', function () {
          refreshRowUi();
          runAjaxFilter(1, false);
        });
      });

      if (allBtn) {
        allBtn.addEventListener('click', function (e) {
          e.preventDefault();

          if (isRadioRow) {
            const emptyRadio = row.querySelector('input[type="radio"][value=""]');
            if (emptyRadio) emptyRadio.checked = true;
            else inputs.forEach(i => i.checked = false);
          } else {
            inputs.forEach(i => i.checked = false);
          }

          refreshRowUi();
          runAjaxFilter(1, false);
        });
      }

      refreshRowUi();
    });
  }

  // ---------------------------
  // Form submit (keyword)
  // ---------------------------
  form.addEventListener('submit', function (e) {
    e.preventDefault();
    if (adminSearchInput && keywordInput) adminSearchInput.value = keywordInput.value;
    runAjaxFilter(1, false);
    if (typeof closeDialog === 'function') closeDialog();
  });

  if (adminSearchForm && adminSearchInput && keywordInput) {
    adminSearchForm.addEventListener('submit', function (e) {
      e.preventDefault();
      keywordInput.value = adminSearchInput.value.trim();
      runAjaxFilter(1, false);
    });

    adminSearchInput.addEventListener('search', function () {
      if (adminSearchInput.value !== '') return;
      keywordInput.value = '';
      runAjaxFilter(1, false);
    });
  }

  // Load more
  if (loadMoreBtn) {
    loadMoreBtn.addEventListener('click', function () {
      const next = parseInt(loadMoreBtn.dataset.nextPage || '2', 10);
      runAjaxFilter(next, true);
    });
  }

  // Optional reset button support
  if (resetBtn) {
    resetBtn.addEventListener('click', function () {
      // Clear checkboxes + radios
      form.querySelectorAll('input[type="checkbox"], input[type="radio"]').forEach(el => el.checked = false);

      // Restore All types radio if exists
      const allType = form.querySelector('input[name="property_type"][value=""]');
      if (allType) allType.checked = true;

      // Restore sort default
      if (sortInput) sortInput.value = DEFAULT_SORT;
	  if (hideSoldInput) hideSoldInput.checked = false;
      if (keywordInput) keywordInput.value = '';
      setCompletionTimeframe('any');
      if (adminSearchInput) adminSearchInput.value = '';
      sortOptions.forEach(btn => {
        const isActive = String(btn.dataset.sort || '') === DEFAULT_SORT;
        btn.classList.toggle('is-active', isActive);
        btn.setAttribute('aria-checked', isActive ? 'true' : 'false');
      });

      // Reset slider to bounds + mark as untouched
      priceTouched = false;
      canonicalMinUsd = null;
      canonicalMaxUsd = null;
      renderPriceUi();

      runAjaxFilter(1, false);
    });
  }

  // Native input events cover dragging and keyboard changes.
  if (priceMinRange) priceMinRange.addEventListener('input', handlePriceInput);
  if (priceMaxRange) priceMaxRange.addEventListener('input', handlePriceInput);

  // SEO pagination links: enhance with AJAX
  document.addEventListener('click', function (e) {
  const a = e.target.closest('.property-pagination a');
  if (!a) return;

  // allow open in new tab etc.
  if (e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;

  const href = a.getAttribute('href') || '';

    let pageNum = 0;
    
    // 1) Try query arg ?paged=N (page template standard)
    try {
      const u = new URL(href, window.location.origin);
      const qp = parseInt(u.searchParams.get('paged') || '', 10);
      if (qp && qp > 0) pageNum = qp;
    } catch (err) {}
    
    // 2) Fallback: try /page/N/ (archive-style, future-proof)
    if (!pageNum) {
      const m = href.match(/\/page\/(\d+)(\/|$)/);
      if (m) pageNum = parseInt(m[1], 10);
    }
    
    // If we couldn't parse, allow default navigation
    if (!pageNum || pageNum < 1) return;
    
    e.preventDefault();
    runAjaxFilter(pageNum, false);


  const resultsTop = document.getElementById('property-grid');
  if (resultsTop) {
    resultsTop.scrollIntoView({ behavior: 'smooth', block: 'start' });
  }
});


  // ---------------------------
  // Init bindings
  // ---------------------------
  bindSortMenu();
  bindPillRows();

	if (hideSoldInput) {
	  hideSoldInput.addEventListener('change', function () {
		runAjaxFilter(1, false);
	  });
	}

  // Initial UI sync: if URL had price params, hidden inputs should be populated
  renderPriceUi();
  syncTaxCsvInputs();

  window.addEventListener('pera:currency-change', function () {
    renderPriceUi();
  });
  document.addEventListener('DOMContentLoaded', function () {
    renderPriceUi();
  });

  window.addEventListener('popstate', function () {
    const params = new URLSearchParams(window.location.search);
    const minRaw = params.get('min_price');
    const maxRaw = params.get('max_price');
	if (hideSoldInput) hideSoldInput.checked = params.get('hide_sold') === '1';
    if (keywordInput) keywordInput.value = params.get('s') || '';
    if (adminSearchInput) adminSearchInput.value = params.get('s') || '';
	setCompletionTimeframe(params.get('completion_timeframe') || 'any');
    priceTouched = minRaw !== null || maxRaw !== null;
    canonicalMinUsd = minRaw && /^\d+$/.test(minRaw) ? Math.max(GLOBAL_MIN_PRICE, Math.min(GLOBAL_MAX_PRICE, parseInt(minRaw, 10))) : (priceTouched ? GLOBAL_MIN_PRICE : null);
    canonicalMaxUsd = maxRaw && /^\d+$/.test(maxRaw) ? Math.max(GLOBAL_MIN_PRICE, Math.min(GLOBAL_MAX_PRICE, parseInt(maxRaw, 10))) : (priceTouched ? GLOBAL_MAX_PRICE : null);
    if (canonicalMinUsd !== null && canonicalMaxUsd !== null && canonicalMinUsd > canonicalMaxUsd) canonicalMinUsd = canonicalMaxUsd;
    renderPriceUi();
    runAjaxFilter(1, false);
  });

  // Decide whether to run initial AJAX refresh (keep SSR for empty state)
  const keywordVal = keywordInput ? String(keywordInput.value || '').trim() : '';

  const hasActiveFilters =
    (getSelectedV2Bed() !== '') ||
    (getSelectedPropertyType() !== '') ||
    (keywordVal !== '') ||
    (getCompletionTimeframe() !== 'any') ||
    !!form.querySelector('input[type="checkbox"][data-tax-filter="district"]:checked') ||
    !!form.querySelector('input[type="checkbox"][data-tax-filter="property_tags"]:checked') ||
	(hideSoldInput && hideSoldInput.checked) ||
    (sortInput && String(sortInput.value || '') !== '' && String(sortInput.value) !== DEFAULT_SORT) ||
    ((priceMinHidden && String(priceMinHidden.value || '').trim() !== '') ||
     (priceMaxHidden && String(priceMaxHidden.value || '').trim() !== ''));

  const initialPathPageMatch = window.location.pathname.match(/\/page\/(\d+)(?:\/|$)/);
  const initialQueryPage = parseInt(new URLSearchParams(window.location.search).get('paged') || '', 10);
  const initialRequestedPage = initialPathPageMatch
    ? parseInt(initialPathPageMatch[1], 10)
    : (initialQueryPage > 0 ? initialQueryPage : 1);

  if (hasActiveFilters) {
    runAjaxFilter(initialRequestedPage, false);
  }

})();
</script>




<?php get_footer(); ?>
