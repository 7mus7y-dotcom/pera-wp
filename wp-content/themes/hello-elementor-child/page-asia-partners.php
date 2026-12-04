<?php
/**
 * Template Name: Asia Partner Programme
 */
defined( 'ABSPATH' ) || exit;
if ( ! pera_asia_partner_allowed() ) return;

$preview = pera_asia_partner_preview();
$landing_url = $preview ? add_query_arg( 'asia_partner_preview', 'landing', home_url( '/' ) ) : get_permalink();
$hero_image = $preview ? 0 : get_post_thumbnail_id();
get_header();
?>
<main id="primary" class="site-main asia-partners">
	<section class="hero hero--left asia-partners__hero">
		<?php echo wp_get_attachment_image( $hero_image ?: 55484, 'full', false, array( 'class' => 'hero-media', 'loading' => 'eager', 'fetchpriority' => 'high', 'alt' => '' ) ); ?>
		<div class="hero-overlay" aria-hidden="true"></div>
		<div class="hero-content">
			<div class="asia-partners__markets"><?php echo esc_html( pera_ml_ui( 'Mainland China · Hong Kong · Singapore', 'theme.template.page_asia_partners.markets', null, array( 'zh' => '中国大陆 · 香港 · 新加坡' ) ) ); ?></div>
			<h1><?php echo esc_html( pera_ml_ui( 'Istanbul property advisory for your clients', 'theme.template.page_asia_partners.title', null, array( 'zh' => '为您的客户提供伊斯坦布尔房产顾问服务' ) ) ); ?></h1>
			<p class="lead"><?php echo esc_html( pera_ml_ui( 'Local sourcing, purchase coordination and after-sales support for property agents, wealth managers and private client advisers.', 'theme.template.page_asia_partners.intro', null, array( 'zh' => '为房产代理、财富管理机构及私人客户顾问提供伊斯坦布尔房源筛选、购置协调和售后支持。' ) ) ); ?></p>
			<div class="hero-actions">
				<a class="btn btn--solid btn--blue" href="#contact"><?php echo esc_html( pera_ml_ui( 'Discuss a partnership', 'theme.template.page_asia_partners.cta', null, array( 'zh' => '洽谈合作' ) ) ); ?></a>
				<?php foreach ( array( 'en' => 'English', 'zh' => '简体中文' ) as $language => $label ) : ?>
					<?php if ( pera_ml_current_language() === $language ) continue; ?>
					<a class="btn btn--ghost btn--white" lang="<?php echo esc_attr( $language ); ?>" href="<?php echo esc_url( apply_filters( 'pera_ml_switcher_url', pera_ml_url( $landing_url, $language ), $language ) ); ?>"><?php echo esc_html( $label ); ?></a>
				<?php endforeach; ?>
			</div>
		</div>
	</section>

	<section class="section asia-partners__section" aria-labelledby="asia-partners-services">
		<div class="container">
			<h2 id="asia-partners-services"><?php echo esc_html( pera_ml_ui( 'What Pera handles in Istanbul', 'theme.template.page_asia_partners.services', null, array( 'zh' => 'Pera 在伊斯坦布尔为您提供的服务' ) ) ); ?></h2>
			<div class="asia-partners__services">
				<article>
					<h3><?php echo esc_html( pera_ml_ui( 'Sourcing and viewings', 'theme.template.page_asia_partners.sourcing', null, array( 'zh' => '房源筛选与看房' ) ) ); ?></h3>
					<p><?php echo esc_html( pera_ml_ui( 'We shortlist new-build and resale properties against the client’s brief, explain the trade-offs and arrange viewings.', 'theme.template.page_asia_partners.sourcing_copy', null, array( 'zh' => '我们根据客户需求筛选新盘及二手房，说明各选项的优缺点，并安排看房。' ) ) ); ?></p>
				</article>
				<article>
					<h3><?php echo esc_html( pera_ml_ui( 'Purchase coordination', 'theme.template.page_asia_partners.purchase', null, array( 'zh' => '购置协调' ) ) ); ?></h3>
					<p><?php echo esc_html( pera_ml_ui( 'We coordinate the purchase locally, from agreeing terms through title transfer. Where relevant, we can also coordinate citizenship compliance services.', 'theme.template.page_asia_partners.purchase_copy', null, array( 'zh' => '从商定交易条件到产权过户，我们在当地协调购置流程。如有需要，也可协调投资入籍合规服务。' ) ) ); ?></p>
				</article>
				<article>
					<h3><?php echo esc_html( pera_ml_ui( 'After-sales and management', 'theme.template.page_asia_partners.after_sales', null, array( 'zh' => '售后与物业管理' ) ) ); ?></h3>
					<p><?php echo esc_html( pera_ml_ui( 'After completion, we can help with handover, lettings and ongoing property management for clients who live overseas.', 'theme.template.page_asia_partners.after_sales_copy', null, array( 'zh' => '交易完成后，我们可为居住海外的客户提供交房、出租及后续物业管理支持。' ) ) ); ?></p>
				</article>
			</div>
		</div>
	</section>

	<section class="section asia-partners__process" aria-labelledby="asia-partners-referrals">
		<div class="container">
			<h2 id="asia-partners-referrals"><?php echo esc_html( pera_ml_ui( 'How referrals work', 'theme.template.page_asia_partners.referrals', null, array( 'zh' => '客户转介流程' ) ) ); ?></h2>
			<ol class="asia-partners__steps">
				<li><?php echo esc_html( pera_ml_ui( 'Introduce the client and share their budget, timing and priorities.', 'theme.template.page_asia_partners.step_intro', null, array( 'zh' => '介绍客户，并告知预算、时间安排与主要需求。' ) ) ); ?></li>
				<li><?php echo esc_html( pera_ml_ui( 'Agree the brief, referral terms and how we’ll keep you updated.', 'theme.template.page_asia_partners.step_agree', null, array( 'zh' => '确认客户需求、转介条款及进度沟通方式。' ) ) ); ?></li>
				<li><?php echo esc_html( pera_ml_ui( 'Review a shortlist with your client, then let our Istanbul team coordinate viewings and next steps.', 'theme.template.page_asia_partners.step_action', null, array( 'zh' => '与客户一起审阅精选房源，再由伊斯坦布尔团队安排看房和后续流程。' ) ) ); ?></li>
			</ol>
			<p><?php echo esc_html( pera_ml_ui( 'For example, if a client wants a ready-to-let apartment but cannot travel immediately, we can brief you on the shortlist, arrange remote viewings and discuss management before they commit.', 'theme.template.page_asia_partners.example', null, array( 'zh' => '例如，如果客户希望购买可出租的公寓但暂时无法到访，我们可先向您介绍精选房源、安排远程看房，并在客户决定前讨论物业管理方案。' ) ) ); ?></p>
		</div>
	</section>

	<section class="section asia-partners__contact" id="contact" aria-labelledby="asia-partners-contact-title">
		<div class="container">
			<div class="asia-partners__contact-heading">
				<h2 id="asia-partners-contact-title"><?php echo esc_html( pera_ml_ui( 'Tell us about your firm and clients', 'theme.template.page_asia_partners.contact', null, array( 'zh' => '介绍您的机构与客户需求' ) ) ); ?></h2>
				<p><?php echo esc_html( pera_ml_ui( 'Tell us which market you serve and the types of Istanbul opportunities your clients are looking for.', 'theme.template.page_asia_partners.contact_copy', null, array( 'zh' => '请告诉我们您服务的市场，以及客户希望在伊斯坦布尔寻找哪类房产机会。' ) ) ); ?></p>
			</div>
			<?php
			get_template_part( 'parts/enquiry-form', null, array(
				'context' => 'asia-partner',
				'show_header' => false,
				'submit_label' => pera_ml_ui( 'Send partnership enquiry', 'theme.template.page_asia_partners.send', null, array( 'zh' => '发送合作咨询' ) ),
			) );
			?>
		</div>
	</section>
</main>
<?php get_footer(); ?>
