<?php
defined( 'ABSPATH' ) || exit;
if ( ! pera_asia_partner_allowed() ) return;
$partner_url = pera_asia_partner_url();
if ( ! $partner_url ) return;
?>
<section class="section asia-partner-teaser" aria-labelledby="asia-partner-teaser-title">
	<div class="container asia-partner-teaser__inner">
		<div>
			<h2 id="asia-partner-teaser-title"><?php echo esc_html( pera_ml_ui( 'An Istanbul property partner for your clients', 'theme.asia_partners.home.heading', null, array( 'zh' => '为您的客户提供伊斯坦布尔房产顾问服务' ) ) ); ?></h2>
			<p><?php echo esc_html( pera_ml_ui( 'We work with agents and private client advisers in mainland China, Hong Kong and Singapore, from the first shortlist through purchase and after-sales.', 'theme.asia_partners.home.intro', null, array( 'zh' => '我们与中国大陆、香港及新加坡的房产代理和私人客户顾问合作，从初步筛选房源到购置及售后，全程提供伊斯坦布尔本地支持。' ) ) ); ?></p>
		</div>
		<a class="btn btn--solid btn--blue" href="<?php echo esc_url( $partner_url ); ?>"><?php echo esc_html( pera_ml_ui( 'Explore the partnership', 'theme.asia_partners.home.link', null, array( 'zh' => '了解合作方式' ) ) ); ?></a>
	</div>
</section>
