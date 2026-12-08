<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$card = get_query_var( 'pera_latest_offer_card', array() );
if ( ! is_array( $card ) || empty( $card ) ) {
	return;
}

$property_title = isset( $card['property_title'] ) ? (string) $card['property_title'] : '';
$property_url   = isset( $card['property_url'] ) ? (string) $card['property_url'] : '';
$image_id       = isset( $card['image_id'] ) ? (int) $card['image_id'] : 0;
$region_name    = isset( $card['region_name'] ) ? (string) $card['region_name'] : '';
$district_name  = isset( $card['district_name'] ) ? (string) $card['district_name'] : '';
$project_name   = isset( $card['project_name'] ) ? (string) $card['project_name'] : '';
$type           = isset( $card['type'] ) ? (string) $card['type'] : '—';
$floor          = isset( $card['floor'] ) ? (string) $card['floor'] : '';
$net_sqm        = isset( $card['net_sqm'] ) ? (string) $card['net_sqm'] : '—';
$gross_sqm      = isset( $card['gross_sqm'] ) ? (string) $card['gross_sqm'] : '—';
$list_price     = trim( (string) ( $card['list_price'] ?? '' ) );
$cash_price     = isset( $card['cash_price'] ) ? (string) $card['cash_price'] : '—';
$notes          = isset( $card['notes'] ) ? (string) $card['notes'] : '';
$floor_plan_url = isset( $card['floor_plan_url'] ) ? (string) $card['floor_plan_url'] : '';
$map_url        = isset( $card['map_url'] ) ? (string) $card['map_url'] : '';
$video_url      = isset( $card['video_url'] ) ? (string) $card['video_url'] : '';
$video_text     = isset( $card['video_text'] ) ? (string) $card['video_text'] : '';
$card_context   = isset( $card['tracking_context'] ) ? sanitize_key( (string) $card['tracking_context'] ) : 'latest_offer_card';
$whatsapp_url   = function_exists( 'pera_latest_offers_whatsapp_url' ) ? pera_latest_offers_whatsapp_url( $property_title, $property_url, $card_context ) : '';
$whatsapp_type  = 'citizenship_property_card' === $card_context ? 'citizenship_property_card' : 'latest_offer_card';
?>
<article class="pera-latest-offer-card slider-card pera-card-shell" aria-label="<?php echo esc_attr( pera_ml_ui( 'Latest offer card', 'theme.partials.latest-offers-card.latest_offer_card' ) ); ?>">
	<div class="pera-latest-offer-card__pills">
		<?php if ( '' !== $region_name ) : ?>
			<span class="pill pill--green"><?php echo esc_html( $region_name ); ?></span>
		<?php endif; ?>
		<?php if ( '' !== $district_name ) : ?>
			<span class="pill pill--green"><?php echo esc_html( $district_name ); ?></span>
		<?php endif; ?>
	</div>

	<h3 class="pera-latest-offer-card__title">
		<?php if ( '' !== $property_url ) : ?>
			<a href="<?php echo esc_url( $property_url ); ?>"><?php echo esc_html( $property_title ); ?></a>
		<?php else : ?>
			<?php echo esc_html( $property_title ); ?>
		<?php endif; ?>
	</h3>

	<div class="pera-latest-offer-card__summary">
		<p class="pera-latest-offer-card__heading"><?php echo esc_html( pera_ml_ui( 'Apartment details', 'theme.partials.latest-offers-card.apartment_details' ) ); ?></p>
		<?php if ( '' !== $list_price && '—' !== $list_price ) : ?>
			<p class="pera-latest-offer-card__list"><?php echo esc_html( sprintf( pera_ml_ui( 'List price: %s', 'theme.partials.latest-offers-card.list_price_value' ), $list_price ) ); ?></p>
		<?php endif; ?>
		<p class="pera-latest-offer-card__cash"><?php echo esc_html( sprintf( pera_ml_ui( 'Cash price: %s', 'theme.partials.latest-offers-card.cash_price_value' ), $cash_price ) ); ?></p>
		<p class="pera-latest-offer-card__meta">
			<?php if ( ctype_digit( $type ) ) : ?>
				<span><?php echo esc_html( sprintf( pera_ml_ui( 'Type: %s bed', 'theme.partials.latest-offers-card.type_bed_value' ), $type ) ); ?></span>
			<?php else : ?>
				<span><?php echo esc_html( sprintf( pera_ml_ui( 'Type: %s', 'theme.partials.latest-offers-card.type_value' ), $type ) ); ?></span>
			<?php endif; ?>
			<span aria-hidden="true">•</span>
			<span><?php echo esc_html( sprintf( pera_ml_ui( 'Net: %s', 'theme.partials.latest-offers-card.net_value' ), $net_sqm ) ); ?></span>
			<span aria-hidden="true">•</span>
			<span><?php echo esc_html( sprintf( pera_ml_ui( 'Gross: %s', 'theme.partials.latest-offers-card.gross_value' ), $gross_sqm ) ); ?></span>
			<?php if ( '' !== $floor ) : ?>
				<span aria-hidden="true">•</span>
				<span><?php echo esc_html( $floor ); ?></span>
			<?php endif; ?>
		</p>
	</div>

		<div class="pera-latest-offer-card__media">
			<?php if ( '' !== $project_name ) : ?>
				<span class="pill pill--brand pill--sm pera-latest-offer-card__project-overlay">
					<?php echo esc_html( $project_name ); ?>
				</span>
			<?php endif; ?>
		<?php if ( '' !== $map_url || '' !== $video_url ) : ?>
			<div class="pera-latest-offer-card__media-actions">
			<?php if ( '' !== $map_url ) : ?>
				<a class="pill pill--subtle pera-latest-offer-card__pill pera-latest-offer-card__pill--map" href="<?php echo esc_url( $map_url ); ?>" target="_blank" rel="noopener noreferrer">
				<svg class="icon pera-latest-offer-card__icon" aria-hidden="true" width="16" height="16">
					<use href="#icon-map" xlink:href="#icon-map"></use>
				</svg>
				<span><?php echo esc_html( pera_ml_ui( 'Map', 'theme.partials.latest-offers-card.map' ) ); ?></span>
			</a>
			<?php endif; ?>
			<?php if ( '' !== $video_url ) : ?>
				<button type="button" class="pill pill--subtle pera-latest-offer-card__pill pera-latest-offer-card__pill--video" data-pera-offer-video-open data-video-url="<?php echo esc_url( $video_url ); ?>" data-video-text="<?php echo esc_attr( $video_text ); ?>" aria-label="<?php echo esc_attr( sprintf( pera_ml_ui( 'Watch video for %s', 'theme.partials.latest-offers-card.watch_video_for' ), $property_title ) ); ?>">
					<svg class="icon pera-latest-offer-card__icon" aria-hidden="true" width="16" height="16" viewBox="0 0 16 16"><path d="M5 3.5v9l7-4.5-7-4.5z"></path></svg>
					<span><?php echo esc_html( pera_ml_ui( 'Watch video', 'theme.partials.latest-offers-card.watch_video' ) ); ?></span>
				</button>
			<?php endif; ?>
			</div>
		<?php endif; ?>

			<?php if ( '' !== $whatsapp_url ) : ?>
				<a class="pill pill--subtle pera-latest-offer-card__pill pera-latest-offer-card__pill--blue pera-latest-offer-card__cta" href="<?php echo esc_url( $whatsapp_url ); ?>" target="_blank" rel="noopener noreferrer" data-whatsapp="1" data-whatsapp-type="<?php echo esc_attr( $whatsapp_type ); ?>" data-track-channel="whatsapp" data-track-intent="high" data-track-source="card" data-track-context="<?php echo esc_attr( $whatsapp_type ); ?>" data-track-ga4-event="whatsapp_click" data-track-crm-event="whatsapp_click">
				<span><?php echo esc_html( pera_ml_ui( 'Ask about this property', 'theme.partials.latest-offers-card.ask_about_this_property' ) ); ?></span>
				<svg class="icon pera-latest-offer-card__icon" aria-hidden="true" width="16" height="16">
					<use href="#icon-whatsapp" xlink:href="#icon-whatsapp"></use>
				</svg>
			</a>
		<?php endif; ?>
		<?php if ( $image_id > 0 ) : ?>
			<?php
			echo wp_get_attachment_image(
				$image_id,
				'large',
				false,
				array(
					'class'    => 'pera-latest-offer-card__img',
					'alt'      => esc_attr( $property_title ),
					'loading'  => 'lazy',
					'decoding' => 'async',
				)
			);
			?>
		<?php else : ?>
			<div class="pera-latest-offer-card__placeholder" aria-hidden="true"></div>
		<?php endif; ?>
	</div>

		<div class="pera-latest-offer-card__utility">
			<?php if ( '' !== $floor_plan_url ) : ?>
				<a class="pill pill--subtle pera-latest-offer-card__pill" href="<?php echo esc_url( $floor_plan_url ); ?>" target="_blank" rel="noopener noreferrer">
				<svg class="icon pera-latest-offer-card__icon" aria-hidden="true" width="16" height="16">
					<use href="#icon-floor-plan" xlink:href="#icon-floor-plan"></use>
				</svg>
				<span><?php echo esc_html( pera_ml_ui( 'Floor plan', 'theme.partials.latest-offers-card.floor_plan' ) ); ?></span>
			</a>
		<?php endif; ?>

			<?php if ( pera_is_portfolio_token_page() && '' !== $notes ) : ?>
				<details class="pera-latest-offer-card__note">
					<summary class="pill pill--subtle pera-latest-offer-card__pill">
					<svg class="icon pera-latest-offer-card__icon" aria-hidden="true" width="16" height="16">
						<use href="#icon-notes" xlink:href="#icon-notes"></use>
					</svg>
					<span><?php echo esc_html( pera_ml_ui( 'Notes', 'theme.partials.latest-offers-card.notes' ) ); ?></span>
				</summary>
				<div class="pera-latest-offer-card__note-panel"><?php echo nl2br( esc_html( $notes ) ); ?></div>
			</details>
		<?php endif; ?>
	</div>
</article>
