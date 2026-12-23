<?php
/**
 * Single Property (Lean)
 * Location: /single-property.php
 * Notes:
 * - Uses main.css layout and your lean component classes.
 * - Do NOT hard-code a property ID; this runs on the current Property CPT item.
 */

if ( ! defined( 'ABSPATH' ) ) {
  exit;
}


$resale_unit = isset( $GLOBALS['pera_resale_preview_unit'] ) && current_user_can( 'manage_options' ) ? $GLOBALS['pera_resale_preview_unit'] : array();
get_header();

/* -------------------------------------------------------
   CTA copy (safe defaults; replace with ACF options later if needed)
-------------------------------------------------------- */
$hero_heading = pera_ml_ui( 'Talk to Pera about your Istanbul plans', 'theme.template.single_property.hero_heading_fallback' );
$hero_intro   = pera_ml_ui( 'Whether you’re buying, selling, or renting in Istanbul, our team can walk you through the numbers, the legal steps, and the neighbourhoods that fit your strategy.', 'theme.template.single_property.hero_intro_fallback' );

$form_heading = pera_ml_ui( 'Request full details', 'theme.template.single_property.form_heading_fallback' );
$form_intro   = pera_ml_ui( 'Ask about availability, pricing, floor plans, or arrange a viewing.', 'theme.template.single_property.form_intro_fallback' );
?>

<main id="primary" class="site-main pera-single-property content-rail">

<?php if ( have_posts() ) : ?>
<?php while ( have_posts() ) : the_post(); ?>

<?php
/* ======================================================
   1) CURRENT PROPERTY CONTEXT
   ====================================================== */
$property_id = get_the_ID();

if ( get_post_type( $property_id ) !== 'property' ) : ?>
  <div class="container">
    <p><?php echo esc_html( pera_ml_ui( 'This template is for Property posts only.', 'theme.template.single_property.this_template_is_for_property_posts_only' ) ); ?></p>
  </div>
  <?php continue; ?>
<?php endif; ?>

<?php

/* ======================================================
   PREP BLOCK (CLEAN + EXTENDED)
   ====================================================== */

/* 1) CORE DATA */
$title        = ! empty( $resale_unit['h1'] ) ? $resale_unit['h1'] : get_the_title( $property_id );
$permalink    = get_permalink( $property_id );
$project_name = function_exists( 'get_field' ) ? (string) get_field( 'project_name', $property_id ) : '';
$excerpt      = get_the_excerpt( $property_id );
$is_sold_out  = function_exists( 'pera_property_is_sold_out' ) && pera_property_is_sold_out( $property_id );
$is_draft     = 'draft' === get_post_status( $property_id );

/* 2) TAXONOMIES */
$district      = wp_get_post_terms( $property_id, 'district' );
$region        = wp_get_post_terms( $property_id, 'region' );
$type_terms    = wp_get_post_terms( $property_id, 'property_type' );
$bed_terms     = wp_get_post_terms( $property_id, 'bedrooms' );
$property_tags = wp_get_post_terms( $property_id, 'property_tags' );
$special_slugs = wp_get_post_terms( $property_id, 'special', array( 'fields' => 'slugs' ) );

/* District (deepest child term) */
$district_term = pera_get_deepest_term( $property_id, 'district' );

/* Safe links (only when term exists) */
$district_link = '';
if ( $district_term ) {
  $tmp           = get_term_link( $district_term );
  $district_link = is_wp_error( $tmp ) ? '' : $tmp;
}

$region_link = '';
$region_term = ( ! empty( $region ) && ! is_wp_error( $region ) ) ? reset( $region ) : null;
if ( $region_term ) {
  $tmp         = get_term_link( $region_term );
  $region_link = is_wp_error( $tmp ) ? '' : $tmp;
}



/* Property type */
$type_name = ( ! empty( $type_terms ) && ! is_wp_error( $type_terms ) ) ? (string) ( function_exists( 'pera_ml_term' ) ? pera_ml_term( $type_terms[0] ) : $type_terms[0]->name ) : '';
$type_link = ( ! empty( $type_terms ) && ! is_wp_error( $type_terms ) ) ? get_term_link( $type_terms[0] ) : '';
$is_villa_property = false;
$villa_archive_url = function_exists( 'pera_ml_url' ) ? pera_ml_url( home_url( '/property-type/villas/' ) ) : home_url( '/property-type/villas/' );

if ( ! empty( $type_terms ) && ! is_wp_error( $type_terms ) ) {
  foreach ( $type_terms as $type_term ) {
    $type_slug = sanitize_title( (string) $type_term->slug );

    if ( in_array( $type_slug, array( 'villa', 'villas' ), true ) ) {
      $is_villa_property = true;
      $villa_term_link = get_term_link( $type_term );

      if ( ! is_wp_error( $villa_term_link ) && $villa_term_link ) {
        $villa_archive_url = $villa_term_link;
      }

      break;
    }
  }
}

/* Bedrooms (primary) */
$bed_name = ( ! empty( $bed_terms ) && ! is_wp_error( $bed_terms ) ) ? (string) ( function_exists( 'pera_ml_term' ) ? pera_ml_term( $bed_terms[0] ) : $bed_terms[0]->name ) : '';
$bed_link = ( ! empty( $bed_terms ) && ! is_wp_error( $bed_terms ) ) ? get_term_link( $bed_terms[0] ) : '';

/* 3) SPECIAL FLAGS */
$special_slugs = is_array( $special_slugs ) ? $special_slugs : array();

$is_project  = in_array( 'project',  $special_slugs, true );
$is_resale   = $resale_unit || in_array( 'resales',  $special_slugs, true );
$is_featured = in_array( 'featured', $special_slugs, true );
$is_special  = in_array( 'special',  $special_slugs, true );

/* Normalize property type label for display */
$display_type = '';

if ( $type_name ) {
  if ( stripos( $type_name, 'apartment' ) !== false ) {
    $display_type = 'Apartment';
  } elseif ( stripos( $type_name, 'villa' ) !== false ) {
    $display_type = 'Villa';
  } else {
    $display_type = $type_name;
  }
}

/* Quick facts context text (Specials taxonomy) */
$quick_facts_intro = '';

if ( $is_resale ) {
  $quick_facts_intro = pera_ml_ui( 'This is a resale property exclusive to Pera Property.', 'theme.template.single_property.resale_quick_facts_intro' );
} elseif ( $is_project ) {
  $quick_facts_intro = pera_ml_ui( 'This is a project with several options available. Contact us for a specific offer.', 'theme.template.single_property.project_quick_facts_intro' );
}


/* 4) HERO IMAGE (ACF main_image) */
$main_image   = function_exists( 'get_field' ) ? get_field( 'main_image', $property_id ) : null; // ACF image array
if ( $resale_unit && wp_attachment_is_image( absint( $resale_unit['main_image'] ?? 0 ) ) ) {
  $main_image = array( 'ID' => absint( $resale_unit['main_image'] ), 'url' => wp_get_attachment_image_url( absint( $resale_unit['main_image'] ), 'full' ), 'alt' => $title );
}
$hero_img_id  = ( is_array( $main_image ) && ! empty( $main_image['ID'] ) ) ? (int) $main_image['ID'] : 0;
$hero_img_url = ( is_array( $main_image ) && ! empty( $main_image['url'] ) ) ? (string) $main_image['url'] : '';
$hero_img_alt = ( is_array( $main_image ) && ! empty( $main_image['alt'] ) ) ? (string) $main_image['alt'] : $title;

/* ======================================================
   V2 UNIT CONTEXT + HERO CONTEXT (V2-ONLY)
   Rules:
   - unit_key (beds) selects the unit row (e.g. ?unit_key=2 means 2+1)
   - If unit_key missing/invalid -> cheapest unit
   - "From" label is controlled by Specials taxonomy:
       * Show "From" only if (project && !resale)
       * Never show "From" for resales
====================================================== */

// unit_key = beds (int), e.g. ?unit_key=2
$unit_key = isset( $_GET['unit_key'] ) ? absint( $_GET['unit_key'] ) : 0;
if ( ! function_exists( 'pera_units_get_display_data' ) ) {
  $v2_helper_path = get_stylesheet_directory() . '/inc/v2-units-index.php';
  if ( file_exists( $v2_helper_path ) ) {
    require_once $v2_helper_path;
  }
}
$units_data = function_exists( 'pera_units_get_display_data' )
  ? pera_units_get_display_data(
      $property_id,
      array(
        'context'    => 'single',
        'unit_key'   => $unit_key,
        'is_project' => $is_project && ! $is_resale,
      )
    )
  : array();

if ( $resale_unit ) {
  $price = (float) ( $resale_unit['price_usd'] ?? 0 );
  $size = (float) ( $resale_unit['gross_size'] ?? 0 );
  $beds = (int) ( $resale_unit['bedrooms'] ?? 0 );
  $units_data = array( 'selected_unit' => array( 'beds'=>$beds, 'size_min'=>$size, 'size_max'=>$size ), 'unit_key'=>$beds, 'price_min'=>$price, 'price_max'=>$price );
}
$selected_v2_unit = $units_data['selected_unit'] ?? null;
$v2_units_by_beds = $units_data['aggregated_by_beds'] ?? array();
$unit_key = isset( $units_data['unit_key'] ) ? (int) $units_data['unit_key'] : $unit_key;
$price_text = $units_data['price_text'] ?? '';
$price_bounds = $units_data['price_bounds'] ?? array();
$hero_price_min = isset( $units_data['price_min'] ) ? (int) $units_data['price_min'] : 0;
$hero_price_max = isset( $units_data['price_max'] ) ? (int) $units_data['price_max'] : 0;
$hero_price_mode = ( $is_project && ! $is_resale )
  ? 'from'
  : ( $hero_price_max > 0 && $hero_price_max !== $hero_price_min ? 'range' : 'single' );
$hero_display_price = function_exists( 'pera_property_display_price' )
  ? pera_property_display_price( $hero_price_min, $hero_price_max, $hero_price_mode )
  : array();

/* -----------------------------
   Beds label for hero pills
------------------------------ */
$selected_beds     = 0;
$hero_bed_label_v2 = '';

if ( is_array( $selected_v2_unit ) ) {
  $selected_beds = (int) ( $selected_v2_unit['beds'] ?? 0 );
} elseif ( $unit_key > 0 ) {
  $selected_beds = (int) $unit_key;
}

if ( $selected_beds > 0 ) {
  $hero_bed_label_v2 = $selected_beds . '+1';
}


/* ------------------------------------------------------
   HERO DISPLAY VALUES (V2-only)
------------------------------------------------------ */
$selected_size_min  = 0;
$selected_size_max  = 0;
$selected_size_text = '';

if ( is_array( $selected_v2_unit ) ) {

  $selected_size_min = (float) ( $selected_v2_unit['size_min'] ?? 0 );
  $selected_size_max = (float) ( $selected_v2_unit['size_max'] ?? 0 );

  // Optional size pill text
  if ( $selected_size_min > 0 && $selected_size_max > 0 ) {
    if ( abs( $selected_size_max - $selected_size_min ) < 0.01 ) {
      $selected_size_text = number_format_i18n( $selected_size_min, 0 ) . ' m²';
    } else {
      $selected_size_text =
        number_format_i18n( $selected_size_min, 0 ) . '–' .
        number_format_i18n( $selected_size_max, 0 ) . ' m²';
    }
  } elseif ( $selected_size_min > 0 ) {
    $selected_size_text = number_format_i18n( $selected_size_min, 0 ) . ' m²';
  }
}

/* ------------------------------------------------------
   "FROM" LABEL RULE (Special taxonomy)
   - Show only for projects (and not resales)
------------------------------------------------------ */
$hero_show_from = ( $is_project && ! $is_resale );



/* 7) PROJECT-ONLY FACTS (ACF) — show only for projects (not resales) */
$number_of_units = 0;
$compound_size   = 0;

if ( ( $resale_unit || ( $is_project && ! $is_resale ) ) && function_exists( 'get_field' ) ) {
  $number_of_units = (int) get_field( 'number_of_units', $property_id );
  $compound_size   = (int) get_field( 'land_size', $property_id );
}


/* 8) COMPLETION / READY LABEL (ACF: completion_date) */
$completion_raw = function_exists( 'get_field' ) ? get_field( 'completion_date', $property_id ) : '';
$ready_label    = '';

if ( ! empty( $completion_raw ) ) {

  $completion_raw = trim( (string) $completion_raw );
  $ready_date     = null;

  if ( preg_match( '/^\d{8}$/', $completion_raw ) ) {
    $ready_date = DateTime::createFromFormat( 'Ymd', $completion_raw, wp_timezone() );
  } elseif ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $completion_raw ) ) {
    $ready_date = DateTime::createFromFormat( 'Y-m-d', $completion_raw, wp_timezone() );
  } else {
    try {
      $ready_date = new DateTime( $completion_raw, wp_timezone() );
    } catch ( Exception $e ) {
      $ready_date = null;
    }
  }

  if ( $ready_date instanceof DateTime ) {
    $today = new DateTime( 'today', wp_timezone() );
    $ready_label = ( $ready_date <= $today )
      ? pera_ml_ui( 'Key-ready', 'theme.template.single_property.key_ready' )
      : sprintf( pera_ml_ui( 'Ready on %s', 'theme.template.single_property.ready_on_date' ), $ready_date->format( 'm/y' ) );
  }
}
/* ======================================================
   KEY FIGURES (V2) — pills use integers only
   ====================================================== */

// Bedrooms int for key figures: prefer selected unit, fallback to unit_key
$key_beds_int = 0;

if ( is_array( $selected_v2_unit ) ) {
  $key_beds_int = (int) ( $selected_v2_unit['beds'] ?? 0 );
} elseif ( $unit_key > 0 ) {
  $key_beds_int = (int) $unit_key;
}

// Gross size for key figures: selected unit size range (already computed earlier)
$key_size_text = $selected_size_text;

// If size text empty, build from selected unit values (defensive)
if ( $key_size_text === '' && is_array( $selected_v2_unit ) ) {

  $smin = (float) ( $selected_v2_unit['size_min'] ?? 0 );
  $smax = (float) ( $selected_v2_unit['size_max'] ?? 0 );

  if ( $smin > 0 && $smax > 0 ) {
    $key_size_text = ( abs( $smax - $smin ) < 0.01 )
      ? number_format_i18n( $smin, 0 ) . ' m²'
      : number_format_i18n( $smin, 0 ) . '–' . number_format_i18n( $smax, 0 ) . ' m²';
  } elseif ( $smin > 0 ) {
    $key_size_text = number_format_i18n( $smin, 0 ) . ' m²';
  }
}

/**
 * Other types (multiple bedroom types):
 * Must list ALL bed types as INTEGERS (for pill display).
 * Uses $v2_units_by_beds aggregation ("one row per bed type").
 */
$key_other_beds = array();

if ( ! empty( $v2_units_by_beds ) && is_array( $v2_units_by_beds ) ) {
  foreach ( $v2_units_by_beds as $row ) {
    $b = (int) ( $row['beds'] ?? 0 );
    if ( $b > 0 ) {
      $key_other_beds[] = $b;
    }
  }
}

// De-dupe + sort numerically
$key_other_beds = array_values( array_unique( $key_other_beds ) );
sort( $key_other_beds );
if ( count( $key_other_beds ) < 2 ) { $key_other_beds = array(); }

// Remove currently selected bed count from other types (optional but usually desired)
if ( $key_beds_int > 0 ) {
  $key_other_beds = array_values( array_diff( $key_other_beds, array( $key_beds_int ) ) );
}

// Facts visibility (V2 aware)
$has_facts_v2 = (
  $display_type !== '' ||
  $key_beds_int > 0 ||
  $key_size_text !== '' ||
  ( ! empty( $district ) && ! is_wp_error( $district ) ) ||
  $ready_label !== '' ||
  ! empty( $key_other_beds ) ||
  ( $is_project && ! $is_resale && ( $number_of_units > 0 || $compound_size > 0 ) )
);


/* 9) MAIN GALLERY (ACF: main_gallery) — returns image arrays */
$gallery_ids   = array();
$gallery_items = array();
$gallery_image_dimensions = array();
$photo_count   = 0;

$main_gallery = function_exists( 'get_field' ) ? get_field( 'main_gallery', $property_id ) : array();

if ( is_array( $main_gallery ) && ! empty( $main_gallery ) ) {

  foreach ( $main_gallery as $img ) {

    if ( is_array( $img ) && ! empty( $img['ID'] ) ) {
      $gallery_ids[]   = (int) $img['ID'];
      $gallery_items[] = $img;
      $gallery_image_dimensions[ (int) $img['ID'] ] = $img;
    }
  }

  $gallery_ids = array_values( array_unique( $gallery_ids ) );
  $photo_count = count( $gallery_ids );
}
if ( $resale_unit ) {
  foreach ( array_merge( array( $resale_unit['main_image'] ?? 0 ), (array) ( $resale_unit['gallery'] ?? array() ) ) as $image ) {
    $image = absint( $image );
    if ( wp_attachment_is_image( $image ) ) $gallery_ids[] = $image;
  }
  $gallery_ids = array_values( array_unique( $gallery_ids ) );
  $photo_count = count( $gallery_ids );
}

/* Uploaded apartment tour: only expose canonical WordPress video attachments. */
$custom_video_heading       = function_exists( 'get_field' ) ? trim( (string) get_field( 'custom_video_heading', $property_id ) ) : '';
$custom_video_button        = function_exists( 'get_field' ) ? trim( (string) get_field( 'custom_video_button', $property_id ) ) : '';
$video_button_label         = $custom_video_button !== ''
  ? $custom_video_button
  : pera_ml_ui( 'Watch video', 'theme.template.single_property.watch_video' );
$custom_video_file          = function_exists( 'get_field' ) ? get_field( 'video_file', $property_id ) : null;
$custom_video_label         = $custom_video_heading ?: pera_ml_ui( 'Apartment tour', 'theme.template.single_property.apartment_tour_heading' );
$custom_video_url           = '';
$custom_video_attachment_id = 0;
$custom_video_mime_type     = '';
$custom_video_poster_url    = $hero_img_id ? wp_get_attachment_image_url( $hero_img_id, 'full' ) : $hero_img_url;

if ( is_array( $custom_video_file ) ) {
  $custom_video_attachment_id = ! empty( $custom_video_file['ID'] ) ? (int) $custom_video_file['ID'] : 0;
  $custom_video_candidate_url = ! empty( $custom_video_file['url'] ) ? (string) $custom_video_file['url'] : '';
  if ( ! $custom_video_attachment_id && $custom_video_candidate_url ) {
    $custom_video_attachment_id = (int) attachment_url_to_postid( $custom_video_candidate_url );
  }
} elseif ( is_numeric( $custom_video_file ) ) {
  $custom_video_attachment_id = (int) $custom_video_file;
} elseif ( is_string( $custom_video_file ) && $custom_video_file !== '' ) {
  $custom_video_attachment_id = (int) attachment_url_to_postid( $custom_video_file );
}

if ( $custom_video_attachment_id ) {
  $validated_video_url  = wp_get_attachment_url( $custom_video_attachment_id );
  $validated_video_mime = get_post_mime_type( $custom_video_attachment_id );

  if ( $validated_video_url && wp_http_validate_url( $validated_video_url ) && $validated_video_mime && 0 === strpos( $validated_video_mime, 'video/' ) ) {
    $custom_video_url       = $validated_video_url;
    $custom_video_mime_type = $validated_video_mime;
  }
}


/* 10) FACILITIES (ACF checkbox) */
$facilities = function_exists( 'get_field' ) ? get_field( 'facilities', $property_id ) : array();
$facilities = is_array( $facilities )
  ? array_values( array_filter( array_map( 'trim', $facilities ) ) )
  : array();

$has_facilities = ! empty( $facilities );

/* 11) FLOOR PLANS (ACF) */
$fp_enabled = function_exists( 'get_field' ) ? (bool) get_field( 'fp_check_box', $property_id ) : false;

$floor_plans_heading = function_exists( 'get_field' ) ? (string) get_field( 'floor_plans_heading', $property_id ) : '';
$floor_plans_text    = function_exists( 'get_field' ) ? get_field( 'floor_plans_custom_text', $property_id ) : '';
$floor_plans         = function_exists( 'get_field' ) ? get_field( 'floor_plans', $property_id ) : array();

if ( $resale_unit && wp_attachment_is_image( absint( $resale_unit['floor_plan'] ?? 0 ) ) ) {
  $fp_enabled = true;
  $floor_plans = array( array( 'ID'=>absint( $resale_unit['floor_plan'] ), 'url'=>wp_get_attachment_url( absint( $resale_unit['floor_plan'] ) ) ) );
  $floor_plans_text = '';
}
$floor_plan_items = array();

if ( $fp_enabled && is_array( $floor_plans ) && ! empty( $floor_plans ) ) {
  foreach ( $floor_plans as $img ) {
    if ( is_array( $img ) && ! empty( $img['ID'] ) ) {
      $floor_plan_items[] = $img;
    }
  }
}

$has_floor_plans = ( $fp_enabled && ( ! empty( $floor_plan_items ) || ! empty( $floor_plans_text ) ) );

/* 12) PROPERTY SEO & EDITORIAL CONTENT (ACF Free) */
$property_editorial_intro       = function_exists( 'get_field' ) ? get_field( 'property_editorial_intro', $property_id ) : '';
$property_highlights_text       = function_exists( 'get_field' ) ? get_field( 'property_highlights_text', $property_id ) : '';
$property_district_analysis     = function_exists( 'get_field' ) ? get_field( 'property_district_analysis', $property_id ) : '';
$property_investment_potential  = function_exists( 'get_field' ) ? get_field( 'property_investment_potential', $property_id ) : '';
$property_buyer_suitability     = function_exists( 'get_field' ) ? get_field( 'property_buyer_suitability', $property_id ) : '';
$property_developer_profile     = function_exists( 'get_field' ) ? get_field( 'property_developer_profile', $property_id ) : '';
$property_faq_text              = function_exists( 'get_field' ) ? get_field( 'property_faq_text', $property_id ) : '';
$estimated_rental_yield         = function_exists( 'get_field' ) ? get_field( 'estimated_rental_yield', $property_id ) : '';
$target_buyer_type              = function_exists( 'get_field' ) ? get_field( 'target_buyer_type', $property_id ) : '';
$property_key_advantages        = function_exists( 'get_field' ) ? get_field( 'property_key_advantages', $property_id ) : '';

$pera_normalize_editorial_items = static function ( $value ) {
  $items = array();

  if ( is_array( $value ) ) {
    foreach ( $value as $item ) {
      if ( is_array( $item ) ) {
        $item = $item['label'] ?? $item['value'] ?? reset( $item );
      }

      $item = trim( (string) $item );
      if ( $item !== '' ) {
        $items[] = $item;
      }
    }
  } else {
    $value = trim( (string) $value );

    if ( $value !== '' ) {
      $items = preg_split( '/\r\n|\r|\n|,/', $value );
      $items = array_map( 'trim', $items );
      $items = array_filter( $items, static function ( $item ) {
        return $item !== '';
      } );
    }
  }

  return array_values( array_unique( $items ) );
};

if ( $resale_unit ) {
  if ( ! empty( $resale_unit['description'] ) ) $property_editorial_intro = $resale_unit['description'];
  if ( ! empty( $resale_unit['highlights'] ) ) $property_highlights_text = $resale_unit['highlights'];
  if ( ! empty( $resale_unit['investment'] ) ) $property_investment_potential = $resale_unit['investment'];
  if ( ! empty( $resale_unit['faq'] ) ) $property_faq_text = $resale_unit['faq'];
}
$property_highlights_items = array();
if ( trim( (string) $property_highlights_text ) !== '' ) {
  $property_highlights_items = preg_split( '/\r\n|\r|\n/', (string) $property_highlights_text );
  $property_highlights_items = array_map( 'trim', $property_highlights_items );
  $property_highlights_items = array_filter( $property_highlights_items, static function ( $item ) {
    return $item !== '';
  } );
  $property_highlights_items = array_values( $property_highlights_items );
}
$property_key_advantages_items = $pera_normalize_editorial_items( $property_key_advantages );
$target_buyer_type_items = $pera_normalize_editorial_items( $target_buyer_type );

$property_faq_items = function_exists( 'pera_property_get_faq_items' )
  ? pera_property_get_faq_items( $property_id )
  : array();
if ( ! empty( $resale_unit['faq'] ) ) $property_faq_items = array();
if ( empty( $property_faq_items ) && trim( (string) $property_faq_text ) !== '' ) {
  $faq_lines = preg_split( '/\r\n|\r|\n/', (string) $property_faq_text );

  foreach ( $faq_lines as $faq_line ) {
    $faq_line = trim( (string) $faq_line );

    if ( $faq_line === '' || strpos( $faq_line, '|' ) === false ) {
      continue;
    }

    list( $question, $answer ) = array_map( 'trim', explode( '|', $faq_line, 2 ) );

    if ( $question === '' || $answer === '' ) {
      continue;
    }

    $property_faq_items[] = array(
      'question' => $question,
      'answer'   => $answer,
    );
  }
}

$has_property_editorial_intro = trim( (string) $property_editorial_intro ) !== '';
$has_property_district_analysis = trim( (string) $property_district_analysis ) !== '';
$has_property_investment_potential = trim( (string) $property_investment_potential ) !== '';
$has_estimated_rental_yield = trim( (string) $estimated_rental_yield ) !== '';
$has_property_buyer_suitability = trim( (string) $property_buyer_suitability ) !== '';
$has_property_developer_profile = trim( (string) $property_developer_profile ) !== '';

$has_property_editorial_intro_card = (
  $has_property_editorial_intro ||
  ! empty( $property_highlights_items ) ||
  ! empty( $property_key_advantages_items ) ||
  ! empty( $target_buyer_type_items )
);

$has_property_editorial_content = (
  $has_property_editorial_intro_card ||
  $has_property_district_analysis ||
  $has_property_investment_potential ||
  $has_estimated_rental_yield ||
  $has_property_buyer_suitability ||
  $has_property_developer_profile ||
  ! empty( $property_faq_items )
);

/* 13) FURTHER READING (ACF relationship to Posts) */
$further_reading_heading = function_exists( 'get_field' ) ? (string) get_field( 'further_reading_heading', $property_id ) : '';
$further_reading_text    = function_exists( 'get_field' ) ? (string) get_field( 'further_reading_text', $property_id ) : '';

$fr_posts = function_exists( 'get_field' ) ? get_field( 'post_heading', $property_id ) : array();
$post_ids = array();

if ( is_array( $fr_posts ) ) {
  foreach ( $fr_posts as $p ) {
    if ( is_numeric( $p ) ) {
      $post_ids[] = (int) $p;
    } elseif ( is_object( $p ) && ! empty( $p->ID ) ) {
      $post_ids[] = (int) $p->ID;
    }
  }
}

$post_ids = array_values( array_unique( array_filter( $post_ids ) ) );
$post_ids = array_slice( $post_ids, 0, 4 );

$has_further_reading = ! empty( $post_ids );
?>

<!-- =====================================
  HERO (SINGLE PROPERTY)
  ===================================== -->
<?php
$luxury_preview = false;
$luxury_has_image = $luxury_preview && ( $hero_img_id || $hero_img_url );
?>
<section class="hero hero--left property-hero<?php if ( $luxury_preview ) : ?> property-hero--luxury-preview<?php endif; ?><?php if ( $luxury_has_image ) : ?> property-hero--luxury-preview-with-image<?php endif; ?>">

  <?php if ( $hero_img_id || $hero_img_url ) : ?>
    <?php if ( $luxury_preview ) : ?><div class="property-hero__preview-media"><?php endif; ?>

    <?php
    if ( $hero_img_id ) {
      echo wp_get_attachment_image(
        $hero_img_id,
        'full',
        false,
        array(
          'class'         => 'hero-media',
          'loading'       => 'eager',
          'fetchpriority' => 'high',
          'decoding'      => 'async',
          'alt'           => $hero_img_alt,
        )
      );
    } else {
      ?>
      <img
        class="hero-media"
        src="<?php echo esc_url( $hero_img_url ); ?>"
        alt="<?php echo esc_attr( $hero_img_alt ); ?>"
        loading="eager"
        fetchpriority="high"
        decoding="async"
      />
      <?php
    }
    ?>

    <?php if ( $luxury_preview ) : ?>
      </div>
    <?php else : ?>
      <div class="hero-overlay" aria-hidden="true"></div>
    <?php endif; ?>

  <?php endif; ?>

  <div class="hero-content property-hero__content">

    <div class="property-hero__pills">
      <?php if ( $is_draft ) : ?>
        <span class="pill pill--red property-hero__draft-status"><?php echo esc_html( pera_ml_ui( 'Draft', 'theme.template.single_property.draft' ) ); ?></span>
      <?php endif; ?>

      <?php if ( $is_sold_out ) : ?>
        <span class="pill pill--red"><?php echo esc_html( pera_ml_ui( 'Sold!', 'theme.property.sold' ) ); ?></span>
      <?php endif; ?>

      <?php if ( $district_term ) : ?>
        <?php if ( $district_link ) : ?>
          <a class="pill pill--green" href="<?php echo esc_url( $district_link ); ?>">
            <?php echo esc_html( ( function_exists( 'pera_ml_term' ) ? pera_ml_term( $district_term ) : $district_term->name ) ); ?>
          </a>
        <?php else : ?>
          <span class="pill pill--green"><?php echo esc_html( ( function_exists( 'pera_ml_term' ) ? pera_ml_term( $district_term ) : $district_term->name ) ); ?></span>
        <?php endif; ?>
      <?php endif; ?>

      <?php if ( ! empty( $region ) && ! is_wp_error( $region ) ) : ?>
        <?php if ( $region_link && ! is_wp_error( $region_link ) ) : ?>
          <a class="pill pill--green" href="<?php echo esc_url( $region_link ); ?>">
            <?php echo esc_html( ( function_exists( 'pera_ml_term' ) ? pera_ml_term( $region[0] ) : $region[0]->name ) ); ?>
          </a>
        <?php else : ?>
          <span class="pill pill--green"><?php echo esc_html( ( function_exists( 'pera_ml_term' ) ? pera_ml_term( $region[0] ) : $region[0]->name ) ); ?></span>
        <?php endif; ?>
      <?php endif; ?>

      <?php if ( pera_is_frontend_admin_equivalent() && $project_name ) : ?>
        <span class="pill pill--green pill--admin"><?php echo esc_html( $project_name ); ?></span>
      <?php endif; ?>
    </div>

    <h1 class="property-hero__title"><?php echo esc_html( $title ); ?></h1>

    <?php if ( $excerpt ) : ?>
      <p class="property-hero__excerpt text-light">
        <?php echo esc_html( $excerpt ); ?>
      </p>
    <?php endif; ?>

    <div class="property-hero__meta">

    <!-- PRICE (V2 only) -->
        <div class="property-hero__price price--xl">

          <?php if ( $hero_price_min > 0 ) : ?>
        
            <span class="property-price__current">
              <?php if ( $hero_show_from ) : ?>
                <span class="property-price__from">
                  <?php echo esc_html( pera_ml_ui( 'From', 'theme.template.single_property.from' ) ); ?>
                </span>
              <?php endif; ?>
        
              <?php echo pera_property_display_price_html( $hero_display_price ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
            </span>

            <?php if ( is_array( $v2_units_by_beds ) && count( $v2_units_by_beds ) > 1 ) : ?>
              <a class="property-hero__price-link text-light text-sm" href="#property-price-range">
                <?php
                $hero_price_link_label = $is_resale
                  ? pera_ml_ui( 'See all options', 'theme.template.single_property.see_all_options' )
                  : pera_ml_ui( 'See all prices', 'theme.template.single_property.see_all_prices' );
                echo esc_html( $hero_price_link_label );
                ?>
              </a>
            <?php endif; ?>
        
            <?php
            // Optional: show a range if you want (only when max is meaningful and > min)
            // if ( $hero_price_max > $hero_price_min ) :
            //   echo '<span class="property-price__range text-soft text-xs">Up to $' . number_format_i18n( $hero_price_max ) . '</span>';
            // endif;
            ?>
        
          <?php else : ?>
        
            <span class="property-price__current">
              <?php echo esc_html( pera_ml_ui( 'Contact us for pricing', 'theme.template.single_property.contact_us_for_pricing' ) ); ?>
            </span>
        
          <?php endif; ?>
        
        </div>

        <!-- KEY FACTS (pills) — V2-aware -->
        <div class="property-hero__facts" role="list">
        
          <?php if ( $hero_bed_label_v2 ) : ?>
            <span class="pill pill--green" aria-label="<?php echo esc_attr( $hero_bed_label_v2 ); ?>">
              <svg class="pill__icon" aria-hidden="true" focusable="false" width="14" height="14" style="margin-right:6px; vertical-align:-2px;">
                <use href="<?php echo esc_url( get_stylesheet_directory_uri() . '/logos-icons/icons.svg#icon-bed' ); ?>"></use>
              </svg>
              <?php echo esc_html( $hero_bed_label_v2 ); ?>
            </span>
          <?php endif; ?>
        
          <?php if ( $selected_size_text ) : ?>
            <span class="pill pill--green" aria-label="<?php echo esc_attr( pera_ml_ui( 'Selected unit gross size', 'theme.template.single_property.selected_unit_gross_size' ) ); ?>">
              <svg class="pill__icon" aria-hidden="true" focusable="false" width="14" height="14" style="margin-right:6px; vertical-align:-2px;">
                <use href="<?php echo esc_url( get_stylesheet_directory_uri() . '/logos-icons/icons.svg#icon-arrows-expand' ); ?>"></use>
              </svg>
              <?php echo esc_html( $selected_size_text ); ?>
            </span>
          <?php endif; ?>
        
          <?php if ( $ready_label ) : ?>
            <span class="pill pill--green">
              <svg aria-hidden="true" focusable="false" width="14" height="14" style="margin-right:6px; vertical-align:-2px;">
                <use href="<?php echo esc_url( get_stylesheet_directory_uri() . '/logos-icons/icons.svg#icon-key-ready' ); ?>"></use>
              </svg>
              <?php echo esc_html( $ready_label ); ?>
            </span>
          <?php endif; ?>
        
        </div>

        <?php if ( $custom_video_url ) : ?>
          <div class="property-hero__video-action property-hero__cta">
            <button
              class="btn btn--ghost btn--white"
              type="button"
              data-open-property-video
              aria-label="<?php echo esc_attr( $video_button_label ); ?>"
            >
              <svg class="icon" aria-hidden="true" focusable="false" viewBox="0 0 16 16" width="14" height="14">
                <path fill="currentColor" d="M4 2.75v10.5L13 8z"></path>
              </svg>
              <span><?php echo esc_html( $video_button_label ); ?></span>
            </button>
          </div>
        <?php endif; ?>

     
      <!-- CTA -->
      <div class="property-hero__cta">
        <button
          class="fav-toggle"
          type="button"
          aria-pressed="false"
          aria-label="<?php echo esc_attr( pera_ml_ui( 'Add to favourites', 'theme.template.single_property.aria_label.add_to_favourites' ) ); ?>"
          data-label-add="<?php echo esc_attr( pera_ml_ui( 'Add to favourites', 'theme.template.single_property.aria_label.add_to_favourites' ) ); ?>"
          data-label-remove="<?php echo esc_attr( pera_ml_ui( 'Remove from favourites', 'theme.template.single_property.aria_label.remove_from_favourites' ) ); ?>"
          data-post-id="<?php echo esc_attr( $property_id ); ?>"
        >
          <span class="fav-toggle__icon" aria-hidden="true">
            <svg class="icon icon-heart icon-heart--outline" aria-hidden="true" focusable="false">
              <use href="<?php echo esc_url( get_stylesheet_directory_uri() . '/logos-icons/icons.svg#icon-heart' ); ?>"></use>
            </svg>
            <svg class="icon icon-heart icon-heart--filled" aria-hidden="true" focusable="false">
              <use
                href="<?php echo esc_url( get_stylesheet_directory_uri() . '/logos-icons/icons.svg#icon-heart' ); ?>"
                fill="currentColor"
                stroke="none"
              ></use>
            </svg>
          </span>
          <span class="fav-minus" aria-hidden="true">
            <svg class="icon icon-minus" aria-hidden="true" focusable="false">
              <use href="<?php echo esc_url( get_stylesheet_directory_uri() . '/logos-icons/icons.svg#icon-heart-remove' ); ?>"></use>
            </svg>
          </span>
        </button>

        <a class="btn btn--solid btn--blue" href="#contact-form"><?php echo esc_html( pera_ml_ui( 'Request details', 'theme.template.single_property.request_details' ) ); ?></a>

        <?php
        $wa_text = sprintf(
          pera_ml_ui( 'Hello Pera Property, I would like details for the listing: "%s". Ref: %d', 'theme.template.single_property.hero_whatsapp_message' ),
          $title,
          (int) $property_id
        );
        $wa_url = pera_get_whatsapp_url( $wa_text . ' ' . $permalink );
        ?>

        <a
          class="btn btn--solid btn--green"
          href="<?php echo esc_url( $wa_url ); ?>"
          target="_blank"
          rel="noopener"
          data-whatsapp="1"
          data-whatsapp-type="property_detail_primary"
          data-track-channel="whatsapp"
          data-track-intent="high"
          data-track-source="template"
          data-track-context="property_detail"
          data-track-ga4-event="whatsapp_click"
          data-track-crm-event="whatsapp_click"
        >
          <svg class="icon" aria-hidden="true" width="18" height="18">
            <use href="<?php echo esc_url( get_stylesheet_directory_uri() . '/logos-icons/icons.svg#icon-whatsapp' ); ?>"></use>
          </svg> <?php echo esc_html( pera_ml_ui( 'WhatsApp', 'theme.template.single_property.whatsapp' ) ); ?>
        </a>
      </div>

    </div><!-- /.property-hero__meta -->

    <?php if ( $luxury_preview && ( $photo_count || $custom_video_url ) ) : ?>
      <a class="property-hero__gallery-link" href="#property-gallery"><?php echo esc_html( pera_ml_ui( 'Property photos', 'theme.template.single_property.aria_label.property_photos' ) ); ?></a>
    <?php endif; ?>

  </div><!-- /.hero-content -->
</section>



  <?php
  wp_enqueue_script( 'pera-property-sticky-summary', get_stylesheet_directory_uri() . '/js/property-sticky-summary.js', array(), pera_get_asset_version( '/js/property-sticky-summary.js' ), true );
  $has_sticky_unit_links = ! empty( $key_other_beds ) || ( $resale_unit && count( $GLOBALS['pera_resale_preview_rows'] ) > 1 );
  ?>
  <aside class="card-shell property-sticky-summary"<?php if ( $has_sticky_unit_links ) : ?> data-property-sticky-unit-links<?php endif; ?> data-property-sticky-summary hidden inert aria-label="<?php echo esc_attr( pera_ml_ui( 'Property summary', 'theme.template.single_property.property_summary' ) ); ?>">
    <div class="property-sticky-summary__inner">
      <div class="property-sticky-summary__details">
        <div class="property-sticky-summary__price text-base text-bold">
          <?php if ( $hero_price_min > 0 ) : ?>
            <?php if ( $hero_show_from ) : ?><span><?php echo esc_html( pera_ml_ui( 'From', 'theme.template.single_property.from' ) ); ?></span><?php endif; ?>
            <?php echo pera_property_display_price_html( $hero_display_price ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
          <?php else : ?>
            <?php echo esc_html( pera_ml_ui( 'Contact us for pricing', 'theme.template.single_property.contact_us_for_pricing' ) ); ?>
          <?php endif; ?>
        </div>
        <?php if ( $selected_size_text || $hero_bed_label_v2 || $type_name ) : ?>
          <div class="property-sticky-summary__facts text-xs text-soft"><?php echo esc_html( implode( ' · ', array_filter( array( $selected_size_text, $hero_bed_label_v2 ) ) ) ); ?><?php if ( ! $hero_bed_label_v2 && $type_name ) : ?><span class="property-sticky-summary__type"><?php echo esc_html( ( $selected_size_text ? ' · ' : '' ) . $type_name ); ?></span><?php endif; ?></div>
        <?php endif; ?>
      </div>
      <div class="property-sticky-summary__actions">
        <a
          class="btn btn--solid btn--green property-sticky-summary__whatsapp"
          href="<?php echo esc_url( $wa_url ); ?>"
          target="_blank"
          rel="noopener"
          data-whatsapp="1"
          data-whatsapp-type="property_detail_sticky"
          data-track-channel="whatsapp"
          data-track-intent="high"
          data-track-source="template"
          data-track-context="property_detail"
          data-track-ga4-event="whatsapp_click"
          data-track-crm-event="whatsapp_click"
        >
          <svg class="icon" aria-hidden="true" width="18" height="18">
            <use href="<?php echo esc_url( get_stylesheet_directory_uri() . '/logos-icons/icons.svg#icon-whatsapp' ); ?>"></use>
          </svg>
          <span class="screen-reader-text"><?php echo esc_html( pera_ml_ui( 'WhatsApp', 'theme.template.single_property.whatsapp' ) ); ?></span>
        </a>
        <a class="btn btn--solid btn--blue" href="#contact-form"><?php echo esc_html( pera_ml_ui( 'Enquire', 'theme.template.single_property.enquire' ) ); ?></a>
      </div>
      <?php if ( $has_sticky_unit_links ) : ?>
        <div class="property-sticky-summary__units">
          <span class="text-xs text-soft" id="property-sticky-unit-label"><?php echo esc_html( pera_ml_ui( 'Other types', 'theme.template.single_property.other_types' ) ); ?></span>
          <div class="property-sticky-summary__unit-links" role="group" aria-labelledby="property-sticky-unit-label">
            <?php if ( $resale_unit ) : foreach ( $GLOBALS['pera_resale_preview_rows'] as $other ) : if ( empty( $other['unit_id'] ) || $other['unit_id'] === $resale_unit['unit_id'] ) continue; ?>
<a class="pill pill--outline" href="<?php echo esc_url( pera_resale_preview_url( $property_id, $other['unit_id'] ) ); ?>"><?php echo esc_html( ( $other['bedrooms'] ?? '' ) . ' bed · ' . ( $other['floor'] ?? '' ) . 'F' ); ?></a>
<?php endforeach; endif; ?>
<?php foreach ( $key_other_beds as $beds_int ) : ?>
              <a class="pill pill--outline" href="<?php echo esc_url( add_query_arg( 'unit_key', $beds_int, pera_ml_url( get_permalink( $property_id ) ) ) ); ?>"><?php echo esc_html( $beds_int ); ?></a>
            <?php endforeach; ?>
          </div>
        </div>
      <?php endif; ?>
    </div>
  </aside>


<!-- =====================================
  OVERVIEW
  ===================================== -->
<section class="section section-soft property-overview" id="property-overview">

  <?php
  $summary_heading = function_exists( 'get_field' ) ? (string) get_field( 'project_summary_heading', $property_id ) : '';
  $summary_html    = function_exists( 'get_field' ) ? get_field( 'project_summary', $property_id ) : '';
  ?>

  <div class="grid-2--tight" style="align-items:start;">

    <!-- LEFT -->
    <div class="property-overview__main">

      <h2><?php echo esc_html( $summary_heading ?: pera_ml_ui( 'Overview', 'theme.template.single_property.overview_heading' ) ); ?></h2>

      <?php
      if ( $district_term ) {
        $district_url = $district_link;

        if ( $district_url ) {
          $district_name = ( function_exists( 'pera_ml_term' ) ? pera_ml_term( $district_term ) : $district_term->name );
          ?>
          <p class="text-sm">
            <?php echo esc_html( pera_ml_ui( 'Browse all', 'theme.template.single_property.browse_all' ) ); ?> <a href="<?php echo esc_url( $district_url ); ?>">
              <?php echo esc_html( 'property for sale in ' . $district_name ); ?>
            </a>.
          </p>
          <?php
        }
      }
      ?>
  <!-- /summary -->
      <?php if ( $summary_html ) : ?>

        <?php
        $summary_html = apply_filters( 'the_content', $summary_html );
      
        /*
         * Upgrade the FIRST list in the summary to the new checklist component.
         * Do not inject SVG icons; .checklist handles ticks via CSS ::before.
         */
        if ( preg_match( '/<(ul|ol)\b/i', $summary_html, $matches ) ) {
          $list_tag = strtolower( $matches[1] );
      
          if ( preg_match( '/<' . $list_tag . '\b[^>]*\bclass="/i', $summary_html ) ) {
            $summary_html = preg_replace(
              '/<' . $list_tag . '\b([^>]*\bclass=")([^"]*)"/i',
              '<' . $list_tag . '$1$2 checklist checklist--circle"',
              $summary_html,
              1
            );
          } else {
            $summary_html = preg_replace(
              '/<' . $list_tag . '\b/i',
              '<' . $list_tag . ' class="checklist checklist--circle"',
              $summary_html,
              1
            );
          }
        }
        ?>
      
        <div class="property-overview__summary">
          <?php echo $summary_html; ?>
        </div>
      
      <?php endif; ?>

    </div><!-- /.property-overview__main -->

            <!-- RIGHT -->
            <?php if ( $has_facts_v2 ) : ?>
            <aside class="property-overview__aside">
            
                <div class="card-shell">
            
                  <h3 style="margin:0;"><?php echo esc_html( pera_ml_ui( 'Key figures', 'theme.template.single_property.key_figures' ) ); ?></h3>
            
                  <?php if ( $quick_facts_intro ) : ?>
                    <p class="text-soft" style="margin:4px 0 12px;">
                      <?php echo esc_html( $quick_facts_intro ); ?>
                    </p>
                  <?php endif; ?>
            
                  <div class="property-facts">
            
                    <!-- =========================
                         1) TYPE (resales + projects)
                    ========================== -->
                    <?php if ( $display_type ) : ?>
                      <div class="property-fact">
                        <svg class="icon" aria-hidden="true" width="18" height="18">
                          <use href="<?php echo esc_url( get_stylesheet_directory_uri() . '/logos-icons/icons.svg#icon-home' ); ?>"></use>
                        </svg>
                        <span class="fact-label"><?php echo esc_html( pera_ml_ui( 'Type', 'theme.template.single_property.type' ) ); ?></span>
                        <span class="fact-value"><?php echo esc_html( $display_type ); ?></span>
                      </div>
                    <?php endif; ?>
            
                    <!-- =========================
                         2) BEDROOMS (resales + projects) — pill number only
                    ========================== -->
                    <?php if ( $key_beds_int > 0 ) : ?>
                      <div class="property-fact">
                        <svg class="icon" aria-hidden="true" width="18" height="18">
                          <use href="<?php echo esc_url( get_stylesheet_directory_uri() . '/logos-icons/icons.svg#icon-bed' ); ?>"></use>
                        </svg>
                        <span class="fact-label"><?php echo esc_html( pera_ml_ui( 'Bedrooms', 'theme.template.single_property.bedrooms' ) ); ?></span>
                        <span class="fact-value">
                          <span class="pill pill--green"><?php echo esc_html( (int) $key_beds_int ); ?></span>
                        </span>
                      </div>
                    <?php endif; ?>
            
                    <!-- =========================
                         3) GROSS SIZE (resales + projects)
                    ========================== -->
                    <?php if ( $key_size_text ) : ?>
                      <div class="property-fact">
                        <svg class="icon" aria-hidden="true" width="18" height="18">
                          <use href="<?php echo esc_url( get_stylesheet_directory_uri() . '/logos-icons/icons.svg#icon-arrows-expand' ); ?>"></use>
                        </svg>
                        <span class="fact-label"><?php echo esc_html( pera_ml_ui( 'Gross size', 'theme.template.single_property.gross_size' ) ); ?></span>
                        <span class="fact-value"><?php echo esc_html( $key_size_text ); ?></span>
                      </div>
                    <?php endif; ?>
            
            
                    <?php if ( $resale_unit ) : foreach ( array( 'bathrooms'=>'Bathrooms', 'net_size'=>'Net size (m²)', 'floor'=>'Floor', 'total_floors'=>'Total floors', 'maintenance_try'=>'Monthly maintenance (TRY)', 'furnishing'=>'Furnishing', 'occupancy'=>'Occupancy', 'view'=>'View', 'balcony'=>'Balcony / terrace', 'citizenship'=>'Citizenship' ) as $key=>$label ) :
$value = $resale_unit[$key] ?? '';
if ( $value === '' || $value === null || $value === false ) continue;
?>
<div class="property-fact"><svg class="icon" aria-hidden="true" width="18" height="18"><use href="<?php echo esc_url( get_stylesheet_directory_uri() . '/logos-icons/icons.svg#icon-home' ); ?>"></use></svg><span class="fact-label"><?php echo esc_html( $label ); ?></span><span class="fact-value"><?php echo esc_html( array( 'unknown'=>'Not verified', 'yes'=>'Eligible', 'no'=>'Not eligible', 'partly'=>'Partly furnished', 'owner'=>'Owner occupied' )[$value] ?? ucfirst( (string) $value ) ); ?></span></div>
<?php endforeach; endif; ?>
<!-- =========================
                           4) OTHER TYPES (multiple bedroom types) — row of numeric pills
                      ========================== -->
                      <?php if ( ! empty( $key_other_beds ) || ( $resale_unit && count( $GLOBALS['pera_resale_preview_rows'] ) > 1 ) ) : ?>
                        <div class="property-fact">
                          <svg class="icon" aria-hidden="true" width="18" height="18">
                            <use href="<?php echo esc_url( get_stylesheet_directory_uri() . '/logos-icons/icons.svg#icon-bed' ); ?>"></use>
                          </svg>
                          <span class="fact-label"><?php echo esc_html( pera_ml_ui( 'Other types', 'theme.template.single_property.other_types' ) ); ?></span>
                          <span class="fact-value">
                            <span class="fact-pills fact-pills--row">
                              <?php foreach ( $key_other_beds as $beds_int ) : ?>
                                <a class="pill pill--outline" href="<?php echo esc_url( add_query_arg( 'unit_key', $beds_int, pera_ml_url( get_permalink( $property_id ) ) ) ); ?>"><?php echo esc_html( $beds_int ); ?></a>
                              <?php endforeach; ?>
                            </span>
                          </span>
                        </div>
                        <?php endif; ?>
                        
                        <?php if ( $resale_unit || ( $is_project && ! $is_resale ) ) : ?>
                        <!-- =========================
                             5) UNITS (projects only)
                        ========================== -->
                        <?php if ( $number_of_units > 0 ) : ?>
                          <div class="property-fact">
                            <svg class="icon" aria-hidden="true" width="18" height="18">
                              <use href="<?php echo esc_url( get_stylesheet_directory_uri() . '/logos-icons/icons.svg#icon-building' ); ?>"></use>
                            </svg>
                            <span class="fact-label"><?php echo esc_html( pera_ml_ui( 'Units', 'theme.template.single_property.units' ) ); ?></span>
                            <span class="fact-value"><?php echo esc_html( number_format_i18n( $number_of_units ) ); ?></span>
                          </div>
                        <?php endif; ?>
                      
                      
            
                      <!-- =========================
                           5) COMPOUND SIZE (projects only)
                      ========================== -->
                      <?php if ( $compound_size > 0 ) : ?>
                        <div class="property-fact">
                          <svg class="icon" aria-hidden="true" width="18" height="18">
                            <use href="<?php echo esc_url( get_stylesheet_directory_uri() . '/logos-icons/icons.svg#icon-layout-grid' ); ?>"></use>
                          </svg>
                          <span class="fact-label"><?php echo esc_html( pera_ml_ui( 'Compound size', 'theme.template.single_property.compound_size' ) ); ?></span>
                          <span class="fact-value"><?php echo esc_html( number_format_i18n( $compound_size ) ); ?> m²</span>
                        </div>
                      <?php endif; ?>
            
                    <?php endif; ?>
            
            
                    <!-- =========================
                         District (resales + projects)
                    ========================== -->
                    <?php if ( $district_term ) : ?>
                      <div class="property-fact">
                        <svg class="icon" aria-hidden="true" width="18" height="18">
                          <use href="<?php echo esc_url( get_stylesheet_directory_uri() . '/logos-icons/icons.svg#icon-map' ); ?>"></use>
                        </svg>
                        <span class="fact-label"><?php echo esc_html( pera_ml_ui( 'District', 'theme.template.single_property.district' ) ); ?></span>
                        <span class="fact-value"><?php echo esc_html( ( function_exists( 'pera_ml_term' ) ? pera_ml_term( $district_term ) : $district_term->name ) ); ?></span>
                      </div>
                    <?php endif; ?>
            
                    <!-- =========================
                         Status (resales + projects)
                    ========================== -->
                    <?php if ( $ready_label ) : ?>
                      <div class="property-fact">
                        <svg class="icon" aria-hidden="true" width="18" height="18">
                          <use href="<?php echo esc_url( get_stylesheet_directory_uri() . '/logos-icons/icons.svg#icon-door-open' ); ?>"></use>
                        </svg>
                        <span class="fact-label"><?php echo esc_html( pera_ml_ui( 'Status', 'theme.template.single_property.status' ) ); ?></span>
                        <span class="fact-value"><?php echo esc_html( $ready_label ); ?></span>
                      </div>
                    <?php endif; ?>
            
                  </div><!-- .property-facts -->
                </div><!-- .card-shell -->

                <?php if ( $is_villa_property ) : ?>
                  <div class="card-shell card-shell--premium villa-explore-links">
                    <h3><?php echo esc_html( pera_ml_ui( 'Explore More Villas', 'theme.template.single_property.explore_more_villas' ) ); ?></h3>
                    <p class="text-soft"><?php echo esc_html( pera_ml_ui( 'Looking for similar properties? Browse our collection of villas for sale in Istanbul or learn more about Istanbul\'s leading villa communities.', 'theme.template.single_property.looking_for_similar_properties_browse_our_collection_of_villas_for_sale_' ) ); ?></p>
                    <div class="card-meta-row villa-explore-links__actions">
                      <a class="btn btn--solid btn--blue" href="<?php echo esc_url( $villa_archive_url ); ?>"><?php echo esc_html( pera_ml_ui( 'Explore More Villas in Istanbul', 'theme.template.single_property.explore_more_villas_in_istanbul' ) ); ?></a>
                      <a class="btn btn--ghost btn--green" href="<?php echo esc_url( function_exists( 'pera_ml_url' ) ? pera_ml_url( home_url( '/a-guide-to-istanbuls-villa-communities-where-to-find-luxury-and-space_52516/' ) ) : home_url( '/a-guide-to-istanbuls-villa-communities-where-to-find-luxury-and-space_52516/' ) ); ?>"><?php echo esc_html( pera_ml_ui( 'Villa Area Guide', 'theme.template.single_property.villa_area_guide' ) ); ?></a>
                    </div>
                  </div><!-- .villa-explore-links -->
                <?php endif; ?>
            
            </aside>
            <?php endif; ?>


  </div><!-- /.grid-2 -->

  <!-- TAGS (FULL-WIDTH UNDER BOTH COLUMNS) -->
  <?php if ( ! empty( $property_tags ) && ! is_wp_error( $property_tags ) ) : ?>

    <div class="grid-2--tight mt-sm" style="align-items:start;">
      <!-- LEFT: TAGS -->
      <div>
        <?php foreach ( $property_tags as $tag ) :
          $tag_link = get_term_link( $tag );
          ?>
          <?php if ( ! is_wp_error( $tag_link ) && $tag_link ) : ?>
            <a class="pill pill--green" href="<?php echo esc_url( $tag_link ); ?>">
              <?php echo esc_html( pera_get_term_short_label( $tag ) ); ?>
            </a>
          <?php else : ?>
            <span class="pill pill--green"><?php echo esc_html( pera_get_term_short_label( $tag ) ); ?></span>
          <?php endif; ?>
        <?php endforeach; ?>
      </div>

      <!-- RIGHT: META -->
      <div class="text-soft text-xs">
        <?php $updated_date = pera_ml_format_property_date( get_post_modified_time( 'U', true, $property_id ) ); ?>
        <?php echo esc_html( pera_ml_ui( 'This listing was last updated on', 'theme.template.single_property.last_updated_label' ) ); ?> <?php echo esc_html( $updated_date ); ?>.
        <?php echo esc_html( pera_ml_ui( 'Ref:', 'theme.template.single_property.reference_label' ) ); ?> <?php echo esc_html( $property_id ); ?>
      </div>
    </div>

  <?php endif; ?>

</section>


<!-- =====================================
   GALLERY (ANCHOR TARGET)
   ===================================== -->
<section class="section property-gallery" id="property-gallery">
  <div class="container">
    <?php
    $gallery_items = array();
    foreach ( $gallery_ids as $img_id ) {
      $img_id = absint( $img_id );
      if ( ! $img_id || ! wp_get_attachment_image_url( $img_id, 'full' ) ) {
        continue;
      }

      $alt_meta = trim( (string) get_post_meta( $img_id, '_wp_attachment_image_alt', true ) );
      $gallery_items[] = array(
        'id'  => $img_id,
        'alt' => $alt_meta !== '' ? $alt_meta : $title,
      );
    }

    $gallery_poster_url = $custom_video_poster_url ?: $hero_img_url;
    $gallery_main_image = $gallery_poster_url ? array(
      'id'  => $custom_video_poster_url && $hero_img_id ? $hero_img_id : 0,
      'url' => $gallery_poster_url,
      'alt' => $hero_img_alt,
    ) : array();
    $gallery_primary_video = $custom_video_url ? array(
      'type'  => 'video',
      'id'    => $custom_video_attachment_id,
      'url'   => $custom_video_url,
      'mime'  => $custom_video_mime_type,
      'label' => $custom_video_label,
    ) : array();
    $gallery_media_items = pera_property_gallery_media_items(
      $gallery_items,
      $gallery_main_image,
      $gallery_primary_video,
      $resale_unit ? array() : pera_latest_offers_get_rows( $property_id )
    );
    if ( $resale_unit ) {
      $video_id = absint( $resale_unit['video'] ?? 0 );
      if ( $video_id && get_post_mime_type( $video_id ) === 'video/mp4' && ! in_array( $video_id, array_column( $gallery_media_items, 'id' ) ) ) {
        $gallery_media_items[] = array( 'type'=>'video', 'id'=>$video_id, 'url'=>wp_get_attachment_url( $video_id ), 'mime'=>'video/mp4', 'label'=>'Apartment tour' );
      }
    }
    $has_gallery_video = in_array( 'video', array_column( $gallery_media_items, 'type' ), true );

    if ( ! empty( $gallery_media_items ) ) :
    ?>
      <div class="property-gallery__strip-shell">
        <button class="property-gallery__strip-nav property-gallery__strip-nav--prev" type="button" aria-label="<?php echo esc_attr( pera_ml_ui( 'Previous gallery item', 'theme.template.single_property.aria_label.previous_gallery_item' ) ); ?>" aria-controls="property-gallery-strip" hidden>
          <svg width="22" height="22" viewBox="0 0 24 24" aria-hidden="true" focusable="false">
            <use href="<?php echo esc_url( get_stylesheet_directory_uri() . '/logos-icons/icons.svg#icon-chevron-left' ); ?>"></use>
          </svg>
        </button>
        <div class="property-gallery__strip" id="property-gallery-strip" aria-label="<?php echo esc_attr( pera_ml_ui( 'Property photos', 'theme.template.single_property.aria_label.property_photos' ) ); ?>" role="list">
        <?php foreach ( $gallery_media_items as $gallery_item ) : ?>
          <?php if ( isset( $gallery_item['type'] ) && 'video' === $gallery_item['type'] ) :
            $is_primary_video = $custom_video_url && $gallery_item['id'] === $custom_video_attachment_id;
            $poster_url = $is_primary_video ? $custom_video_poster_url : $gallery_poster_url;
          ?>
            <div class="property-gallery__item property-gallery__item--video<?php echo $poster_url ? '' : ' property-gallery__item--video-fallback'; ?>" role="listitem">
              <button class="property-gallery__trigger property-gallery__video-trigger" type="button" data-gallery-type="video" data-gallery-src="<?php echo esc_url( $gallery_item['url'] ); ?>" data-gallery-mime="<?php echo esc_attr( $gallery_item['mime'] ); ?>" data-gallery-poster="<?php echo esc_url( $poster_url ); ?>"<?php if ( $is_primary_video ) : ?> data-gallery-primary-video<?php endif; ?> aria-label="<?php echo esc_attr( $gallery_item['label'] ); ?>">
                <?php if ( $poster_url ) : ?>
                  <img src="<?php echo esc_url( $poster_url ); ?>" alt="" loading="lazy" decoding="async">
                <?php endif; ?>
                <span class="property-gallery__play" aria-hidden="true">
                  <svg viewBox="0 0 24 24" focusable="false"><path d="M8 5v14l11-7z"></path></svg>
                </span>
                <span class="property-gallery__video-label"><?php echo esc_html( $gallery_item['label'] ); ?></span>
              </button>
            </div>
          <?php else :
          $img_id    = $gallery_item['id'];
          $alt_label = $gallery_item['alt'];
          // Resolve the full photograph's ratio before image loading, never the cropped card size.
          $dimensions = isset( $gallery_image_dimensions[ $img_id ] ) ? $gallery_image_dimensions[ $img_id ] : array();
          $valid_dimensions = static function ( $value ) {
            return is_array( $value ) && isset( $value['width'], $value['height'] )
              && is_numeric( $value['width'] ) && is_numeric( $value['height'] )
              && is_finite( (float) $value['width'] ) && is_finite( (float) $value['height'] )
              && (float) $value['width'] >= 1 && (float) $value['height'] >= 1
              && (float) $value['width'] < PHP_INT_MAX && (float) $value['height'] < PHP_INT_MAX;
          };
          if ( ! $valid_dimensions( $dimensions ) ) {
            $dimensions = wp_get_attachment_metadata( $img_id );
          }
          $image_ratio = $valid_dimensions( $dimensions )
            ? sprintf( '%d / %d', (int) $dimensions['width'], (int) $dimensions['height'] )
            : '4 / 3';
          $image_html = wp_get_attachment_image(
            $img_id,
            'full',
            false,
            array(
              'loading'  => 'lazy',
              'decoding' => 'async',
              'sizes'    => '(min-width: 1024px) 56vw, (min-width: 768px) 68vw, 82vw',
              'alt'      => $alt_label,
            )
          );
          if ( ! $image_html && ! empty( $gallery_item['url'] ) ) {
            $image_html = sprintf( '<img src="%s" alt="%s" loading="lazy" decoding="async">', esc_url( $gallery_item['url'] ), esc_attr( $alt_label ) );
          }
          if ( ! $image_html ) { continue; }
        ?>
          <div class="property-gallery__item property-gallery__item--image" role="listitem" style="<?php echo esc_attr( '--image-ratio: ' . $image_ratio . ';' ); ?>">
            <button class="property-gallery__trigger" type="button" data-gallery-type="image" data-gallery-src="<?php echo esc_url( $gallery_item['url'] ?? wp_get_attachment_image_url( $img_id, 'full' ) ); ?>" data-gallery-label="<?php echo esc_attr( $alt_label ); ?>" aria-label="<?php echo esc_attr( $alt_label ); ?>">
              <?php echo $image_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
            </button>
          </div>
          <?php endif; ?>
        <?php endforeach; ?>
        </div>
        <button class="property-gallery__strip-nav property-gallery__strip-nav--next" type="button" aria-label="<?php echo esc_attr( pera_ml_ui( 'Next gallery item', 'theme.template.single_property.aria_label.next_gallery_item' ) ); ?>" aria-controls="property-gallery-strip" hidden>
          <svg width="22" height="22" viewBox="0 0 24 24" aria-hidden="true" focusable="false">
            <use href="<?php echo esc_url( get_stylesheet_directory_uri() . '/logos-icons/icons.svg#icon-chevron-right' ); ?>"></use>
          </svg>
        </button>
      </div>
    <?php else :
      echo '<p class="text-soft" style="margin:0;">' . esc_html( pera_ml_ui( 'No gallery images available.', 'theme.template.single_property.no_gallery_images_available' ) ) . '</p>';
    endif;
    ?>
  </div><!-- /.container -->
</section>

<?php if ( $gallery_media_items ) : ?>
  <div class="lightbox" id="property-lightbox" role="dialog" aria-modal="true" aria-label="<?php echo esc_attr( pera_ml_ui( 'Property gallery', 'theme.template.single_property.aria_label.property_photos' ) ); ?>" aria-hidden="true">
    <div class="lightbox__backdrop" data-gallery-close></div>
    <div class="lightbox__content">
      <div class="lightbox__frame">
        <button class="lightbox__close" type="button" data-gallery-close aria-label="<?php echo esc_attr( pera_ml_ui( 'Close gallery', 'theme.template.single_property.aria_label.close_gallery' ) ); ?>"><span aria-hidden="true">&times;</span></button>
        <button class="lightbox__nav lightbox__nav--prev" type="button" data-gallery-prev aria-label="<?php echo esc_attr( pera_ml_ui( 'Previous image', 'theme.template.single_property.aria_label.previous_image' ) ); ?>"><span aria-hidden="true">&#8249;</span></button>
        <img class="lightbox__img" src="" alt="" hidden>
        <?php if ( $has_gallery_video ) : ?>
          <video class="lightbox__video" controls playsinline preload="metadata"<?php echo $custom_video_poster_url ? ' poster="' . esc_url( $custom_video_poster_url ) . '"' : ''; ?> hidden aria-label="<?php echo esc_attr( $custom_video_label ); ?>">
            <source<?php if ( $custom_video_url ) : ?> src="<?php echo esc_url( $custom_video_url ); ?>" type="<?php echo esc_attr( $custom_video_mime_type ); ?>"<?php endif; ?>>
          </video>
          <button class="lightbox__video-pause" type="button" aria-label="<?php echo esc_attr( pera_ml_ui( 'Pause apartment tour', 'theme.template.single_property.aria_label.pause_apartment_tour' ) ); ?>" hidden></button>
          <button class="lightbox__video-play" type="button" aria-label="<?php echo esc_attr( pera_ml_ui( 'Play apartment tour', 'theme.template.single_property.aria_label.play_apartment_tour' ) ); ?>" hidden>
            <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M8 5v14l11-7z"></path></svg>
          </button>
        <?php endif; ?>
        <button class="lightbox__nav lightbox__nav--next" type="button" data-gallery-next aria-label="<?php echo esc_attr( pera_ml_ui( 'Next image', 'theme.template.single_property.aria_label.next_image' ) ); ?>"><span aria-hidden="true">&#8250;</span></button>
        <p class="lightbox__caption" aria-live="polite"></p>
      </div>
    </div>
  </div>
<?php endif; ?>


<?php
/* ======================================================
   YOUTUBE / OEMBED VIDEO TOUR
   ====================================================== */
$yt_heading    = function_exists( 'get_field' ) ? (string) get_field( 'yt_heading', $property_id ) : '';
$yt_video      = function_exists( 'get_field' ) ? get_field( 'yt_video', $property_id ) : '';
$yt_embed_html = '';

if ( ! empty( $yt_video ) ) {
  $yt_video_raw = trim( (string) $yt_video );

  if ( filter_var( $yt_video_raw, FILTER_VALIDATE_URL ) ) {
    $yt_embed_html = wp_oembed_get( esc_url_raw( $yt_video_raw ) );
  }

  if ( empty( $yt_embed_html ) ) {
    $yt_embed_html = $yt_video_raw;
  }
}
?>

<?php if ( ! empty( $yt_embed_html ) ) : ?>
  <section class="section section-soft property-youtube-tour" id="property-video-tour">
    <div class="container">
      <header class="section-header">
        <h2><?php echo esc_html( $yt_heading ?: pera_ml_ui( 'Property Video Tour', 'theme.template.single_property.property_video_tour_heading' ) ); ?></h2>
        <p class="text-soft"><?php echo esc_html( pera_ml_ui( 'Take a closer look at this property and explore the layout, finishes and surrounding area in our video tour.', 'theme.template.single_property.take_a_closer_look_at_this_property_and_explore_the_layout_finishes_and_' ) ); ?></p>
      </header>

      <div class="card-shell property-youtube-tour__media">
        <?php
        echo wp_kses(
          $yt_embed_html,
          array(
            'iframe' => array(
              'src'             => true,
              'width'           => true,
              'height'          => true,
              'frameborder'     => true,
              'allow'           => true,
              'allowfullscreen' => true,
              'title'           => true,
              'loading'         => true,
              'referrerpolicy'  => true,
            ),
          )
        );
        ?>
      </div>
    </div>
  </section>
<?php endif; ?>


<!-- =====================================
  ABOUT + LOCATION
  ===================================== -->
<section class="section section-soft property-location" id="property-location">

  <?php
  $about_heading     = function_exists( 'get_field' ) ? (string) get_field( 'whats_special_heading', $property_id ) : '';
  $about_html        = function_exists( 'get_field' ) ? get_field( 'about_this_project', $property_id ) : '';
  $map               = function_exists( 'get_field' ) ? get_field( 'map', $property_id ) : null;

  $has_about     = ! empty( $about_html );
  $has_map       = is_array( $map ) && ( ! empty( $map['lat'] ) && ! empty( $map['lng'] ) );
  ?>

    <!-- Full-width description and facilities -->
    <?php if ( $has_about || $has_facilities ) : ?>
    <div class="property-location__main">
      <?php if ( $has_about ) : ?>
        <h2><?php echo esc_html( $about_heading ?: pera_ml_ui( 'About this project', 'theme.template.single_property.about_project_heading' ) ); ?></h2>
        <div class="property-location__about">
          <?php echo apply_filters( 'the_content', $about_html ); ?>
        </div>
      <?php endif; ?>

      <?php if ( $has_facilities ) : ?>
        <div class="property-facilities">
          <h3><?php echo esc_html( pera_ml_ui( 'Facilities', 'theme.template.single_property.facilities' ) ); ?></h3>
          <div class="property-facilities__pills">
            <?php foreach ( $facilities as $facility ) : ?>
              <span class="pill pill--green">
                <?php echo esc_html( $facility ); ?>
              </span>
            <?php endforeach; ?>
          </div>
        </div>
      <?php endif; ?>

    </div>

    <?php endif; ?>
    <?php get_template_part( 'parts/listing-location-panel', null, array( 'map' => $map, 'has_map' => $has_map ) ); ?>
</section>

  <section id="property-price-range" class="section section-soft property-price-range">
  <div class="container">
    <div class="property-pricing-advisors">
      <div class="property-pricing-advisors__pricing">
        <?php
        if ( function_exists( 'pera_v2_render_units_price_table' ) ) {
          pera_v2_render_units_price_table(
            $property_id,
            array(
              'wrap_section' => false,
            )
          );
        }
        ?>
      </div>

      <aside class="property-pricing-advisors__advisors" aria-label="<?php echo esc_attr( pera_ml_ui( 'Contact an agent', 'theme.template.single_property.aria_label.contact_an_agent' ) ); ?>">
        <?php
        $advisors = function_exists( 'get_field' ) ? get_field( 'advisors', $property_id ) : array();
        if ( ! is_array( $advisors ) ) {
          $advisors = array();
        }
        $selected_advisors = array();

        foreach ( $advisors as $advisor ) {
          $advisor_id = is_object( $advisor ) ? $advisor->ID : (int) $advisor;
          if ( ! $advisor_id ) {
            continue;
          }

          $is_advisor = function_exists( 'get_field' ) ? (bool) get_field( 'advisor', $advisor_id ) : false;
          if ( ! $is_advisor ) {
            continue;
          }

          $selected_advisors[] = $advisor_id;
        }

        $selected_advisors = array_values( array_unique( $selected_advisors ) );
        $selected_advisors = array_slice( $selected_advisors, 0, 2 );

        if ( empty( $selected_advisors ) ) {
          $advisors_query = new WP_Query(
            array(
              'post_type'      => 'team',
              'posts_per_page' => 2,
              'orderby'        => 'rand',
              'post_status'    => 'publish',
              'meta_query'     => array(
                array(
                  'key'   => 'advisor',
                  'value' => '1',
                ),
              ),
            )
          );

          if ( $advisors_query->have_posts() ) {
            $selected_advisors = wp_list_pluck( $advisors_query->posts, 'ID' );
          }

          wp_reset_postdata();
        }

        if ( ! empty( $selected_advisors ) ) :
        ?>
          <div class="card-shell">
            <header class="section-header">
              <h3><?php echo esc_html( pera_ml_ui( 'Contact an agent', 'theme.template.single_property.contact_an_agent' ) ); ?></h3>
              <p><?php echo esc_html( pera_ml_ui( 'Message us on WhatsApp for availability, pricing, and floor plans.', 'theme.template.single_property.message_us_on_whatsapp_for_availability_pricing_and_floor_plans' ) ); ?></p>
            </header>

            <div class="property-pricing-advisors__list">
              <?php foreach ( $selected_advisors as $advisor_id ) : ?>
              <?php
              $name_field = function_exists( 'get_field' ) ? get_field( 'name', $advisor_id ) : '';
              $name       = $name_field ? $name_field : get_the_title( $advisor_id );
              // Pera ML translates only the Team-owned position; identity and
              // contact fields below remain canonical and selection is complete.
              $position   = function_exists( 'get_field' ) ? get_field( 'position', $advisor_id ) : '';
              $photo      = function_exists( 'get_field' ) ? get_field( 'photo', $advisor_id ) : '';
              $number     = function_exists( 'get_field' ) ? get_field( 'number', $advisor_id ) : '';
              $number_raw = is_string( $number ) ? trim( $number ) : '';
              $number_digits = $number_raw ? preg_replace( '/\D+/', '', $number_raw ) : '';
              $photo_id   = '';

              if ( is_array( $photo ) && ! empty( $photo['ID'] ) ) {
                $photo_id = (int) $photo['ID'];
              } elseif ( is_numeric( $photo ) ) {
                $photo_id = (int) $photo;
              }
              ?>

              <div class="advisor-row">
                <div class="advisor-row__media">
                  <?php
                  if ( $photo_id ) {
                    echo wp_get_attachment_image(
                      $photo_id,
                      'thumbnail',
                      false,
                      array(
                        'class'   => 'advisor-row__image',
                        'loading' => 'lazy',
                        'alt'     => esc_attr( $name ),
                      )
                    );
                  } else {
                    ?>
                    <div class="advisor-row__image advisor-row__image--placeholder"></div>
                    <?php
                  }
                  ?>
                </div>
                <div class="advisor-row__body">
                  <div class="advisor-row__name"><?php echo esc_html( $name ); ?></div>
                  <?php if ( $position ) : ?>
                    <div class="advisor-row__position text-sm"><?php echo esc_html( $position ); ?></div>
                  <?php endif; ?>
                  <?php
                  $wa_href = '';
                  if ( $number_digits ) {
                    $listing_id    = get_the_ID();
                    $listing_title = get_the_title();
                    $wa_message    = sprintf(
                      pera_ml_ui( 'Hello I\'d like more info on listing %1$s %2$s', 'theme.template.single_property.advisor_whatsapp_message' ),
                      $listing_id,
                      $listing_title
                    );
                    $wa_href       = pera_get_whatsapp_url( $wa_message . ' ' . get_permalink( $listing_id ) );
                  } elseif ( isset( $wa_url ) && ! empty( $wa_url ) ) {
                    $wa_href = $wa_url;
                  }
                  if ( $wa_href ) :
                    ?>
                    <div class="inline-row pill pill--green glass--pill glass--compact">
                      <a
                        class="advisor-row__wa"
                        href="<?php echo esc_url( $wa_href ); ?>"
                        target="_blank"
                        rel="noopener"
                        data-whatsapp="1"
                        data-whatsapp-type="agent_card"
                        data-track-channel="whatsapp"
                        data-track-intent="high"
                        data-track-source="template"
                        data-track-context="property_agent_card"
                        data-track-ga4-event="whatsapp_click"
                        data-track-crm-event="whatsapp_click"
                      >
                        <svg class="icon" aria-hidden="true">
                          <use href="<?php echo esc_url( get_stylesheet_directory_uri() . '/logos-icons/icons.svg#icon-whatsapp' ); ?>"></use>
                        </svg>
                        <?php echo esc_html( pera_ml_ui( 'Contact', 'theme.template.single_property.contact' ) ); ?>
                      </a>
                    </div>
                  <?php endif; ?>
                </div>
              </div>
            <?php endforeach; ?>
            </div>
          </div>
        <?php endif; ?>
      </aside>
    </div>
  </div>
</section>

<?php if ( $has_property_editorial_content ) : ?>
<section class="section section-soft property-editorial-content" id="property-editorial-content">
  <div class="container">
    <div class="grid-2--tight property-editorial-grid">

      <?php if ( $has_property_editorial_intro_card ) : ?>
        <div class="card-shell property-editorial-card">
          <h2><?php echo esc_html( pera_ml_ui( 'Why this property?', 'theme.template.single_property.why_this_property' ) ); ?></h2>

          <?php if ( $has_property_editorial_intro ) : ?>
            <div>
              <?php echo wp_kses_post( wpautop( $property_editorial_intro ) ); ?>
            </div>
          <?php endif; ?>

          <?php if ( ! empty( $property_highlights_items ) ) : ?>
            <ul class="checklist">
              <?php foreach ( $property_highlights_items as $highlight_item ) : ?>
                <li><?php echo esc_html( $highlight_item ); ?></li>
              <?php endforeach; ?>
            </ul>
          <?php endif; ?>

          <?php if ( ! empty( $property_key_advantages_items ) ) : ?>
            <div>
              <h3><?php echo esc_html( pera_ml_ui( 'Key advantages', 'theme.template.single_property.key_advantages' ) ); ?></h3>
              <div class="property-facilities__pills">
                <?php foreach ( $property_key_advantages_items as $advantage_item ) : ?>
                  <span class="pill pill--green"><?php echo esc_html( $advantage_item ); ?></span>
                <?php endforeach; ?>
              </div>
            </div>
          <?php endif; ?>

          <?php if ( ! empty( $target_buyer_type_items ) ) : ?>
            <div>
              <h3><?php echo esc_html( pera_ml_ui( 'Suitable for', 'theme.template.single_property.suitable_for' ) ); ?></h3>
              <div class="property-facilities__pills">
                <?php foreach ( $target_buyer_type_items as $buyer_type_item ) : ?>
                  <span class="pill pill--green"><?php echo esc_html( $buyer_type_item ); ?></span>
                <?php endforeach; ?>
              </div>
            </div>
          <?php endif; ?>
        </div>
      <?php endif; ?>

      <?php if ( $has_property_district_analysis ) : ?>
        <div class="card-shell property-editorial-card">
          <h2><?php echo esc_html( pera_ml_ui( 'Location and district analysis', 'theme.template.single_property.location_and_district_analysis' ) ); ?></h2>
          <div>
            <?php echo wp_kses_post( wpautop( $property_district_analysis ) ); ?>
          </div>
        </div>
      <?php endif; ?>

      <?php if ( $has_property_investment_potential || $has_estimated_rental_yield ) : ?>
        <div class="card-shell property-editorial-card">
          <h2><?php echo esc_html( pera_ml_ui( 'Investment and rental potential', 'theme.template.single_property.investment_and_rental_potential' ) ); ?></h2>

          <?php if ( $has_property_investment_potential ) : ?>
            <div>
              <?php echo wp_kses_post( wpautop( $property_investment_potential ) ); ?>
            </div>
          <?php endif; ?>

          <?php if ( $has_estimated_rental_yield ) : ?>
            <p><strong><?php echo esc_html( pera_ml_ui( 'Indicative rental yield:', 'theme.template.single_property.indicative_rental_yield' ) ); ?></strong> <?php echo esc_html( $estimated_rental_yield ); ?></p>
          

          <p class="text-soft">
            <?php echo esc_html( pera_ml_ui( 'Rental figures are indicative only and are not a guaranteed return.', 'theme.template.single_property.rental_figures_are_indicative_only_and_are_not_a_guaranteed_return' ) ); ?>
          </p>
          <?php endif; ?>
        </div>
      <?php endif; ?>

      <?php if ( $has_property_buyer_suitability ) : ?>
        <div class="card-shell property-editorial-card">
          <h2><?php echo esc_html( pera_ml_ui( 'Who this property is suitable for', 'theme.template.single_property.who_this_property_is_suitable_for' ) ); ?></h2>
          <div>
            <?php echo wp_kses_post( wpautop( $property_buyer_suitability ) ); ?>
          </div>
        </div>
      <?php endif; ?>

      <?php if ( $has_property_developer_profile ) : ?>
        <div class="card-shell property-editorial-card">
          <h2><?php echo esc_html( pera_ml_ui( 'Developer and construction credibility', 'theme.template.single_property.developer_and_construction_credibility' ) ); ?></h2>
          <div>
            <?php echo wp_kses_post( wpautop( $property_developer_profile ) ); ?>
          </div>
        </div>
      <?php endif; ?>

      <?php if ( ! empty( $property_faq_items ) ) : ?>
        <div class="card-shell property-editorial-card property-editorial-card--wide">
          <h2><?php echo esc_html( pera_ml_ui( 'Property questions', 'theme.template.single_property.property_questions' ) ); ?></h2>

          <div class="faq-accordion">
            <?php foreach ( $property_faq_items as $faq_index => $faq_item ) : ?>
              <details class="faq-item" <?php echo 0 === (int) $faq_index ? 'open' : ''; ?>>
                <summary><?php echo esc_html( $faq_item['question'] ); ?></summary>
                <div class="faq-answer">
                  <?php echo wp_kses_post( wpautop( $faq_item['answer'] ) ); ?>
                </div>
              </details>
            <?php endforeach; ?>
          </div>
        </div>
      <?php endif; ?>

    </div>
  </div>
</section>
<?php endif; ?>


<?php if ( $has_floor_plans ) : ?>
<section class="section section-soft property-floor-plans" id="property-floor-plans">
  <div class="container">

    <h2><?php echo esc_html( $floor_plans_heading ?: pera_ml_ui( 'Floor plans', 'theme.template.single_property.floor_plans_heading' ) ); ?></h2>

    <?php if ( ! empty( $floor_plans_text ) ) : ?>
      <div class="property-floor-plans__intro text-soft">
        <?php echo apply_filters( 'the_content', $floor_plans_text ); ?>
      </div>
    <?php endif; ?>

    <?php if ( ! empty( $floor_plan_items ) ) : ?>

      <div class="media-grid property-floor-plans__grid">
        <?php foreach ( $floor_plan_items as $img ) :

          $img_id  = (int) $img['ID'];
          $full    = wp_get_attachment_image_url( $img_id, 'full' );
          if ( ! $full ) { continue; }

          $alt     = get_post_meta( $img_id, '_wp_attachment_image_alt', true );
          $alt     = $alt ? $alt : $title;

          $caption = wp_get_attachment_caption( $img_id );
          ?>
          <a
              class="media-grid__item card-shell"
              href="<?php echo esc_url( $full ); ?>"
              aria-label="<?php echo esc_attr( $alt ); ?>"
              target="_blank"
              rel="noopener"
            >

              <?php
                echo wp_get_attachment_image(
                  $img_id,
                  'pera-card',
                  false,
                  array(
                    'loading'  => 'lazy',
                    'decoding' => 'async',
                    'alt'      => $alt,
                  )
                );
              ?>
            </a>

        <?php endforeach; ?>
      </div>

    <?php else : ?>

      <p class="text-soft" style="margin:0;"><?php echo esc_html( pera_ml_ui( 'Floor plans are available on request.', 'theme.template.single_property.floor_plans_are_available_on_request' ) ); ?></p>

    <?php endif; ?>

  </div>
</section>
<?php endif; ?>





<!-- =====================================
   ENQUIRY
   ===================================== -->
<section class="section section-soft">
  <div class="content-panel-box">

    <!-- Top panel (2-col) -->
    <div class="content-panel-grid">

      <!-- LEFT: copy + checklist -->
      <div>
        <header class="section-header mb-sm">
          <h2><?php echo esc_html( $hero_heading ); ?></h2>
          <p class="mb-sm"><?php echo esc_html( $hero_intro ); ?></p>
        </header>

        <ul class="checklist mb-md checklist--circle">
          <li>
            <?php echo esc_html( pera_ml_ui( 'Reliable, data-driven advice.', 'theme.template.single_property.reliable_data_driven_advice' ) ); ?>
          </li>
          <li>
            <?php echo esc_html( pera_ml_ui( 'On-the-ground Istanbul expertise.', 'theme.template.single_property.on_the_ground_istanbul_expertise' ) ); ?>
          </li>
          <li>
            <?php echo esc_html( pera_ml_ui( 'Multi-lingual support.', 'theme.template.single_property.multi_lingual_support' ) ); ?>
          </li>
        </ul>
      </div>

      <!-- RIGHT: media CTA -->
    <div class="media-frame media-frame--image-fill media-frame--cta">
      <div class="media-frame__bg">
          <?php
            // Match the owner's location CTA to this listing's assigned district.
            // Preserve the existing illustration when a district has no usable image.
            $owner_cta_image_id = 0;
            if ( $district_term instanceof WP_Term ) {
              if ( function_exists( 'get_field' ) ) {
                $district_image = get_field( 'district_image', 'district_' . $district_term->term_id );
                if ( is_array( $district_image ) ) {
                  $owner_cta_image_id = absint( $district_image['ID'] ?? $district_image['id'] ?? 0 );
                } elseif ( is_numeric( $district_image ) ) {
                  $owner_cta_image_id = absint( $district_image );
                }
              }
              if ( ! $owner_cta_image_id && function_exists( 'pera_get_term_featured_image_id' ) ) {
                $owner_cta_image_id = absint( pera_get_term_featured_image_id( (int) $district_term->term_id, 'district' ) );
              }
            }
            if ( ! $owner_cta_image_id || ! wp_get_attachment_image_url( $owner_cta_image_id, 'pera-card' ) ) {
              $owner_cta_image_id = 55686;
            }
            echo wp_get_attachment_image(
              $owner_cta_image_id,
              'pera-card',
              false,
              array(
                'class'    => 'media-frame__bg-img',
                'loading'  => 'lazy',
                'decoding' => 'async',
                'alt'      => $owner_cta_image_id === 55686
                  ? 'Illustration of an Istanbul neighbourhood'
                  : sprintf( 'View of %s', (string) $district_term->name ),
              )
            );
          ?>
        </div>

        <div class="hero-overlay"></div>

        <div class="hero-content section--center">
          <?php
            $owner_cta_project_name = trim( wp_strip_all_tags( $project_name ) );
            if ( $is_resale && '' !== $owner_cta_project_name ) {
              $owner_cta_heading = sprintf(
                pera_ml_ui( 'Own a property in %s?', 'theme.template.single_property.owner_cta_project_heading' ),
                $owner_cta_project_name
              );
            } else {
              $owner_cta_heading = pera_ml_ui( 'Own a property in Istanbul?', 'theme.template.single_property.owner_cta_fallback_heading' );
            }
          ?>
          <h3 class="text-light"><?php echo esc_html( $owner_cta_heading ); ?></h3>
          <p class="text-light">
            <?php echo esc_html( pera_ml_ui( 'Sell or rent it with Pera Property.', 'theme.template.single_property.owner_cta_copy' ) ); ?>
          </p>

          <div class="hero-actions flex-center">
            <a href="<?php echo esc_url( function_exists( 'pera_ml_url' ) ? pera_ml_url( home_url( '/sell-your-istanbul-real-estate/' ) ) : home_url( '/sell-your-istanbul-real-estate/' ) ); ?>" class="btn btn--solid btn--blue">
              <?php echo esc_html( pera_ml_ui( 'Get a Free Valuation', 'theme.template.single_property.get_a_free_valuation' ) ); ?>
            </a>

            <a href="<?php echo esc_url( function_exists( 'pera_ml_url' ) ? pera_ml_url( home_url( '/rent-your-istanbul-real-estate/' ) ) : home_url( '/rent-your-istanbul-real-estate/' ) ); ?>" class="btn btn--solid btn--green">
              <?php echo esc_html( pera_ml_ui( 'Explore Property Management', 'theme.template.single_property.explore_property_management' ) ); ?>
            </a>

            <a
              href="<?php echo esc_url( pera_get_whatsapp_url( pera_ml_ui( 'Hello Pera Property, I\'d like to discuss Istanbul real estate.', 'theme.template.single_property.whatsapp_prefill' ) ) ); ?>"
              class="btn btn--solid btn--green"
              target="_blank"
              rel="noopener"
              data-whatsapp="1"
              data-whatsapp-type="property_detail_secondary"
              data-track-channel="whatsapp"
              data-track-intent="medium"
              data-track-source="template"
              data-track-context="property_detail"
              data-track-ga4-event="whatsapp_click"
              data-track-crm-event="whatsapp_click"
            >
              <?php echo esc_html( pera_ml_ui( 'Chat on WhatsApp', 'theme.template.single_property.chat_on_whatsapp' ) ); ?>
            </a>
          </div>
        </div>
      </div>

    </div><!-- /.content-panel-grid -->

    <hr class="content-panel-divider">

    <!-- Form: anchor starts at the Request full details heading. -->
    <div id="contact-form" tabindex="-1">
        <?php
          if ( $resale_unit ) { echo '<p>Private preview — enquiry submission disabled.</p>'; } else get_template_part(
            'parts/enquiry-form',
            null,
            array(
              'context'        => 'property',
              'heading'        => $form_heading,
              'intro'          => $form_intro,
              'submit_label'   => pera_ml_ui( 'Request details', 'theme.template.single_property.request_details' ),
              'form_context'   => 'property',
              'property_id'    => $property_id,
              'property_title' => $title,
              'property_url'   => $permalink,
            )
          );
        ?>

        <?php if ( isset( $_GET['sr_status'] ) && $_GET['sr_status'] === 'sent' ) : ?>
          <div class="form-success">
            <?php echo esc_html( pera_ml_ui( 'Thank you – we have received your details. A Pera consultant will contact you shortly.', 'theme.template.single_property.thank_you_we_have_received_your_details_a_pera_consultant_will_contact_y' ) ); ?>
          </div>
        <?php endif; ?>
    </div><!-- /#contact-form -->
  </div><!-- /.content-panel-box -->
</section>

    <!-- =====================================
   OTHER PROPERTIES IN THIS REGION
   ===================================== -->
<section class="section section-related-properties" aria-label="<?php echo esc_attr( pera_ml_ui( 'Other properties in this region', 'theme.template.single_property.aria_label.other_properties_in_this_region' ) ); ?>">
  <div class="container">

    <h2 class="section-title"><?php echo esc_html( pera_ml_ui( 'Other properties in this region', 'theme.template.single_property.other_properties_in_this_region' ) ); ?></h2>

    <?php
    $current_id = get_the_ID();

    // Region taxonomy (as per your card markup: region-*)
    $region_terms = get_the_terms( $current_id, 'region' );

    if ( ! empty( $region_terms ) && ! is_wp_error( $region_terms ) ) :

      $region_ids = wp_list_pluck( $region_terms, 'term_id' );

      $related = new WP_Query( array(
        'post_type'           => 'property',
        'posts_per_page'      => 4,
        'post_status'         => 'publish',
        'no_found_rows'       => true,
        'ignore_sticky_posts' => true,
        'post__not_in'        => array( $current_id ),
        'orderby'             => array( 'modified' => 'DESC', 'date' => 'DESC', 'ID' => 'DESC' ),
        'tax_query'           => array(
          array(
            'taxonomy' => 'region',
            'field'    => 'term_id',
            'terms'    => $region_ids,
          ),
        ),
      ) );

      if ( $related->have_posts() ) : ?>

        <div class="cards-slider cards-slider--sidebar">
          <div class="slider-track">

            <?php
            while ( $related->have_posts() ) :
              $related->the_post();

              // This is the critical part that makes the root element:
              // <article class="slider-card property-card ...">
              pera_render_property_card( array(
                'variant'       => 'sidebar',     // reuse the same card variant if you want identical styling
                'card_classes'  => 'slider-card', // ensures the <article> has slider-card on it
                'show_badges'   => true,
                'show_admin'    => true,
                'show_excerpt'  => true,
                'excerpt_words' => 18,
                'image_size'    => 'pera-card',
              ) );

            endwhile;

            wp_reset_postdata();
            ?>

          </div>
        </div>

      <?php else : ?>

        <p class="text-soft" style="margin:0;"><?php echo esc_html( pera_ml_ui( 'No other properties found in this region.', 'theme.template.single_property.no_other_properties_found_in_this_region' ) ); ?></p>

      <?php endif; ?>

    <?php else : ?>

      <p class="text-soft" style="margin:0;"><?php echo esc_html( pera_ml_ui( 'No region set for this property.', 'theme.template.single_property.no_region_set_for_this_property' ) ); ?></p>

    <?php endif; ?>

  </div>
</section>



<?php
/* ======================================================
   FURTHER READING (ACF Relationship → up to 4 posts)
   ====================================================== */
if ( $has_further_reading ) :

  $related_posts = new WP_Query( array(
    'post_type'           => 'post',
    'post__in'            => $post_ids,
    'orderby'             => 'post__in',
    'posts_per_page'      => 4,
    'ignore_sticky_posts' => true,
    'no_found_rows'       => true,
  ) );

  if ( $related_posts->have_posts() ) : ?>
    <section class="sidebar-block sidebar-block--related property-further-reading" id="property-further-reading">
      <div class="container">

        <div class="property-further-reading__head">
          <h2><?php echo esc_html( $further_reading_heading ?: pera_ml_ui( 'Further reading', 'theme.template.single_property.further_reading_heading' ) ); ?></h2>

          <?php if ( $further_reading_text ) : ?>
            <div class="text-soft property-further-reading__intro">
              <?php echo apply_filters( 'the_content', $further_reading_text ); ?>
            </div>
          <?php endif; ?>
        </div>

        <div class="cards-slider cards-slider--sidebar">
          <div class="slider-track">
            <?php
            while ( $related_posts->have_posts() ) :
              $related_posts->the_post();

              set_query_var( 'pera_post_card_args', array(
                'variant'       => 'sidebar',
                'card_classes'  => 'slider-card',
                'show_readmore' => false,
              ) );

              get_template_part( 'parts/post-card' );

            endwhile;

            set_query_var( 'pera_post_card_args', null );
            ?>
          </div>
        </div>

      </div>
    </section>
  <?php
  endif;

  wp_reset_postdata();

endif;
?>



<?php endwhile; ?>
<?php else : ?>

  <div class="container">
    <p><?php echo esc_html( pera_ml_ui( 'Listing not found.', 'theme.template.single_property.listing_not_found' ) ); ?></p>
  </div>

<?php endif; ?>

</main>






<?php get_footer(); ?>
