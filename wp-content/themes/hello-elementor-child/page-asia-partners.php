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
			<h1><?php echo esc_html( pera_ml_ui( 'Your Istanbul partner for Turkish citizenship by investment', 'theme.template.page_asia_partners.title_cbi', null, array( 'zh' => '您的伊斯坦布尔土耳其投资入籍合作伙伴' ) ) ); ?></h1>
			<p class="lead"><?php echo esc_html( pera_ml_ui( 'We help agents, wealth managers and private client advisers source Istanbul property for citizenship by investment. Our local team coordinates property eligibility checks, the purchase and the citizenship process with our immigration lawyers.', 'theme.template.page_asia_partners.intro_cbi', null, array( 'zh' => '我们协助房产代理、财富管理机构及私人客户顾问筛选适合投资入籍的伊斯坦布尔房源。我们的本地团队负责协调房产资格核查及购置流程，并与移民律师合作跟进入籍流程。' ) ) ); ?></p>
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
					<h3><?php echo esc_html( pera_ml_ui( 'Citizenship by investment', 'theme.template.page_asia_partners.sourcing_cbi', null, array( 'zh' => '投资入籍' ) ) ); ?></h3>
					<p><?php echo esc_html( pera_ml_ui( 'We assess whether shortlisted properties meet the citizenship programme’s requirements, coordinate purchase documentation and support the Certificate of Conformity process. Our immigration lawyers advise on personal eligibility and handle the citizenship application.', 'theme.template.page_asia_partners.sourcing_copy_cbi', null, array( 'zh' => '我们核查候选房产是否符合投资入籍计划的要求，协调购置文件，并协助办理合规证明。移民律师就申请人的资格提供意见并办理入籍申请。' ) ) ); ?></p>
				</article>
				<article>
					<h3><?php echo esc_html( pera_ml_ui( 'Property sourcing and purchase', 'theme.template.page_asia_partners.purchase_cbi', null, array( 'zh' => '房源筛选与购置' ) ) ); ?></h3>
					<p><?php echo esc_html( pera_ml_ui( 'We shortlist new-build and resale properties against the client’s brief, arrange in-person or remote viewings and coordinate the purchase through title transfer.', 'theme.template.page_asia_partners.purchase_copy_cbi', null, array( 'zh' => '我们根据客户需求筛选新盘和二手房，安排现场或远程看房，并协调购置流程直至产权过户。' ) ) ); ?></p>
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
				<li><?php echo esc_html( pera_ml_ui( 'Introduce the client and share their budget, timing and priorities, including whether citizenship is a goal.', 'theme.template.page_asia_partners.step_intro_cbi', null, array( 'zh' => '介绍客户并告知预算、时间安排和主要需求，包括是否以取得土耳其国籍为目标。' ) ) ); ?></li>
				<li><?php echo esc_html( pera_ml_ui( 'Agree the brief, referral terms and how we’ll keep you updated.', 'theme.template.page_asia_partners.step_agree', null, array( 'zh' => '确认客户需求、转介条款及进度沟通方式。' ) ) ); ?></li>
				<li><?php echo esc_html( pera_ml_ui( 'Review a shortlist with your client, then let our Istanbul team coordinate viewings and next steps.', 'theme.template.page_asia_partners.step_action', null, array( 'zh' => '与客户一起审阅精选房源，再由伊斯坦布尔团队安排看房和后续流程。' ) ) ); ?></li>
			</ol>
			<p><?php echo esc_html( pera_ml_ui( 'For a client who wants citizenship and rental income, we can explain which shortlisted properties are worth taking through eligibility checks and discuss who would manage the property after completion.', 'theme.template.page_asia_partners.example_cbi', null, array( 'zh' => '如果客户希望取得国籍并获得租金收入，我们可说明哪些候选房产值得进一步核查入籍资格，并讨论交易完成后的物业管理安排。' ) ) ); ?></p>
		</div>
	</section>

	<section class="section asia-partners__contact" id="contact" aria-labelledby="asia-partners-contact-title">
		<div class="container">
			<div class="asia-partners__contact-heading">
				<h2 id="asia-partners-contact-title"><?php echo esc_html( pera_ml_ui( 'Tell us about your firm and clients', 'theme.template.page_asia_partners.contact', null, array( 'zh' => '介绍您的机构与客户需求' ) ) ); ?></h2>
				<p><?php echo esc_html( pera_ml_ui( 'Tell us which market you serve and whether your clients are looking for Turkish citizenship by investment, Istanbul property advisory or both.', 'theme.template.page_asia_partners.contact_copy_cbi', null, array( 'zh' => '请告诉我们您服务的市场，以及客户需要土耳其投资入籍服务、伊斯坦布尔房产顾问服务，还是两者兼有。' ) ) ); ?></p>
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
