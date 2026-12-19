<?php
/**
 * Archive Template (Blog, Categories, Tags, Authors, Dates)
 * Uses lean header/footer and main.css + blog.css layout.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

get_header();
?>

<main id="primary" class="site-main">

    <?php
    // Work out archive title & description.
    $archive_title       = '';
    $archive_subtitle    = '';
    $archive_description = '';
    $archive_featured_heading = '';
    $archive_featured_intro   = '';
    $archive_featured_post_ids = array();
    $archive_bottom_content   = '';
    $archive_faq_html         = '';
    $archive_faq_items        = array();
    $archive_cta_heading      = '';
    $archive_cta_text         = '';
    $archive_cta_whatsapp     = '';

    if ( is_home() && ! is_front_page() ) {

        $posts_page_id = (int) get_option( 'page_for_posts' );

        if ( $posts_page_id > 0 ) {
            $archive_title = trim( (string) get_the_title( $posts_page_id ) );

            $posts_excerpt = (string) get_post_field( 'post_excerpt', $posts_page_id );
            $posts_excerpt = trim( wp_strip_all_tags( $posts_excerpt ) );
            if ( $posts_excerpt !== '' ) {
                $archive_subtitle = $posts_excerpt;
            }

            $posts_content = (string) get_post_field( 'post_content', $posts_page_id, 'raw' );
            if ( class_exists( 'Pera_ML_Plugin' ) ) {
                $ml = Pera_ML_Plugin::instance();
                $language = $ml->router()->current_language();
                if ( $ml->router()->is_translated() ) {
                    $translation = $ml->storage()->get( 'post', $posts_page_id, 'post_content', $language, $posts_content );
                    if ( is_array( $translation ) && in_array( $translation['status'] ?? '', array( 'current', 'stale' ), true ) && ! empty( $translation['translated_text'] ) ) {
                        $posts_content = $translation['translated_text'];
                    }
                }
            }
            if ( trim( wp_strip_all_tags( $posts_content ) ) !== '' ) {
                $archive_description = $posts_content;
            }

            if ( function_exists( 'get_field' ) ) {
                $acf_h1 = get_field( 'archive_h1', $posts_page_id );
                if ( is_scalar( $acf_h1 ) && trim( (string) $acf_h1 ) !== '' ) {
                    $archive_title = (string) $acf_h1;
                }

                $acf_subtitle = get_field( 'archive_subtitle', $posts_page_id );
                if ( is_scalar( $acf_subtitle ) && trim( (string) $acf_subtitle ) !== '' ) {
                    $archive_subtitle = (string) $acf_subtitle;
                }

                $acf_intro = get_field( 'archive_intro_content', $posts_page_id );
                if ( is_scalar( $acf_intro ) && trim( wp_strip_all_tags( (string) $acf_intro ) ) !== '' ) {
                    $archive_description = (string) $acf_intro;
                }

                $archive_featured_heading = (string) ( get_field( 'featured_links_heading', $posts_page_id ) ?? '' );
                $archive_featured_intro   = (string) ( get_field( 'featured_links_intro', $posts_page_id ) ?? '' );

                $acf_featured_links = get_field( 'featured_guide_links', $posts_page_id );
                if ( is_array( $acf_featured_links ) && ! empty( $acf_featured_links ) ) {
                    $archive_featured_post_ids = array();

                    foreach ( $acf_featured_links as $featured_item ) {
                        $candidate_post_id = 0;

                        if ( $featured_item instanceof WP_Post ) {
                            $candidate_post_id = (int) $featured_item->ID;
                        } elseif ( is_numeric( $featured_item ) ) {
                            $candidate_post_id = (int) $featured_item;
                        }

                        if ( ( function_exists( 'pera_ml_country_visible' ) && ! pera_ml_country_visible( $candidate_post_id ) ) || $candidate_post_id <= 0 || get_post_status( $candidate_post_id ) !== 'publish' ) {
                            continue;
                        }

                        $archive_featured_post_ids[] = $candidate_post_id;
                    }

                    $archive_featured_post_ids = array_values( array_unique( $archive_featured_post_ids ) );
                }

                $acf_bottom_content = get_field( 'archive_bottom_content', $posts_page_id );
                if ( is_scalar( $acf_bottom_content ) && trim( wp_strip_all_tags( (string) $acf_bottom_content ) ) !== '' ) {
                    $archive_bottom_content = (string) $acf_bottom_content;
                }

                $acf_faq_html = get_field( 'seo_faq_schema_2', $posts_page_id );
                if ( is_scalar( $acf_faq_html ) && trim( wp_strip_all_tags( (string) $acf_faq_html ) ) !== '' ) {
                    $archive_faq_html = (string) $acf_faq_html;
                }

                $acf_cta_heading = get_field( 'archive_cta_heading', $posts_page_id );
                if ( is_scalar( $acf_cta_heading ) && trim( (string) $acf_cta_heading ) !== '' ) {
                    $archive_cta_heading = (string) $acf_cta_heading;
                }

                $acf_cta_text = get_field( 'archive_cta_text', $posts_page_id );
                if ( is_scalar( $acf_cta_text ) && trim( (string) $acf_cta_text ) !== '' ) {
                    $archive_cta_text = (string) $acf_cta_text;
                }

                $acf_cta_whatsapp = get_field( 'archive_whatsapp_message', $posts_page_id );
                if ( is_scalar( $acf_cta_whatsapp ) && trim( (string) $acf_cta_whatsapp ) !== '' ) {
                    $archive_cta_whatsapp = (string) $acf_cta_whatsapp;
                }
            }
        }

        if ( $archive_title === '' ) {
            $archive_title = pera_ml_ui( 'Blog', 'theme.template.archive.blog' );
        }

    } elseif ( is_category() ) {

        $term = get_queried_object();

        $archive_title = ( $term instanceof WP_Term && function_exists( 'pera_ml_term' ) ) ? pera_ml_term( $term ) : single_cat_title( '', false );

        if ( $term instanceof WP_Term ) {
            $term_id      = (int) $term->term_id;
            $excerpt_key  = defined( 'PERA_TERM_EXCERPT_KEY' ) ? PERA_TERM_EXCERPT_KEY : 'pera_term_excerpt';
            $term_excerpt = (string) get_term_meta( $term_id, $excerpt_key, true );

            if ( $term_excerpt === '' ) {
                $term_excerpt = (string) get_term_meta( $term_id, 'category_excerpt', true );
            }

            $term_excerpt = trim( wp_strip_all_tags( $term_excerpt ) );
            if ( $term_excerpt !== '' ) {
                $archive_subtitle = $term_excerpt;
            }

            $archive_description = (string) ( function_exists( 'pera_ml_term' ) ? pera_ml_term( $term, 'description' ) : term_description( $term->term_id, $term->taxonomy ) );

            if ( function_exists( 'pera_get_term_acf_field' ) ) {
                $acf_h1 = pera_get_term_acf_field( 'archive_h1', $term );
                if ( is_scalar( $acf_h1 ) && trim( (string) $acf_h1 ) !== '' ) {
                    $archive_title = (string) $acf_h1;
                }

                $acf_subtitle = pera_get_term_acf_field( 'archive_subtitle', $term );
                if ( is_scalar( $acf_subtitle ) && trim( (string) $acf_subtitle ) !== '' ) {
                    $archive_subtitle = (string) $acf_subtitle;
                }

                $acf_intro = pera_get_term_acf_field( 'archive_intro_content', $term );
                if ( is_scalar( $acf_intro ) && trim( wp_strip_all_tags( (string) $acf_intro ) ) !== '' ) {
                    $archive_description = (string) $acf_intro;
                }

                $archive_featured_heading = (string) ( pera_get_term_acf_field( 'featured_links_heading', $term ) ?? '' );
                $archive_featured_intro   = (string) ( pera_get_term_acf_field( 'featured_links_intro', $term ) ?? '' );
                if ( function_exists( 'pera_get_category_featured_guide_post_ids' ) ) {
                    $archive_featured_post_ids = pera_get_category_featured_guide_post_ids( $term );
                }
                $archive_bottom_content   = (string) ( pera_get_term_acf_field( 'archive_bottom_content', $term ) ?? '' );
                $category_faq_raw         = (string) ( pera_get_term_acf_field( 'seo_faq_v2', $term ) ?? '' );
                $archive_faq_items        = function_exists( 'pera_parse_faq_pipe_text' ) ? pera_parse_faq_pipe_text( $category_faq_raw ) : array();
                $archive_cta_heading      = (string) ( pera_get_term_acf_field( 'archive_cta_heading', $term ) ?? '' );
                $archive_cta_text         = (string) ( pera_get_term_acf_field( 'archive_cta_text', $term ) ?? '' );
                $archive_cta_whatsapp     = (string) ( pera_get_term_acf_field( 'archive_whatsapp_message', $term ) ?? '' );
            }
        }

    } elseif ( is_tag() ) {

        $archive_title       = single_tag_title( '', false );
        $archive_description = (string) term_description();

    } elseif ( is_author() ) {

        $author_obj          = get_queried_object();
        $archive_title       = sprintf(
            pera_ml_ui( 'Articles by %s', 'theme.template.archive.articles_by_s' ),
            esc_html( $author_obj->display_name )
        );
        $archive_subtitle    = pera_ml_ui( 'Insights and commentary from this author', 'theme.template.archive.insights_and_commentary_from_this_author' );
        $archive_description = (string) get_the_author_meta( 'description', $author_obj->ID );

    } elseif ( is_year() ) {

        $archive_title = get_the_date( _x( 'Y', 'yearly archives date format', 'peraproperty' ) );

    } elseif ( is_month() ) {

        $archive_title = get_the_date( _x( 'F Y', 'monthly archives date format', 'peraproperty' ) );

    } elseif ( is_day() ) {

        $archive_title = get_the_date();

    } elseif ( is_post_type_archive() && 'post' !== get_post_type() ) {

        $archive_title    = post_type_archive_title( '', false );
        $archive_subtitle = pera_ml_ui( 'Archive', 'theme.template.archive.archive' );

    } else {

        $archive_title = pera_ml_ui( 'Articles & Insights', 'theme.template.archive.articles_insights' );

    }

    if ( ! empty( $archive_featured_post_ids ) ) {
        $archive_featured_post_ids = array_slice( $archive_featured_post_ids, 0, 6 );
    }

    if ( $archive_subtitle !== '' ) {
        $normalized_subtitle = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( $archive_subtitle ) ) );
        $normalized_title    = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( $archive_title ) ) );

        if ( strcasecmp( $normalized_subtitle, $normalized_title ) === 0 ) {
            $archive_subtitle = '';
        }
    }

    $blog_quick_links = array();
    if ( is_home() && ! is_front_page() ) {
        $blog_quick_link_slugs = array( 'buyer-guides', 'regional-guides', 'investment-advice' );

        foreach ( $blog_quick_link_slugs as $blog_quick_link_slug ) {
            $blog_quick_link_term = get_category_by_slug( $blog_quick_link_slug );
            if ( ! ( $blog_quick_link_term instanceof WP_Term ) ) {
                continue;
            }

            $blog_quick_link_url = get_term_link( $blog_quick_link_term );
            if ( is_wp_error( $blog_quick_link_url ) ) {
                continue;
            }

            $blog_quick_links[] = array(
                'url'  => $blog_quick_link_url,
                'name' => function_exists( 'pera_ml_term' ) ? pera_ml_term( $blog_quick_link_term ) : $blog_quick_link_term->name,
            );
        }
    }
    ?>

    <section class="hero hero--left hero--archive hero--compact" id="archive-hero">
      <div class="hero__media" aria-hidden="true">
        <?php
        echo wp_get_attachment_image(
            55756,
            'full',
            false,
            array(
                'class'         => 'hero-media',
                'fetchpriority' => 'high',
                'loading'       => 'eager',
                'decoding'      => 'async',
            )
        );
        ?>
        <div class="hero-overlay" aria-hidden="true"></div>
      </div>

      <div class="hero-content">
        <?php if ( is_category() ) :
          $category = get_queried_object();
          $crumbs = array(
            array( pera_ml_ui( 'Home', 'theme.template.attachment.home' ), pera_ml_url( home_url( '/' ) ) ),
          );
          $blog_page_id = (int) get_option( 'page_for_posts' );
          if ( $blog_page_id && get_permalink( $blog_page_id ) ) {
            $crumbs[] = array( get_the_title( $blog_page_id ), pera_ml_url( get_permalink( $blog_page_id ) ) );
          }
          if ( $category instanceof WP_Term ) {
            foreach ( array_reverse( get_ancestors( $category->term_id, 'category', 'taxonomy' ) ) as $ancestor_id ) {
              $ancestor = get_term( $ancestor_id, 'category' );
              if ( ! ( $ancestor instanceof WP_Term ) ) continue;
              $url = get_term_link( $ancestor );
              if ( is_wp_error( $url ) ) continue;
              $crumbs[] = array( function_exists( 'pera_ml_term' ) ? pera_ml_term( $ancestor ) : $ancestor->name, pera_ml_url( $url ) );
            }
          }
          ?>
          <nav class="post-breadcrumbs" aria-label="<?php echo esc_attr( pera_ml_ui( 'Breadcrumb', 'theme.template.single_post.aria_label.breadcrumb' ) ); ?>">
            <ol class="post-breadcrumbs__list">
              <?php foreach ( $crumbs as $crumb ) : ?>
                <li class="post-breadcrumbs__item"><a href="<?php echo esc_url( $crumb[1] ); ?>"><?php echo esc_html( $crumb[0] ); ?></a></li>
              <?php endforeach; ?>
              <li class="post-breadcrumbs__item is-current"><span aria-current="page"><?php echo esc_html( $category instanceof WP_Term ? ( function_exists( 'pera_ml_term' ) ? pera_ml_term( $category ) : $category->name ) : $archive_title ); ?></span></li>
            </ol>
          </nav>
        <?php endif; ?>
        <h1><?php echo esc_html( $archive_title ); ?></h1>

        <?php if ( $archive_subtitle !== '' ) : ?>
          <p class="lead"><?php echo esc_html( $archive_subtitle ); ?></p>
        <?php endif; ?>


        <?php if ( is_home() && ! is_front_page() ) : ?>
          <p class="lead"><?php echo esc_html( pera_ml_ui( 'Stay up to date with the latest developments in the Istanbul real estate market. Our blog covers everything from district guides and new developments to investment strategies and legal considerations for buying property in Istanbul.', 'theme.template.archive.stay_up_to_date_with_the_latest_developments_in_the_istanbul_real_estate' ) ); ?></p>

          <?php if ( ! empty( $blog_quick_links ) ) : ?>
            <nav class="archive-quick-links" aria-label="<?php echo esc_attr( pera_ml_ui( 'Blog quick links', 'theme.template.archive.blog_quick_links' ) ); ?>">
              <?php foreach ( $blog_quick_links as $blog_quick_link ) : ?>
                <a class="archive-quick-links__link" href="<?php echo esc_url( $blog_quick_link['url'] ); ?>"><?php echo esc_html( $blog_quick_link['name'] ); ?></a>
              <?php endforeach; ?>
            </nav>
          <?php endif; ?>
        <?php endif; ?>
      </div>
    </section>

    <?php if ( $archive_description !== '' ) : ?>
      <section class="content-panel content-panel--overlap-hero">
        <div class="content-panel-box">
          <div class="lead">
            <?php echo wp_kses_post( apply_filters( 'the_content', $archive_description ) ); ?>
          </div>
        </div>
      </section>
    <?php endif; ?>


    <?php if ( function_exists( 'pera_render_regional_guides_map' ) ) pera_render_regional_guides_map(); ?>

    <?php
    if ( ( is_category() || ( is_home() && ! is_front_page() ) ) && ! empty( $archive_featured_post_ids ) ) :
        $featured_heading = trim( $archive_featured_heading ) !== '' ? $archive_featured_heading : pera_ml_ui( 'Start with these guides', 'theme.template.archive.start_with_these_guides' );
        ?>
        <section class="section">
          <div class="container">
            <div class="content-panel-box">
              <h2><?php echo esc_html( $featured_heading ); ?></h2>
              <?php if ( trim( wp_strip_all_tags( $archive_featured_intro ) ) !== '' ) : ?>
                <div class="lead"><?php echo wp_kses_post( apply_filters( 'the_content', $archive_featured_intro ) ); ?></div>
              <?php endif; ?>
              <div class="cards-slider cards-slider--snap cards-slider--grid-lg archive-featured-guides">
                <?php foreach ( $archive_featured_post_ids as $featured_post_id ) : ?>
                  <?php
                  set_query_var(
                    'pera_featured_guide_card_args',
                    array(
                      'post_id'      => $featured_post_id,
                      'card_classes' => 'slider-card',
                    )
                  );

                  get_template_part( 'parts/post-card-featured-guide' );
                  ?>
                <?php endforeach; ?>
                <?php set_query_var( 'pera_featured_guide_card_args', null ); ?>
              </div>
            </div>
          </div>
        </section>
    <?php endif; ?>


    <section class="section section-posts">
        <div class="container">
            <?php
            $is_blog_style_archive = is_home() || is_category() || is_tag() || is_author() || is_date();

            if ( $is_blog_style_archive ) :
                $blog_search_action = remove_query_arg( array( 'paged', 'page' ), get_pagenum_link( 1, false ) );
                $blog_search_term   = get_search_query();
                $blog_archive_type  = 'home';
                $blog_archive_id    = 0;
                $blog_archive_year  = 0;
                $blog_archive_month = 0;
                $blog_archive_day   = 0;

                if ( is_category() ) {
                    $blog_archive_type = 'category';
                    $blog_archive_id   = (int) get_queried_object_id();
                } elseif ( is_tag() ) {
                    $blog_archive_type = 'tag';
                    $blog_archive_id   = (int) get_queried_object_id();
                } elseif ( is_author() ) {
                    $blog_archive_type = 'author';
                    $blog_archive_id   = (int) get_queried_object_id();
                } elseif ( is_date() ) {
                    $blog_archive_type  = 'date';
                    $blog_archive_year  = (int) get_query_var( 'year' );
                    $blog_archive_month = (int) get_query_var( 'monthnum' );
                    $blog_archive_day   = (int) get_query_var( 'day' );
                }
                ?>
                <form
                    class="blog-search"
                    role="search"
                    method="get"
                    action="<?php echo esc_url( $blog_search_action ); ?>"
                    data-blog-search-form
                    data-archive-type="<?php echo esc_attr( $blog_archive_type ); ?>"
                    data-archive-id="<?php echo esc_attr( (string) $blog_archive_id ); ?>"
                    data-archive-year="<?php echo esc_attr( (string) $blog_archive_year ); ?>"
                    data-archive-month="<?php echo esc_attr( (string) $blog_archive_month ); ?>"
                    data-archive-day="<?php echo esc_attr( (string) $blog_archive_day ); ?>"
                >
                    <label class="screen-reader-text" for="blog-archive-search"><?php echo esc_html( pera_ml_ui( 'Search blog articles', 'theme.template.archive.search_blog_articles' ) ); ?></label>
                    <input
                        id="blog-archive-search"
                        type="search"
                        name="s"
                        value="<?php echo esc_attr( $blog_search_term ); ?>"
                        placeholder="<?php echo esc_attr( pera_ml_ui( 'Search articles', 'theme.template.archive.search_articles' ) ); ?>"
                        autocomplete="off"
                    >
                    <?php if ( function_exists( 'pera_get_blog_archive_sort_key' ) ) : ?>
                        <input type="hidden" name="sort" value="<?php echo esc_attr( pera_get_blog_archive_sort_key() ); ?>" data-blog-sort-input>
                    <?php endif; ?>
                    <button class="btn btn--solid btn--blue" type="submit"><?php echo esc_html( pera_ml_ui( 'Search', 'theme.template.archive.search' ) ); ?></button>
                    <span class="blog-search__count" data-blog-search-count aria-live="polite"></span>
                </form>
            <?php endif; ?>

            <?php
            if ( $is_blog_style_archive && function_exists( 'pera_render_blog_archive_sort_control' ) ) {
                pera_render_blog_archive_sort_control();
            }
            ?>

            <?php if ( $is_blog_style_archive ) : ?>
                <div data-blog-results>
            <?php endif; ?>

            <?php if ( have_posts() ) : ?>
                <div id="blog-post-list-anchor" class="blog-post-list-anchor" aria-hidden="true"></div>
                <div id="blog-post-list" class="cards-masonry">
                      <?php
                      while ( have_posts() ) :
                        the_post();

                        set_query_var( 'pera_post_card_args', array(
                          'variant'      => 'grid',
                          'card_classes' => '',
                        ) );

                        get_template_part( 'parts/post-card' );

                      endwhile;

                      set_query_var( 'pera_post_card_args', null );
                      ?>
                </div><!-- /.cards-masonry -->

                <?php
                global $wp_query;

                    $big   = 999999999;
                    $links = paginate_links(
                        array(
                            'base'         => str_replace( $big, '%#%', esc_url( get_pagenum_link( $big ) ) ),
                            'format'       => '?paged=%#%',
                            'current'      => max( 1, get_query_var( 'paged' ) ),
                            'total'        => (int) $wp_query->max_num_pages,
                            'type'         => 'array',
                            'add_fragment' => '#blog-post-list-anchor',
                            'mid_size'     => 1,
                            'end_size'     => 1,
                            'prev_text'    => pera_ml_ui( 'Previous', 'theme.template.archive.previous' ),
                            'next_text'    => pera_ml_ui( 'Next', 'theme.template.archive.next' ),
                            'add_args'     => function_exists( 'pera_get_blog_archive_sort_key' ) && 'published' !== pera_get_blog_archive_sort_key()
                                ? array( 'sort' => pera_get_blog_archive_sort_key() )
                                : array(),
                        )
                    );

                    if ( ! empty( $links ) ) : ?>
                    <nav class="posts-pagination" aria-label="<?php echo esc_attr( pera_ml_ui( 'Posts pagination', 'theme.template.archive.posts_pagination' ) ); ?>">
                        <ul>
                            <?php foreach ( $links as $link ) : ?>
                                <li><?php echo $link; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </nav>
                <?php endif; ?>

            <?php else : ?>

                <div class="no-posts">
                    <p><?php echo esc_html( pera_ml_ui( 'No articles found in this archive.', 'theme.template.archive.no_articles_found_in_this_archive' ) ); ?></p>
                    <a class="btn btn--ghost btn--blue" href="<?php echo esc_url( pera_ml_url( home_url( '/' ) ) ); ?>">
                        <?php echo esc_html( pera_ml_ui( 'Back to homepage', 'theme.template.archive.back_to_homepage' ) ); ?>
                    </a>
                </div>

            <?php endif; ?>

            <?php if ( $is_blog_style_archive ) : ?>
                </div><!-- /[data-blog-results] -->
            <?php endif; ?>

        </div><!-- /.container -->
    </section>


    <?php if ( ( is_category() || ( is_home() && ! is_front_page() ) ) && trim( wp_strip_all_tags( $archive_bottom_content ) ) !== '' ) : ?>
      <section class="section">
        <div class="container">
          <div class="content-panel-box"><?php echo wp_kses_post( apply_filters( 'the_content', $archive_bottom_content ) ); ?></div>
        </div>
      </section>
    <?php endif; ?>

    <?php if ( ( is_category() || ( is_home() && ! is_front_page() ) ) && trim( wp_strip_all_tags( $archive_faq_html ) ) !== '' ) : ?>
      <section class="section" aria-label="<?php echo esc_attr( pera_ml_ui( 'Frequently asked questions', 'theme.template.archive.frequently_asked_questions' ) ); ?>">
        <div class="container">
          <div class="content-panel-box">
            <?php if ( ! preg_match( '/^\s*<h[1-6][^>]*>/i', trim( $archive_faq_html ) ) ) : ?>
              <h2><?php echo esc_html( pera_ml_ui( 'Frequently asked questions', 'theme.template.archive.frequently_asked_questions' ) ); ?></h2>
            <?php endif; ?>
            <?php echo wp_kses_post( apply_filters( 'the_content', $archive_faq_html ) ); ?>
          </div>
        </div>
      </section>
    <?php endif; ?>

    <?php if ( is_category() && ! empty( $archive_faq_items ) && function_exists( 'pera_render_faq_html' ) ) : ?>
      <?php pera_render_faq_html( $archive_faq_items, pera_ml_ui( 'Frequently asked questions', 'theme.template.archive.frequently_asked_questions' ) ); ?>
      <?php if ( function_exists( 'pera_render_faq_schema' ) ) pera_render_faq_schema( $archive_faq_items, array( 'context' => 'category_archive', 'term_id' => (int) get_queried_object_id() ) ); ?>
    <?php endif; ?>

    <?php
    if ( is_category() ) :

      $current_cat = get_queried_object();
      $current_id  = isset( $current_cat->term_id ) ? (int) $current_cat->term_id : 0;

      $all_cats = get_categories( array(
        'taxonomy'   => 'category',
        'hide_empty' => true,
        'orderby'    => 'name',
        'order'      => 'ASC',
      ) );

      $other_cats = array_filter( $all_cats, function( $cat ) use ( $current_id ) {
        return (int) $cat->term_id !== $current_id;
      } );

      $other_cats = array_filter( $other_cats, function( $cat ) {
        return $cat->slug !== 'uncategorized';
      } );

      $other_cats = array_slice( $other_cats, 0, 6 );

      if ( ! empty( $other_cats ) ) : ?>
        <section class="section section-archive-cats">
          <div class="container archive-cats">
            <h2 class="archive-cats-title"><?php echo esc_html( pera_ml_ui( 'Explore other topics', 'theme.template.archive.explore_other_topics' ) ); ?></h2>

            <div class="archive-cats-grid cards-scroll-mobile">
              <?php foreach ( $other_cats as $cat ) :

                $cat_link = get_category_link( $cat->term_id );

                $desc = ! empty( $cat->description )
                  ? wp_trim_words( wp_strip_all_tags( function_exists( 'pera_ml_term' ) ? pera_ml_term( $cat, 'description' ) : $cat->description ), 24, '…' )
                  : sprintf( pera_ml_ui( '%d post%s', 'theme.template.archive.post_count' ), (int) $cat->count, $cat->count === 1 ? '' : 's' );
                ?>
                <article class="archive-cat-card card-shell">

                  <h3 class="post-card-title">
                    <a href="<?php echo esc_url( $cat_link ); ?>">
                      <?php echo esc_html( function_exists( 'pera_ml_term' ) ? pera_ml_term( $cat ) : $cat->name ); ?>
                    </a>
                  </h3>

                  <p class="archive-cat-desc">
                    <?php echo esc_html( $desc ); ?>
                  </p>

                  <div class="card-meta-row">
                      <a href="<?php echo esc_url( $cat_link ); ?>" class="btn btn--solid btn--black btn-card" aria-label="<?php echo esc_attr( sprintf( pera_ml_ui( 'View posts in %s', 'theme.template.archive.view_posts_in_s' ), ( function_exists( 'pera_ml_term' ) ? pera_ml_term( $cat ) : $cat->name ) ) ); ?>">
                        <?php echo esc_html( pera_ml_ui( 'View posts', 'theme.template.archive.view_posts' ) ); ?>
                      </a>
                  </div>

                </article>
              <?php endforeach; ?>
            </div>
          </div>
        </section>
      <?php endif; ?>

    <?php endif; ?>

    <?php
    if ( is_category() || ( is_home() && ! is_front_page() ) ) {
      set_query_var( 'pera_contact_cta_args', array(
        'heading'          => $archive_cta_heading,
        'text'             => $archive_cta_text,
        'whatsapp_message' => $archive_cta_whatsapp,
      ) );
    }

    get_template_part( 'parts/contact-cta' );
    set_query_var( 'pera_contact_cta_args', array() );
    ?>
</main>

<?php
get_footer();
