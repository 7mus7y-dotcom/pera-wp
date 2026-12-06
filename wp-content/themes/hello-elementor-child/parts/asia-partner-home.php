<?php
defined( 'ABSPATH' ) || exit;
if ( ! pera_asia_partner_allowed() ) return;
$partner_url = pera_asia_partner_url();
if ( ! $partner_url ) return;

// Existing Bosphorus photograph from the Çiftçi Towers listing.
$partner_photo = wp_get_attachment_image( 58382, 'large', false, array(
	'class'    => 'asia-partner-teaser__image',
	'alt'      => '',
	'loading'  => 'lazy',
	'decoding' => 'async',
	'sizes'    => '(min-width: 1100px) 520px, (min-width: 769px) 44vw, 100vw',
) );
?>
<section class="section asia-partner-teaser" aria-labelledby="asia-partner-teaser-title">
	<div class="container">
		<div class="asia-partner-teaser__inner<?php if ( $partner_photo ) : ?> asia-partner-teaser__inner--with-photo<?php endif; ?>">
			<div class="asia-partner-teaser__copy">
				<p class="asia-partner-teaser__markets"><?php echo esc_html( pera_ml_ui( 'Mainland China · Hong Kong · Singapore', 'theme.template.page_asia_partners.markets', null, array( 'zh' => '中国大陆 · 香港 · 新加坡' ) ) ); ?></p>
				<h2 id="asia-partner-teaser-title"><?php echo esc_html( pera_ml_ui( 'Turkish citizenship by investment for your clients', 'theme.asia_partners.home.heading_cbi', null, array( 'zh' => '为您的客户提供土耳其投资入籍服务' ) ) ); ?></h2>
				<p class="asia-partner-teaser__intro"><?php echo esc_html( pera_ml_ui( 'We help agents and private client advisers source Istanbul property, assess it for Turkish citizenship by investment and support clients through purchase and beyond.', 'theme.asia_partners.home.partner_support_cbi', null, array( 'zh' => '我们协助房产代理及私人客户顾问筛选伊斯坦布尔房源、核查房产是否符合土耳其投资入籍要求，并为客户提供购置及售后支持。' ) ) ); ?></p>
				<a class="btn btn--solid btn--white asia-partner-teaser__link" href="<?php echo esc_url( $partner_url ); ?>"><?php echo esc_html( pera_ml_ui( 'Explore the partnership', 'theme.asia_partners.home.link', null, array( 'zh' => '了解合作方式' ) ) ); ?></a>
			</div>
			<?php if ( $partner_photo ) : ?>
				<div class="asia-partner-teaser__photo">
					<?php echo $partner_photo; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				</div>
			<?php endif; ?>
		</div>
	</div>
</section>
