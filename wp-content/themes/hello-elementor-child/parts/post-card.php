<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Template Part: Post Card
 * Public API: variant, card_classes, show_readmore, post_id, permalink
 */

$card_args = ! empty( $args ) ? $args : get_query_var( 'pera_post_card_args' );
$card_args = is_array( $card_args ) ? $card_args : array();

$variant       = isset( $card_args['variant'] ) ? sanitize_key( $card_args['variant'] ) : 'grid';
$extra_classes = isset( $card_args['card_classes'] ) ? sanitize_text_field( $card_args['card_classes'] ) : '';
$show_readmore = array_key_exists( 'show_readmore', $card_args ) ? (bool) $card_args['show_readmore'] : true;

$card_classes = trim( $extra_classes . ' post-card post-card--' . $variant );

$post_id = $card_args['post_id'] ?? get_the_ID();
if ( function_exists( 'pera_ml_country_visible' ) && ! pera_ml_country_visible( $post_id ) ) return;
$post_permalink = $card_args['permalink'] ?? get_permalink( $post_id );
$post_title     = trim( wp_strip_all_tags( get_the_title( $post_id ) ) );
if ( '' === $post_title ) {
  $post_title = pera_ml_ui( 'Article', 'theme.parts.post-card.article' ) . ' #' . $post_id;
}
$read_more_aria_label = sprintf(
  /* translators: %s: post title. */
  pera_ml_ui( 'Read more about %s', 'theme.parts.post-card.read_more_about_value' ),
  $post_title
);
$cats        = get_the_category( $post_id );
$primary_cat = ( ! empty( $cats ) && ! is_wp_error( $cats ) ) ? $cats[0] : null;
$cat_name    = $primary_cat ? ( function_exists( 'pera_ml_term' ) ? pera_ml_term( $primary_cat ) : $primary_cat->name ) : '';
$cat_link    = $primary_cat ? get_category_link( $primary_cat->term_id ) : '';

$post_subtitle = (string) get_post_meta( $post_id, 'post_subtitle', true );
if ( function_exists( 'pera_ml_field' ) ) {
  $post_subtitle = pera_ml_field( $post_id, 'post_subtitle', $post_subtitle );
}
$post_subtitle = trim( $post_subtitle );

if ( function_exists( 'pera_get_public_updated_date' ) ) {
  $updated_date_display = pera_get_public_updated_date( 'M j, Y', $post_id );
  $updated_datetime     = pera_get_public_updated_datetime_attr( $post_id );
} else {
  $updated_date_display = get_the_modified_date( 'M j, Y', $post_id );
  $updated_datetime     = get_the_modified_date( DATE_W3C, $post_id );
}
?>

<article <?php post_class( $card_classes . ' pera-card-shell', $post_id ); ?>>

  <div class="post-card-media">
    <?php if ( has_post_thumbnail( $post_id ) ) : ?>
      <a href="<?php echo esc_url( $post_permalink ); ?>" class="post-card-thumb" aria-label="<?php echo esc_attr( $read_more_aria_label ); ?>">
        <?php
        echo get_the_post_thumbnail(
          $post_id,
          'medium_large',
          array(
            'loading'  => 'lazy',
            'decoding' => 'async',
          )
        );
        ?>
      </a>
    <?php else : ?>
      <div class="post-card-thumb-placeholder post-card-thumb-logo" aria-hidden="true">
        <img
          src="<?php echo esc_url( get_stylesheet_directory_uri() . '/logos-icons/pera-logo.svg' ); ?>"
          alt=""
          class="post-card-placeholder-logo"
          loading="lazy"
          decoding="async"
        >
      </div>
    <?php endif; ?>

    <?php if ( $cat_name || '' !== $post_subtitle ) : ?>
      <div class="post-card-thumb-overlay flex flex-col items-start">
        <?php if ( $cat_name ) : ?>
          <a href="<?php echo esc_url( $cat_link ); ?>" class="pill pill--green">
            <?php echo esc_html( $cat_name ); ?>
          </a>
        <?php endif; ?>

        <?php if ( '' !== $post_subtitle ) : ?>
          <div class="post-card-subtitle pill pill--blue"><?php echo esc_html( $post_subtitle ); ?></div>
        <?php endif; ?>
      </div>
    <?php endif; ?>
  </div>

  <div class="post-card-body">
    <h2 class="post-card-title">
      <a href="<?php echo esc_url( $post_permalink ); ?>">
        <?php if ( isset( $card_args['post_id'] ) ) { echo esc_html( $post_title ); } else { the_title(); } ?>
      </a>
    </h2>

    <div class="post-card-excerpt">
      <?php echo esc_html( wp_trim_words( get_the_excerpt( $post_id ), 22, '…' ) ); ?>
    </div>

    <div class="post-card-footer">
      <div class="article-meta-secondary post-card-meta-secondary">
        <span class="article-meta-item">
          <?php echo esc_html( pera_ml_ui( 'Pub:', 'theme.parts.post-card.published_short' ) ); ?>
          <time datetime="<?php echo esc_attr( get_the_date( DATE_W3C, $post_id ) ); ?>">
            <?php echo esc_html( get_the_date( 'M j, Y', $post_id ) ); ?>
          </time>
        </span>

        <span class="article-meta-separator"> / </span>

        <span class="article-meta-item">
          <?php echo esc_html( pera_ml_ui( 'Upd:', 'theme.parts.post-card.updated_short' ) ); ?>
          <time datetime="<?php echo esc_attr( $updated_datetime ); ?>">
            <?php echo esc_html( $updated_date_display ); ?>
          </time>
        </span>
      </div>

      <?php if ( $show_readmore ) : ?>
        <div class="post-card-readmore">
          <a href="<?php echo esc_url( $post_permalink ); ?>" class="btn btn--solid btn--blue">
            <?php echo esc_html( pera_ml_ui( 'Read more', 'theme.parts.post-card.read_more' ) ); ?><span class="screen-reader-text">: <?php echo esc_html( $post_title ); ?></span>
          </a>
        </div>
      <?php endif; ?>
    </div>
  </div>
</article>
