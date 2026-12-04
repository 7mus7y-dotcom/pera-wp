<?php
if ( ! defined( 'ABSPATH' ) ) {
  exit;
}

$editorial_query = new WP_Query( array(
  'post_type'           => 'post',
  'post_status'         => 'publish',
  'posts_per_page'      => 5,
  'ignore_sticky_posts' => true,
  'no_found_rows'       => true,
  'orderby'             => 'date',
  'order'               => 'DESC',
  'category_name'       => 'regional-guides,buyer-guides,investment-advice,seller-guides,citizenship',
) );

if ( ! $editorial_query->have_posts() ) {
  return;
}

$posts_page_url = get_permalink( (int) get_option( 'page_for_posts' ) );
if ( ! $posts_page_url ) {
  $posts_page_url = pera_ml_url( home_url( '/blog/' ) );
}

$guide_links = array(
  array( 'regional-guides', 'icon-map', pera_ml_ui( 'Regional guides', 'theme.home_editorial.regional_guides_label' ), pera_ml_ui( 'Discover Istanbul’s neighbourhoods', 'theme.home_editorial.regional_guides_desc' ) ),
  array( 'investment-advice', 'icon-valuation', pera_ml_ui( 'Investment advice', 'theme.home_editorial.investment_advice_label' ), pera_ml_ui( 'Market trends, returns and opportunities', 'theme.home_editorial.investment_advice_desc' ) ),
  array( 'buyer-guides', 'icon-home', pera_ml_ui( 'Buyer guides', 'theme.home_editorial.buyer_guides_label' ), pera_ml_ui( 'From property search to title deed', 'theme.home_editorial.buyer_guides_desc' ) ),
  array( 'citizenship', 'icon-shield-check', pera_ml_ui( 'Turkish citizenship', 'theme.home_editorial.citizenship_label' ), pera_ml_ui( 'Citizenship through property investment', 'theme.home_editorial.citizenship_desc' ) ),
  array( 'seller-guides', 'icon-key-ready', pera_ml_ui( 'Seller guides', 'theme.home_editorial.seller_guides_label' ), pera_ml_ui( 'Selling your property in Türkiye', 'theme.home_editorial.seller_guides_desc' ) ),
);
?>

<section class="section home-editorial-posts" aria-label="<?php echo esc_attr( pera_ml_ui( 'Latest Istanbul property insights', 'theme.home_editorial.section_label' ) ); ?>">
  <div class="container">
    <header class="section-header section-header--center">
      <h2><?php echo esc_html( pera_ml_ui( 'Latest Istanbul property insights', 'theme.home_editorial.heading' ) ); ?></h2>
      <p class="lead"><?php echo esc_html( pera_ml_ui( 'Regional guides, buyer guidance, and investment articles to help you navigate the Istanbul market with confidence.', 'theme.home_editorial.intro' ) ); ?></p>
    </header>

    <div class="cards-slider-shell--nav">
      <button
        type="button"
        class="cards-slider-nav cards-slider-nav--prev"
        data-slider-target="home-editorial-posts-slider"
        aria-label="<?php echo esc_attr( pera_ml_ui( 'Previous editorial posts', 'theme.home_editorial.previous' ) ); ?>"
      >
        <svg width="22" height="22" viewBox="0 0 24 24" aria-hidden="true" focusable="false">
          <use href="<?php echo esc_url( get_stylesheet_directory_uri() . '/logos-icons/icons.svg#icon-chevron-left' ); ?>"></use>
        </svg>
      </button>

      <div class="cards-slider cards-slider--snap home-editorial-posts__slider" id="home-editorial-posts-slider" aria-label="<?php echo esc_attr( pera_ml_ui( 'Latest editorial posts', 'theme.home_editorial.slider_label' ) ); ?>">
        <?php
        while ( $editorial_query->have_posts() ) :
          $editorial_query->the_post();

          set_query_var( 'pera_post_card_args', array(
            'variant'      => 'grid',
            'card_classes' => 'slider-card',
          ) );

          get_template_part( 'parts/post-card' );
        endwhile;

        set_query_var( 'pera_post_card_args', null );
        wp_reset_postdata();
        ?>

        <article class="slider-card post-card pera-card-shell home-editorial-posts__hub">
          <header class="home-editorial-posts__hub-header">
            <svg class="icon" aria-hidden="true" focusable="false"><use href="<?php echo esc_url( get_stylesheet_directory_uri() . '/logos-icons/icons.svg#icon-notes' ); ?>"></use></svg>
            <h3 class="post-card-title"><?php echo esc_html( pera_ml_ui( 'Explore our property guides', 'theme.home_editorial.hub_heading' ) ); ?></h3>
            <p><?php echo esc_html( pera_ml_ui( 'Expert knowledge for every stage of your Istanbul property journey.', 'theme.home_editorial.hub_intro' ) ); ?></p>
          </header>
          <div class="post-card-body">
            <ul class="home-editorial-posts__hub-links">
              <?php foreach ( $guide_links as $guide ) :
                $category = get_category_by_slug( $guide[0] );
                if ( ! $category || is_wp_error( $category ) ) {
                  continue;
                }
                $guide_url = get_category_link( $category->term_id );
                if ( is_wp_error( $guide_url ) || ! $guide_url ) {
                  continue;
                }
                ?>
                <li>
                  <a href="<?php echo esc_url( $guide_url ); ?>">
                    <svg class="icon home-editorial-posts__hub-icon" aria-hidden="true" focusable="false"><use href="<?php echo esc_url( get_stylesheet_directory_uri() . '/logos-icons/icons.svg#' . $guide[1] ); ?>"></use></svg>
                    <span class="home-editorial-posts__hub-copy">
                      <strong><?php echo esc_html( $guide[2] ); ?></strong>
                      <span><?php echo esc_html( $guide[3] ); ?></span>
                    </span>
                    <svg class="icon home-editorial-posts__hub-chevron" aria-hidden="true" focusable="false"><use href="<?php echo esc_url( get_stylesheet_directory_uri() . '/logos-icons/icons.svg#icon-chevron-right' ); ?>"></use></svg>
                  </a>
                </li>
              <?php endforeach; ?>
            </ul>
            <a class="btn btn--solid btn--blue home-editorial-posts__hub-all" href="<?php echo esc_url( $posts_page_url ); ?>"><?php echo esc_html( pera_ml_ui( 'Browse all articles', 'theme.home_editorial.browse_all' ) ); ?></a>
          </div>
        </article>
      </div>

      <button
        type="button"
        class="cards-slider-nav cards-slider-nav--next"
        data-slider-target="home-editorial-posts-slider"
        aria-label="<?php echo esc_attr( pera_ml_ui( 'Next editorial posts', 'theme.home_editorial.next' ) ); ?>"
      >
        <svg width="22" height="22" viewBox="0 0 24 24" aria-hidden="true" focusable="false">
          <use href="<?php echo esc_url( get_stylesheet_directory_uri() . '/logos-icons/icons.svg#icon-chevron-right' ); ?>"></use>
        </svg>
      </button>
    </div>
  </div>
</section>
