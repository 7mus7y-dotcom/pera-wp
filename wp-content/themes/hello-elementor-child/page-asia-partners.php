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
				<li><?php echo esc_html( pera_ml_ui( 'We record the introduction and agree referral terms, who will contact the client and when you would like progress updates before we start work.', 'theme.template.page_asia_partners.step_agree_partner', null, array( 'zh' => '我们会记录客户转介，并在开展工作前与您确认转介条款、由谁联系客户，以及何时向您汇报进度。' ) ) ); ?></li>
				<li><?php echo esc_html( pera_ml_ui( 'We share a shortlist you can review with your client, then coordinate viewings, property checks and the purchase. We keep you updated at the milestones we agree together.', 'theme.template.page_asia_partners.step_action_partner', null, array( 'zh' => '我们会提供精选房源供您与客户一同审阅，随后协调看房、房产核查及购置流程，并在双方约定的关键节点向您汇报进度。' ) ) ); ?></li>
			</ol>
		</div>
	</section>

	<section class="section asia-partners__section" aria-labelledby="asia-partners-shortlist">
		<div class="container">
			<h2 id="asia-partners-shortlist"><?php echo esc_html( pera_ml_ui( 'What a partner shortlist looks like', 'theme.template.page_asia_partners.shortlist_title', null, array( 'zh' => '合作伙伴房源清单示例' ) ) ); ?></h2>
			<p><?php echo esc_html( pera_ml_ui( 'These examples show the information we share with a partner. They are illustrative and do not represent available properties or confirmed citizenship eligibility.', 'theme.template.page_asia_partners.shortlist_intro', null, array( 'zh' => '以下示例说明我们与合作伙伴分享的信息。示例仅供参考，不代表在售房源或已确认的入籍资格。' ) ) ); ?></p>
			<ul>
				<li><strong><?php echo esc_html( pera_ml_ui( 'New-build apartment near a metro station', 'theme.template.page_asia_partners.shortlist_new', null, array( 'zh' => '地铁站附近的新建公寓' ) ) ); ?></strong><p><?php echo esc_html( pera_ml_ui( 'Example asking price: US$435,000. Fits a client looking for a modern home near transport. Next step: Pera checks the title and available transaction documentation before recommending it for a citizenship purchase.', 'theme.template.page_asia_partners.shortlist_new_copy', null, array( 'zh' => '示例要价：43.5 万美元。适合希望购买交通便利的现代住宅的客户。下一步：Pera 核查产权及可取得的交易文件，再决定是否推荐该房产用于投资入籍。' ) ) ); ?></p></li>
				<li><strong><?php echo esc_html( pera_ml_ui( 'Tenanted resale apartment', 'theme.template.page_asia_partners.shortlist_resale', null, array( 'zh' => '带租约的二手公寓' ) ) ); ?></strong><p><?php echo esc_html( pera_ml_ui( 'Example asking price: US$465,000. Fits a client who wants rental income from an existing tenancy. Next step: Pera reviews the tenancy, title and citizenship documentation before the client commits.', 'theme.template.page_asia_partners.shortlist_resale_copy', null, array( 'zh' => '示例要价：46.5 万美元。适合希望通过现有租约获得租金收入的客户。下一步：Pera 在客户作出购买决定前审查租约、产权及入籍所需文件。' ) ) ); ?></p></li>
			</ul>
		</div>
	</section>

	<?php
	// The admin preview runs on the homepage, so read the partner page's fields explicitly.
	$faq_page = $preview ? get_page_by_path( 'asia-partners' ) : get_queried_object();
	$faq_items = $faq_page instanceof WP_Post
		&& 'page-asia-partners.php' === get_page_template_slug( $faq_page )
		&& function_exists( 'pera_get_single_post_faq_v2_items' )
		? pera_get_single_post_faq_v2_items( $faq_page->ID )
		: array();
	?>
	<?php if ( $faq_items && function_exists( 'pera_render_faq_html' ) ) : ?>
		<div class="section asia-partners__process">
			<div class="container">
				<?php pera_render_faq_html( $faq_items, pera_ml_ui( 'Partner questions', 'theme.template.page_asia_partners.faq_title', null, array( 'zh' => '合作伙伴常见问题' ) ) ); ?>
			</div>
		</div>
	<?php endif; ?>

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
