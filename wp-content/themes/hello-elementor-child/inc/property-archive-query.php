<?php
/**
 * Property archive query builder.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'pera_property_archive_page_window' ) ) {
	/**
	 * Return the query window for the archive's 11-item first page and 12-item later pages.
	 *
	 * @param int $paged Requested archive page.
	 * @return array{posts_per_page:int,offset:int}
	 */
	function pera_property_archive_page_window( int $paged ): array {
		$first_page_per_page = 11;
		$later_page_per_page = 12;
		$paged               = max( 1, $paged );

		return array(
			'posts_per_page' => 1 === $paged ? $first_page_per_page : $later_page_per_page,
			'offset'         => 1 === $paged ? 0 : $first_page_per_page + ( ( $paged - 2 ) * $later_page_per_page ),
		);
	}
}

if ( ! function_exists( 'pera_property_archive_total_pages' ) ) {
	/**
	 * Calculate page totals for an 11-item first page and 12-item later pages.
	 */
	function pera_property_archive_total_pages( int $found_posts ): int {
		$first_page_per_page = 11;
		$later_page_per_page = 12;
		$found_posts         = max( 0, $found_posts );

		if ( $found_posts <= $first_page_per_page ) {
			return 1;
		}

		return 1 + (int) ceil( ( $found_posts - $first_page_per_page ) / $later_page_per_page );
	}
}

if ( ! function_exists( 'pera_property_archive_position_offset' ) ) {
	/** Return the number of properties appearing before a page (the CTA is excluded). */
	function pera_property_archive_position_offset( int $paged ): int {
		$window = pera_property_archive_page_window( $paged );

		return (int) $window['offset'];
	}
}

/**
 * Only administrators who can edit other users' properties may search drafts.
 * Front-end admin-equivalent employees do not automatically receive this access.
 */
if ( ! function_exists( 'pera_property_archive_can_search_drafts' ) ) {
	function pera_property_archive_can_search_drafts(): bool {
		if ( ! is_user_logged_in() || ! current_user_can( 'manage_options' )
			|| ! function_exists( 'pera_is_frontend_admin_equivalent' ) || ! pera_is_frontend_admin_equivalent() ) {
			return false;
		}

		$property_type = get_post_type_object( 'property' );
		return $property_type && ! empty( $property_type->cap->edit_others_posts )
			&& current_user_can( $property_type->cap->edit_others_posts );
	}
}

/** A separate, user-bound nonce keeps draft lookup restricted to the archive UI. */
if ( ! function_exists( 'pera_property_archive_ajax_can_search_drafts' ) ) {
	function pera_property_archive_ajax_can_search_drafts( array $request ): bool {
		return ! array_key_exists( 'portfolio_post__in', $request )
			&& pera_property_archive_can_search_drafts()
			&& isset( $request['pera_draft_search_nonce'] )
			&& is_string( $request['pera_draft_search_nonce'] )
			&& (bool) wp_verify_nonce( wp_unslash( $request['pera_draft_search_nonce'] ), 'pera_property_draft_search' );
	}
}

if ( ! function_exists( 'pera_property_archive_normalize_completion_timeframe' ) ) {
	function pera_property_archive_normalize_completion_timeframe( $timeframe ): string {
		if ( ! is_string( $timeframe ) ) {
			return 'any';
		}

		$timeframe = sanitize_key( $timeframe );
		$allowed   = array( 'any', 'key_ready', 'within_6_months', 'within_12_months', 'within_24_months' );

		return in_array( $timeframe, $allowed, true ) ? $timeframe : 'any';
	}
}

if ( ! function_exists( 'pera_property_archive_completion_date_cutoff' ) ) {
	function pera_property_archive_completion_date_cutoff( string $timeframe, ?DateTimeImmutable $today = null ): ?string {
		$month_windows = array(
			'key_ready'       => 0,
			'within_6_months'  => 6,
			'within_12_months' => 12,
			'within_24_months' => 24,
		);
		if ( ! array_key_exists( $timeframe, $month_windows ) ) {
			return null;
		}

		$today       = $today ? $today->setTime( 0, 0 ) : new DateTimeImmutable( 'today', wp_timezone() );
		$month_start = $today->modify( 'first day of this month' )->modify( '+' . $month_windows[ $timeframe ] . ' months' );
		$day         = min( (int) $today->format( 'j' ), (int) $month_start->format( 't' ) );

		return $month_start
			->setDate( (int) $month_start->format( 'Y' ), (int) $month_start->format( 'n' ), $day )
			->format( 'Ymd' );
	}
}

if ( ! function_exists( 'pera_property_archive_filter_completion_date_where' ) ) {
	function pera_property_archive_filter_completion_date_where( string $where, $query ): string {
		if ( ! $query instanceof WP_Query ) {
			return $where;
		}

		$cutoff = $query->get( 'pera_completion_date_until' );
		if ( ! is_string( $cutoff ) || ! preg_match( '/^\d{8}$/', $cutoff ) ) {
			return $where;
		}

		global $wpdb;
		$meta_alias     = 'pera_completion_date_meta';
		$compact_value  = "REPLACE({$meta_alias}.meta_value, '-', '')";
		$year           = "CAST(SUBSTRING({$compact_value}, 1, 4) AS UNSIGNED)";
		$month          = "CAST(SUBSTRING({$compact_value}, 5, 2) AS UNSIGNED)";
		$day            = "CAST(SUBSTRING({$compact_value}, 7, 2) AS UNSIGNED)";
		$month_first    = "CONCAT(SUBSTRING({$compact_value}, 1, 4), '-', SUBSTRING({$compact_value}, 5, 2), '-01')";

		$where .= $wpdb->prepare(
			" AND EXISTS (
				SELECT 1
				FROM {$wpdb->postmeta} AS {$meta_alias}
				WHERE {$meta_alias}.post_id = {$wpdb->posts}.ID
					AND {$meta_alias}.meta_key = %s
					AND (
						{$meta_alias}.meta_value REGEXP '^[0-9]{8}$'
						OR {$meta_alias}.meta_value REGEXP '^[0-9]{4}-[0-9]{2}-[0-9]{2}$'
					)
					AND {$compact_value} REGEXP '^[0-9]{8}$'
					AND {$year} BETWEEN 1000 AND 9999
					AND {$month} BETWEEN 1 AND 12
					AND {$day} BETWEEN 1 AND DAY(LAST_DAY({$month_first}))
					AND {$compact_value} <= %s
			)",
			'completion_date',
			$cutoff
		);

		return $where;
	}
}
add_filter( 'posts_where', 'pera_property_archive_filter_completion_date_where', 10, 2 );

if ( ! function_exists( 'pera_property_archive_build_args_from_context' ) ) {
	function pera_property_archive_build_args_from_context( array $ctx, array $overrides = array() ): array {
		$paged                       = $ctx['paged'] ?? null;
		$current_district            = $ctx['current_district'] ?? null;
		$current_tag                 = $ctx['current_tag'] ?? null;
		$current_type                = $ctx['current_type'] ?? null;
		$selected_beds               = $ctx['selected_beds'] ?? null;
		$current_keyword             = $ctx['current_keyword'] ?? null;
		$current_keyword_is_post_id  = $ctx['current_keyword_is_post_id'] ?? null;
		$current_keyword_post_id     = $ctx['current_keyword_post_id'] ?? null;
		$taxonomy_context            = $ctx['taxonomy_context'] ?? null;
		$has_price_qs                = $ctx['has_price_qs'] ?? null;
		$qs_min                      = $ctx['qs_min'] ?? null;
		$qs_max                      = $ctx['qs_max'] ?? null;
		$hide_sold                   = ! empty( $ctx['hide_sold'] );
		$sort                        = isset($ctx['sort']) ? (string) $ctx['sort'] : 'date_desc';
		$completion_timeframe        = pera_property_archive_normalize_completion_timeframe( $ctx['completion_timeframe'] ?? 'any' );

		// Ensure these are defined (defensive)
		if ( ! isset( $paged ) ) {
			$paged = max( 1, (int) get_query_var( 'paged' ) );
			if ( get_query_var( 'page' ) ) {
				$paged = max( $paged, (int) get_query_var( 'page' ) );
			}
		}

		$normalize_taxonomy_slugs = static function ( $raw ): array {
			$decoded = array();
			if ( is_array( $raw ) ) {
				foreach ( $raw as $item ) {
					$decoded[] = rawurldecode( wp_unslash( (string) $item ) );
				}
			} elseif ( $raw !== null && $raw !== '' ) {
				$decoded[] = rawurldecode( wp_unslash( (string) $raw ) );
			}

			$flattened = array();
			foreach ( $decoded as $item ) {
				foreach ( explode( ',', (string) $item ) as $piece ) {
					$flattened[] = $piece;
				}
			}

			$out = array();
			foreach ( $flattened as $slug ) {
				$slug = sanitize_title( trim( (string) $slug ) );
				if ( $slug === '' || isset( $out[ $slug ] ) ) {
					continue;
				}
				$out[ $slug ] = true;
			}

			return array_keys( $out );
		};

		$current_district = $normalize_taxonomy_slugs( $current_district );
		$current_tag      = $normalize_taxonomy_slugs( $current_tag );
		$current_type     = isset($current_type) ? (string) $current_type : '';
		$selected_beds    = isset($selected_beds) ? (string) $selected_beds : '';
		$current_keyword  = isset($current_keyword) ? (string) $current_keyword : '';
		$taxonomy_context = isset( $taxonomy_context ) && is_array( $taxonomy_context ) ? $taxonomy_context : array();
		if ( isset( $taxonomy_context['taxonomy'] ) && is_array( $taxonomy_context['taxonomy'] ) ) {
			$taxonomy_context['taxonomy'] = reset( $taxonomy_context['taxonomy'] );
		}
		if ( ! isset( $taxonomy_context['taxonomy'] ) || is_array( $taxonomy_context['taxonomy'] ) ) {
			$taxonomy_context['taxonomy'] = '';
		}
		$taxonomy_context['taxonomy'] = (string) $taxonomy_context['taxonomy'];
		$taxonomy_context['term_id']  = isset( $taxonomy_context['term_id'] ) ? (int) $taxonomy_context['term_id'] : 0;

		$has_price_qs = isset($has_price_qs) ? (bool) $has_price_qs : false;
		$qs_min       = isset($qs_min) ? (int) $qs_min : 0;
		$qs_max       = isset($qs_max) ? (int) $qs_max : 0;

		$page_window = pera_property_archive_page_window( (int) $paged );

		// Only explicit archive keyword lookups may opt into draft results.
		// The SEO/schema caller and any other shared-query consumer stay published-only.
		$include_drafts = trim( $current_keyword ) !== ''
			&& true === ( $ctx['allow_draft_search'] ?? false )
			&& empty( $overrides['post__in'] )
			&& pera_property_archive_can_search_drafts();

		// Base args
		$args = array(
			'post_type'              => 'property',
			'post_status'            => $include_drafts ? array( 'publish', 'draft' ) : 'publish',
			'pera_mixed_archive_pagination' => true,
			'posts_per_page'         => $page_window['posts_per_page'],
			'paged'                  => $paged,
			'offset'                 => $page_window['offset'],
			'orderby'                => 'date',
			'order'                  => 'DESC',
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
		);

		if ( $include_drafts ) {
			// Do not retain privileged query results in the shared query-result cache.
			$args['cache_results'] = false;
		}

		// ------------------------------------------------------------
		// TAX QUERY
		// ------------------------------------------------------------
		$tax_query = array();

		// Taxonomy context (property term archives)
		if ( $taxonomy_context['taxonomy'] !== '' && $taxonomy_context['term_id'] > 0 ) {
			$tax_query[] = array(
				'taxonomy' => $taxonomy_context['taxonomy'],
				'field'    => 'term_id',
				'terms'    => array( (int) $taxonomy_context['term_id'] ),
			);
		}

		// District (multi)
		if ( ! empty( $current_district ) ) {
			$tax_query[] = array(
				'taxonomy' => 'district',
				'field'    => 'slug',
				'terms'    => $current_district,
				'operator' => 'IN',
			);
		}

		// Property type (single)
		if ( $current_type !== '' ) {
			$tax_query[] = array(
				'taxonomy' => 'property_type',
				'field'    => 'slug',
				'terms'    => $current_type,
			);
		}

		// Tags (multi)
		if ( ! empty( $current_tag ) ) {
			$tax_query[] = array(
				'taxonomy' => 'property_tags',
				'field'    => 'slug',
				'terms'    => $current_tag,
				'operator' => 'IN',
			);
		}

		if ( ! empty( $tax_query ) ) {
			$args['tax_query'] = array_merge( array( 'relation' => 'AND' ), $tax_query );
		}

		// ------------------------------------------------------------
		// META QUERY (V2)
		// ------------------------------------------------------------
		$meta_query = array();

		// Sold listings remain included by default. When requested, retain posts
		// with no status meta and posts whose checkbox does not contain "Sold out".
		if ( $hide_sold ) {
			$meta_query[] = array(
				'relation' => 'OR',
				array(
					'key'     => 'sold_out',
					'compare' => 'NOT EXISTS',
				),
				array(
					'key'     => 'sold_out',
					'value'   => 'Sold out',
					'compare' => 'NOT LIKE',
				),
			);
		}

		// V2 Beds filter (radio) -> v2_index_flat LIKE "|2|"
		if ( $selected_beds !== '' && preg_match( '/^\d+$/', $selected_beds ) ) {
			$b = (int) $selected_beds;

			$meta_query[] = array(
				'key'     => 'v2_index_flat',
				'value'   => '|' . $b . '|',
				'compare' => 'LIKE',
			);
		}

		// Price filter: overlap logic using v2_price_usd_min/max
		// A property matches if:
		// - v2_price_usd_max >= min (when min provided)
		// - v2_price_usd_min <= max (when max provided)
		if ( $has_price_qs ) {

			$min = ( $qs_min > 0 ) ? $qs_min : null;
			$max = ( $qs_max > 0 ) ? $qs_max : null;

			if ( $min !== null ) {
				$meta_query[] = array(
					'key'     => 'v2_price_usd_max',
					'value'   => $min,
					'type'    => 'NUMERIC',
					'compare' => '>=',
				);
			}

			if ( $max !== null ) {
				$meta_query[] = array(
					'key'     => 'v2_price_usd_min',
					'value'   => $max,
					'type'    => 'NUMERIC',
					'compare' => '<=',
				);
			}
		}

		if ( ! empty( $meta_query ) ) {
			$args['meta_query'] = array_merge( array( 'relation' => 'AND' ), $meta_query );
		}

		$completion_date_cutoff = pera_property_archive_completion_date_cutoff( $completion_timeframe );
		if ( null !== $completion_date_cutoff ) {
			$args['pera_completion_date_until'] = $completion_date_cutoff;
		}

		// ------------------------------------------------------------
		// KEYWORD
		// ------------------------------------------------------------
		if ( $current_keyword !== '' ) {
			if ( $current_keyword_is_post_id ) {
				// Keep this a collection query so explicit post_status restrictions apply,
				// including when a public visitor supplies the ID of an unpublished post.
				$args['post__in'] = array( max( 0, (int) $current_keyword_post_id ) );
			} else {
				$args['s'] = $current_keyword;
				if ( function_exists( 'pera_is_frontend_admin_equivalent' ) && pera_is_frontend_admin_equivalent() ) {
					$args['pera_kw_project'] = 1;
				}
			}
		}

		// ------------------------------------------------------------
		// SORTING (V2)
		// - price sorts use v2_price_usd_min
		// ------------------------------------------------------------
		switch ( $sort ) {
			case 'price_asc':
				$args['meta_key'] = 'v2_price_usd_min';
				$args['orderby']  = 'meta_value_num';
				$args['order']    = 'ASC';
				break;

			case 'price_desc':
				$args['meta_key'] = 'v2_price_usd_min';
				$args['orderby']  = 'meta_value_num';
				$args['order']    = 'DESC';
				break;

			case 'date_asc':
				$args['orderby'] = 'date';
				$args['order']   = 'ASC';
				break;

			case 'date_desc':
			default:
				$args['orderby'] = 'date';
				$args['order']   = 'DESC';
				break;
		}

		if ( ! empty( $overrides['post__in'] ) ) {
			// A portfolio restriction must never be replaced by an exact-ID lookup.
			if ( isset( $args['post__in'] ) ) {
				$matching_ids = array_values( array_intersect( $args['post__in'], $overrides['post__in'] ) );
				$args['post__in'] = $matching_ids ?: array( 0 );
			} else {
				$args['post__in'] = $overrides['post__in'];
			}
		}

		if ( ! empty( $overrides['orderby'] ) ) {
			$args['orderby'] = $overrides['orderby'];
		}

		return $args;
	}
}
