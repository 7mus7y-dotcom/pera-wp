<?php
/**
 * SEO helper functions used by templates.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

if ( ! function_exists( 'pera_get_property_archive_taxonomies' ) ) {
  /**
   * Canonical property archive taxonomy list shared by loader + SEO modules.
   *
   * Centralising this list keeps ownership/routing coherent across:
   * - module loading
   * - context detection
   * - canonical + robots handling
   */
  function pera_get_property_archive_taxonomies( bool $existing_only = true ): array {
    $taxonomies = array(
      'district',
      'region',
      'property_type',
      'property_tags',
      'special',
    );

    if ( ! $existing_only ) {
      return $taxonomies;
    }

    return array_values( array_filter( $taxonomies, 'taxonomy_exists' ) );
  }
}

if ( ! function_exists( 'pera_get_indexable_property_archive_taxonomies' ) ) {
  /**
   * Property archive taxonomies intended to be indexable SEO archive pages.
   */
  function pera_get_indexable_property_archive_taxonomies( bool $existing_only = true ): array {
    $taxonomies = array(
      'district',
      'region',
      'property_type',
      'property_tags',
    );

    if ( ! $existing_only ) {
      return $taxonomies;
    }

    return array_values( array_filter( $taxonomies, 'taxonomy_exists' ) );
  }
}

if ( ! function_exists( 'pera_get_property_taxonomy_archive_cta_taxonomies' ) ) {
  /**
   * Taxonomies that receive the contextual CTA below archive body content.
   *
   * The default list is intentionally limited to location/tag archive surfaces
   * whose archive copy reads as a property-search context.
   */
  function pera_get_property_taxonomy_archive_cta_taxonomies(): array {
    $taxonomies = array(
      'district',
      'region',
      'property_tags',
    );

    return apply_filters( 'pera_property_taxonomy_archive_cta_taxonomies', $taxonomies );
  }
}

if ( ! function_exists( 'pera_get_property_taxonomy_archive_cta_heading_exceptions' ) ) {
  /**
   * Slug-keyed heading exceptions for terms where "in {term}" is unnatural.
   */
  function pera_get_property_taxonomy_archive_cta_heading_exceptions(): array {
    $exceptions = array(
      'bosphorus'     => 'Looking for property on the Bosphorus?',
      'anatolia'      => 'Looking for property on Istanbul’s Asian side?',
      'media-highway' => 'Looking for property along Istanbul’s Media Highway?',
      'central-coast' => 'Looking for property on Istanbul’s central coast?',
      'golden-horn'   => 'Looking for property around the Golden Horn?',
      'old-city'      => 'Looking for property in Istanbul’s Old City?',
      'city-centre'   => 'Looking for property in Istanbul city centre?',
    );

    return apply_filters( 'pera_property_taxonomy_archive_cta_heading_exceptions', $exceptions );
  }
}

if ( ! function_exists( 'pera_get_property_taxonomy_archive_cta_heading' ) ) {
  /**
   * Build the contextual taxonomy archive CTA heading from the queried term.
   */
  function pera_get_property_taxonomy_archive_cta_heading( WP_Term $term ): string {
    $exceptions = pera_get_property_taxonomy_archive_cta_heading_exceptions();
    $slug       = sanitize_title( (string) $term->slug );

    $translated_exceptions = array(
      'bosphorus'     => pera_ml_ui( 'Looking for property on the Bosphorus?', 'theme.archive.taxonomy.cta_heading.bosphorus' ),
      'anatolia'      => pera_ml_ui( 'Looking for property on Istanbul’s Asian side?', 'theme.archive.taxonomy.cta_heading.anatolia' ),
      'media-highway' => pera_ml_ui( 'Looking for property along Istanbul’s Media Highway?', 'theme.archive.taxonomy.cta_heading.media_highway' ),
      'central-coast' => pera_ml_ui( 'Looking for property on Istanbul’s central coast?', 'theme.archive.taxonomy.cta_heading.central_coast' ),
      'golden-horn'   => pera_ml_ui( 'Looking for property around the Golden Horn?', 'theme.archive.taxonomy.cta_heading.golden_horn' ),
      'old-city'      => pera_ml_ui( 'Looking for property in Istanbul’s Old City?', 'theme.archive.taxonomy.cta_heading.old_city' ),
      'city-centre'   => pera_ml_ui( 'Looking for property in Istanbul city centre?', 'theme.archive.taxonomy.cta_heading.city_centre' ),
    );

    if ( isset( $exceptions[ $slug ], $translated_exceptions[ $slug ] ) && is_string( $exceptions[ $slug ] ) && trim( $exceptions[ $slug ] ) !== '' ) {
      $heading = $translated_exceptions[ $slug ];
    } else {
      $term_name = function_exists( 'pera_ml_term' ) ? pera_ml_term( $term, 'name' ) : $term->name;
      $heading = sprintf( pera_ml_ui( 'Looking for property in %s?', 'theme.archive.taxonomy.cta_heading' ), $term_name );
    }

    return (string) apply_filters( 'pera_property_taxonomy_archive_cta_heading', $heading, $term );
  }
}

if ( ! function_exists( 'pera_get_property_taxonomy_archive_cta_text' ) ) {
  /**
   * Build the contextual taxonomy archive CTA body text.
   */
  function pera_get_property_taxonomy_archive_cta_text( WP_Term $term ): string {
    $text = pera_ml_ui( 'Speak to Pera Property for current availability, suitable developments and advice based on your budget and requirements.', 'theme.archive.taxonomy.cta_text' );

    return (string) apply_filters( 'pera_property_taxonomy_archive_cta_text', $text, $term );
  }
}

if ( ! function_exists( 'pera_should_render_property_taxonomy_archive_cta' ) ) {
  /**
   * Determine whether the contextual taxonomy CTA should render for this request.
   */
  function pera_should_render_property_taxonomy_archive_cta( $term = null ): bool {
    if ( ! is_tax() || is_post_type_archive( 'property' ) ) {
      return false;
    }

    if ( ! ( $term instanceof WP_Term ) || is_wp_error( $term ) ) {
      return false;
    }

    $taxonomy = (string) $term->taxonomy;
    if ( $taxonomy === '' || ! taxonomy_exists( $taxonomy ) || ! is_object_in_taxonomy( 'property', $taxonomy ) ) {
      return false;
    }

    $supported_taxonomies = pera_get_property_taxonomy_archive_cta_taxonomies();
    if ( ! in_array( $taxonomy, $supported_taxonomies, true ) ) {
      return false;
    }

    return (bool) apply_filters( 'pera_should_render_property_taxonomy_archive_cta', true, $term );
  }
}

if ( ! function_exists( 'pera_is_property_archive_context' ) ) {
  /**
   * True when current request is owned by the property archive SEO module.
   */
  function pera_is_property_archive_context(): bool {
    $taxonomies = pera_get_property_archive_taxonomies();
    return is_post_type_archive( 'property' )
      || ( ! empty( $taxonomies ) && is_tax( $taxonomies ) );
  }
}

if ( ! function_exists( 'pera_get_district_archive_location_name' ) ) {
  function pera_get_district_archive_location_name( WP_Term $term ): string {
    $canonical_name = trim( (string) $term->name );

    if ( $canonical_name === '' ) {
      return 'Istanbul';
    }

    $normalized = function_exists( 'mb_strtolower' )
      ? mb_strtolower( $canonical_name, 'UTF-8' )
      : strtolower( $canonical_name );

    $name = function_exists( 'pera_ml_term' ) ? pera_ml_term( $term, 'name' ) : $canonical_name;

    if ( in_array( $normalized, array( 'istanbul', 'i̇stanbul' ), true ) ) {
      return $name;
    }

    return $name . ', Istanbul';
  }
}

if ( ! function_exists( 'pera_get_district_archive_heading' ) ) {
  function pera_get_district_archive_heading( WP_Term $term ): string {
    $name = function_exists( 'pera_ml_term' ) ? pera_ml_term( $term, 'name' ) : $term->name;
    $canonical_name = trim( (string) $term->name );
    $normalized = function_exists( 'mb_strtolower' ) ? mb_strtolower( $canonical_name, 'UTF-8' ) : strtolower( $canonical_name );
    if ( $canonical_name === '' || in_array( $normalized, array( 'istanbul', 'i̇stanbul' ), true ) ) {
      return pera_ml_ui( 'Property for sale in Istanbul', 'theme.archive.taxonomy.property_for_sale_in_istanbul' );
    }
    return sprintf( pera_ml_ui( 'Property for sale in %s, Istanbul', 'theme.archive.taxonomy.property_for_sale_in_term_istanbul' ), $name );
  }
}

if ( ! function_exists( 'pera_get_district_archive_title' ) ) {
  function pera_get_district_archive_title( WP_Term $term ): string {
    $location = pera_get_district_archive_location_name( $term );
    return sprintf( 'Property for sale in %s | Pera Property', $location );
  }
}

if ( ! function_exists( 'pera_get_region_archive_location_name' ) ) {
  function pera_get_region_archive_location_name( WP_Term $term ): string {
    $canonical_name = trim( (string) $term->name );

    if ( $canonical_name === '' ) {
      return 'Istanbul';
    }

    $normalized = function_exists( 'mb_strtolower' )
      ? mb_strtolower( $canonical_name, 'UTF-8' )
      : strtolower( $canonical_name );

    $name = function_exists( 'pera_ml_term' ) ? pera_ml_term( $term, 'name' ) : $canonical_name;

    if ( in_array( $normalized, array( 'istanbul', 'i̇stanbul' ), true ) ) {
      return $name;
    }

    return $name . ', Istanbul';
  }
}

if ( ! function_exists( 'pera_get_region_archive_heading' ) ) {
  function pera_get_region_archive_heading( WP_Term $term ): string {
    $name = function_exists( 'pera_ml_term' ) ? pera_ml_term( $term, 'name' ) : $term->name;
    $canonical_name = trim( (string) $term->name );
    $normalized = function_exists( 'mb_strtolower' ) ? mb_strtolower( $canonical_name, 'UTF-8' ) : strtolower( $canonical_name );
    if ( $canonical_name === '' || in_array( $normalized, array( 'istanbul', 'i̇stanbul' ), true ) ) {
      return pera_ml_ui( 'Property for sale in Istanbul', 'theme.archive.taxonomy.property_for_sale_in_istanbul' );
    }
    return sprintf( pera_ml_ui( 'Property for sale in %s, Istanbul', 'theme.archive.taxonomy.property_for_sale_in_term_istanbul' ), $name );
  }
}

if ( ! function_exists( 'pera_get_region_archive_title' ) ) {
  function pera_get_region_archive_title( WP_Term $term ): string {
    $location = pera_get_region_archive_location_name( $term );
    return sprintf( 'Property for sale in %s | Pera Property', $location );
  }
}

if ( ! function_exists( 'pera_get_property_tags_archive_heading' ) ) {
  function pera_get_property_tags_archive_heading( WP_Term $term ): string {
    $tag = trim( (string) $term->name );

    if ( $tag === '' ) {
      return 'Property for sale in Istanbul';
    }

    return sprintf( 'Property for sale in Istanbul - %s', $tag );
  }
}

if ( ! function_exists( 'pera_get_property_tags_archive_title' ) ) {
  function pera_get_property_tags_archive_title( WP_Term $term ): string {
    $tag = trim( (string) $term->name );

    if ( $tag === '' ) {
      return 'Property for sale in Istanbul | Pera Property';
    }

    return sprintf( 'Property for sale in Istanbul - %s | Pera Property', $tag );
  }
}

if ( ! function_exists( 'pera_seo_normalize_meta_text' ) ) {
  function pera_seo_normalize_meta_text( string $value ): string {
    $value = wp_strip_all_tags( $value );
    $value = preg_replace( '/\s+/u', ' ', $value );
    return trim( (string) $value );
  }
}

if ( ! function_exists( 'pera_get_property_archive_term_acf_field' ) ) {
  /**
   * Resolve an ACF term field safely across common ACF term reference formats.
   */
  function pera_get_property_archive_term_acf_field( WP_Term $term, string $field_name ): string {
    if ( ! function_exists( 'get_field' ) ) {
      return '';
    }

    $field_name = trim( $field_name );
    if ( $field_name === '' ) {
      return '';
    }

    $candidates = array(
      $term,
      $term->taxonomy . '_' . (int) $term->term_id,
      'term_' . (int) $term->term_id,
      (int) $term->term_id,
    );

    foreach ( $candidates as $candidate ) {
      // Select and hash the canonical raw value; translated ACF formatting must
      // not become the source for a second translation lookup.
      $value = get_field( $field_name, $candidate, false );
      // Use normalized text only as an emptiness check. The untranslated raw
      // value remains the source passed to Pera ML for source hashing.
      if ( is_string( $value ) && pera_seo_normalize_meta_text( $value ) !== '' ) {
        return $value;
      }
    }

    return '';
  }
}

if ( ! function_exists( 'pera_get_property_archive_term_manual_seo_title' ) ) {
  function pera_get_property_archive_term_manual_seo_title( WP_Term $term ): string {
    $manual = pera_get_property_archive_term_acf_field( $term, 'seo_title' );

    if ( $manual === '' ) $manual = (string) get_term_meta( $term->term_id, 'seo_title', true );
    if ( trim( $manual ) === '' ) return '';
    if ( function_exists( 'pera_ml_term_meta' ) ) $manual = (string) pera_ml_term_meta( $term, 'meta:seo_title', $manual );

    return pera_seo_normalize_meta_text( $manual );
  }
}

if ( ! function_exists( 'pera_get_property_archive_term_manual_meta_description' ) ) {
  function pera_get_property_archive_term_manual_meta_description( WP_Term $term ): string {
    $manual = pera_get_property_archive_term_acf_field( $term, 'seo_meta_description' );

    if ( $manual === '' ) $manual = (string) get_term_meta( $term->term_id, 'seo_meta_description', true );
    if ( trim( $manual ) === '' ) return '';
    if ( function_exists( 'pera_ml_term_meta' ) ) $manual = (string) pera_ml_term_meta( $term, 'meta:seo_meta_description', $manual );

    return pera_seo_normalize_meta_text( $manual );
  }
}

if ( ! function_exists( 'pera_get_property_archive_term_manual_heading' ) ) {
  /**
   * Manual visible archive H1 override for term archives.
   * Intentionally separate from SEO title so UI headings can differ from <title>.
   */
  function pera_get_property_archive_term_manual_heading( WP_Term $term ): string {
    $field_candidates = array(
      'archive_h1',
      'archive_heading',
      'h1_title',
      'display_title',
      'hero_title',
    );

    foreach ( $field_candidates as $field_name ) {
      $manual = pera_get_property_archive_term_acf_field( $term, $field_name );
      if ( $manual !== '' ) {
        $resolved = function_exists( 'pera_ml_term_meta' ) ? (string) pera_ml_term_meta( $term, 'meta:' . $field_name, $manual ) : $manual;
        return pera_seo_normalize_meta_text( $resolved );
      }
    }

    foreach ( $field_candidates as $field_name ) {
      $manual = (string) get_term_meta( $term->term_id, $field_name, true );
      if ( trim( $manual ) !== '' ) {
        $resolved = function_exists( 'pera_ml_term_meta' ) ? (string) pera_ml_term_meta( $term, 'meta:' . $field_name, $manual ) : $manual;
        return pera_seo_normalize_meta_text( $resolved );
      }
    }

    return '';
  }
}

if ( ! function_exists( 'pera_get_property_type_archive_heading' ) ) {
  function pera_get_property_type_archive_heading( WP_Term $term ): string {
    $name = trim( (string) $term->name );
    $slug = sanitize_title( (string) $term->slug );

    if ( in_array( $slug, array( 'apartment', 'apartments' ), true ) ) {
      return pera_ml_ui( 'Apartments for Sale in Istanbul', 'theme.archive.taxonomy.apartments_for_sale_in_istanbul' );
    }

    if ( in_array( $slug, array( 'villa', 'villas' ), true ) ) {
      return pera_ml_ui( 'Villas for Sale in Istanbul', 'theme.archive.taxonomy.villas_for_sale_in_istanbul' );
    }

    if ( $name !== '' ) {
      $translated_name = function_exists( 'pera_ml_term' ) ? pera_ml_term( $term, 'name' ) : $name;
      return sprintf( pera_ml_ui( '%s for Sale in Istanbul', 'theme.archive.taxonomy.term_for_sale_in_istanbul' ), $translated_name );
    }

    return pera_ml_ui( 'Property for sale in Istanbul', 'theme.archive.taxonomy.property_for_sale_in_istanbul' );
  }
}

if ( ! function_exists( 'pera_get_property_archive_term_excerpt_fallback' ) ) {
  /**
   * Existing term-description fallback chain for taxonomy archive meta descriptions.
   */
  function pera_get_property_archive_term_excerpt_fallback( WP_Term $term ): string {
    $value = (string) get_term_meta( $term->term_id, 'term_excerpt', true );
    if ( $value === '' ) $value = (string) get_term_meta( $term->term_id, 'excerpt', true );
    if ( $value === '' ) $value = (string) get_term_meta( $term->term_id, 'pera_term_excerpt', true );
    if ( $value === '' ) $value = (string) term_description( $term->term_id, $term->taxonomy );

    return pera_seo_normalize_meta_text( $value );
  }
}


if ( ! function_exists( 'pera_property_archive_human_label_from_term_name' ) ) {
  function pera_property_archive_human_label_from_term_name( string $name ): string {
    $name = pera_seo_normalize_meta_text( $name );

    if ( $name === '' ) {
      return '';
    }

    if ( function_exists( 'mb_convert_case' ) ) {
      return mb_convert_case( $name, MB_CASE_TITLE, 'UTF-8' );
    }

    return ucwords( strtolower( $name ) );
  }
}

if ( ! function_exists( 'pera_get_property_archive_generated_title' ) ) {
  function pera_get_property_archive_generated_title( WP_Term $term ): string {
    $name = pera_seo_normalize_meta_text( (string) $term->name );
    $taxonomy = (string) $term->taxonomy;

    if ( $taxonomy === 'district' ) {
      return pera_get_district_archive_title( $term );
    }

    if ( $taxonomy === 'region' ) {
      return pera_get_region_archive_title( $term );
    }

    if ( $taxonomy === 'property_tags' ) {
      return pera_get_property_tags_archive_title( $term );
    }

    if ( $taxonomy === 'property_type' ) {
      $label = pera_property_archive_human_label_from_term_name( $name );

      return $label !== ''
        ? sprintf( '%s for Sale in Istanbul | Pera Property', $label )
        : 'Property for sale in Istanbul | Pera Property';
    }

    if ( $taxonomy === 'bedrooms' ) {
      if ( $name !== '' ) {
        if ( preg_match( '/\d+/', $name, $matches ) ) {
          return sprintf( '%s bedroom property for sale in Istanbul | Pera Property', $matches[0] );
        }

        return sprintf( '%s bedroom property for sale in Istanbul | Pera Property', $name );
      }

      return 'Property for sale in Istanbul | Pera Property';
    }

    return '';
  }
}


if ( ! function_exists( 'pera_get_property_archive_generated_term_description' ) ) {
  function pera_get_property_archive_generated_term_description( WP_Term $term ): string {
    $taxonomy = (string) $term->taxonomy;
    $name     = pera_property_archive_human_label_from_term_name( (string) $term->name );

    if ( $taxonomy === 'property_type' ) {
      if ( $name !== '' ) {
        return sprintf(
          'Explore %s for sale in Istanbul with Pera Property. Discover verified listings and expert support for buyers and investors.',
          $name
        );
      }

      return pera_get_property_archive_generated_description();
    }

    if ( $taxonomy === 'district' || $taxonomy === 'region' || $taxonomy === 'property_tags' ) {
      $scope = $name !== '' ? $name : 'Istanbul';

      return sprintf(
        'Explore property for sale in %s, Istanbul with Pera Property. View verified listings and get local guidance for confident buying.',
        $scope
      );
    }

    return '';
  }
}

if ( ! function_exists( 'pera_get_property_archive_term_meta_description' ) ) {
  /** Shared precedence for the archive head and the read-only SEO audit. */
  function pera_get_property_archive_term_meta_description( WP_Term $term ): string {
    $manual = pera_get_property_archive_term_manual_meta_description( $term );
    if ( $manual !== '' ) {
      return $manual;
    }

    $fallback = pera_get_property_archive_term_excerpt_fallback( $term );
    return $fallback !== '' ? $fallback : pera_get_property_archive_generated_term_description( $term );
  }
}

if ( ! function_exists( 'pera_property_archive_paginated_meta_description' ) ) {
  /** Keep page one and empty (e.g. filtered/noindex) descriptions unchanged. */
  function pera_property_archive_paginated_meta_description( string $description, int $page ): string {
    if ( $description === '' || $page <= 1 ) {
      return $description;
    }

    $format = function_exists( 'pera_ml_ui' )
      ? pera_ml_ui( 'Page %1$d – %2$s', 'theme.seo.property_archive.paginated_description' )
      : 'Page %1$d – %2$s';
    return sprintf( $format, $page, $description );
  }
}

if ( ! function_exists( 'pera_get_property_archive_generated_description' ) ) {
  function pera_get_property_archive_generated_description(): string {
    return 'Browse property for sale in Istanbul, including apartments, villas and investment opportunities in Beşiktaş, Şişli, Kadıköy and prime districts.';
  }
}

if ( ! function_exists( 'pera_property_archive_is_filtered_request' ) ) {
  function pera_property_archive_is_filtered_request( ?array $query = null ): bool {
    $query = $query ?? $_GET;

    if ( ! pera_is_property_archive_context() ) {
      return false;
    }

    $filter_keys = array(
      's',
      'property_type',
      'district',
      'min_price',
      'max_price',
      'property_tags',
      'v2_beds',
      'completion_timeframe',
      'bedrooms',
      'sort',
      'region',
      'special',
	  'hide_sold',
    );

    foreach ( $filter_keys as $key ) {
      if ( ! isset( $query[ $key ] ) ) {
        continue;
      }

      $value = $query[ $key ];

      if ( is_array( $value ) ) {
        foreach ( $value as $item ) {
          if ( trim( (string) $item ) !== '' ) {
            return true;
          }
        }
      } else {
        if ( trim( (string) $value ) !== '' ) {
          return true;
        }
      }
    }

    return false;
  }
}

if ( ! function_exists( 'pera_property_archive_get_paged' ) ) {
  function pera_property_archive_get_paged(): int {
    $paged = (int) get_query_var( 'paged' );

    if ( $paged < 1 ) {
      $paged = (int) get_query_var( 'page' );
    }

    if ( $paged < 1 && isset( $_GET['paged'] ) ) {
      $paged = absint( $_GET['paged'] );
    }

    if ( $paged < 1 && isset( $_SERVER['REQUEST_URI'] ) ) {
      if ( preg_match( '~/page/(\d+)/?~', (string) $_SERVER['REQUEST_URI'], $m ) ) {
        $paged = (int) $m[1];
      }
    }

    return max( 1, $paged );
  }
}

if ( ! function_exists( 'pera_property_archive_canonical_url' ) ) {
  function pera_property_archive_canonical_url(): string {
    if ( ! pera_is_property_archive_context() ) {
      return '';
    }

    if ( function_exists( 'pera_property_archive_base_url' ) ) {
      $base = pera_property_archive_base_url();
    } else {
      if ( is_tax() ) {
        $qo = get_queried_object();
        $base = ( $qo instanceof WP_Term && ! is_wp_error( $qo ) ) ? get_term_link( $qo ) : '';
      } else {
        $base = get_post_type_archive_link( 'property' );
      }
    }

    if ( ! $base || is_wp_error( $base ) ) {
      return '';
    }

    $base = trailingslashit( (string) $base );
    $paged = pera_property_archive_get_paged();

    if ( $paged > 1 ) {
      return trailingslashit( $base . 'page/' . $paged );
    }

    return $base;
  }
}
