<?php
/**
 * Template Name: Join Our Team
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

$project_sales = array(
    'title' => pera_ml_ui( 'Project Sales Specialist – Istanbul European Side', 'theme.template.page_join_our_team.project_sales_specialist_title', null, array( 'tr' => 'Proje Satış Uzmanı – İstanbul Avrupa Yakası' ) ),
    'intro' => pera_ml_ui( 'At Pera Property, we are building our sales team for a new and prestigious branded residential development for which we have taken on sales representation in Istanbul’s European Side.', 'theme.template.page_join_our_team.project_sales_intro', null, array( 'tr' => 'Pera Property olarak, İstanbul Avrupa Yakası’nda satış yetkisini üstlendiğimiz yeni ve prestijli bir markalı konut projesi için satış ekibimizi oluşturuyoruz.' ) ),
    'openings' => pera_ml_ui( 'We will employ 4 Project Sales Specialists to work at our project sales office.', 'theme.template.page_join_our_team.project_sales_openings', null, array( 'tr' => 'Proje satış ofisimizde görev almak üzere 4 Proje Satış Uzmanı istihdam edilecektir.' ) ),
    'qualifications_heading' => pera_ml_ui( 'Qualifications', 'theme.template.page_join_our_team.project_sales_qualifications_heading', null, array( 'tr' => 'Aranan Nitelikler' ) ),
    'qualifications' => array(
        pera_ml_ui( 'At least 3 years of sales experience in the real estate sector.', 'theme.template.page_join_our_team.project_sales_qualification_experience', null, array( 'tr' => 'Gayrimenkul sektöründe en az 3 yıl satış deneyimi,' ) ),
        pera_ml_ui( 'Sales experience with upper-segment branded residential developments.', 'theme.template.page_join_our_team.project_sales_qualification_branded_residences', null, array( 'tr' => 'Üst segment markalı konut projelerinde satış deneyimi,' ) ),
        pera_ml_ui( 'Skilled in customer relations, negotiation and sales closing.', 'theme.template.page_join_our_team.project_sales_qualification_customer_sales', null, array( 'tr' => 'Müşteri ilişkileri, müzakere ve satış kapama süreçlerinde yetkin,' ) ),
        pera_ml_ui( 'Strong communication and representation skills.', 'theme.template.page_join_our_team.project_sales_qualification_communication', null, array( 'tr' => 'Güçlü iletişim ve temsil becerilerine sahip,' ) ),
        pera_ml_ui( 'A target- and results-oriented work discipline.', 'theme.template.page_join_our_team.project_sales_qualification_results', null, array( 'tr' => 'Hedef ve sonuç odaklı çalışma disiplinine sahip,' ) ),
        pera_ml_ui( 'Able to adapt to a corporate working culture.', 'theme.template.page_join_our_team.project_sales_qualification_corporate', null, array( 'tr' => 'Kurumsal çalışma kültürüne uyum sağlayabilecek.' ) ),
    ),
    'position_heading' => pera_ml_ui( 'Position Information', 'theme.template.page_join_our_team.project_sales_position_heading', null, array( 'tr' => 'Pozisyon Bilgileri' ) ),
    'location_label' => pera_ml_ui( 'Work location', 'theme.template.page_join_our_team.project_sales_location_label', null, array( 'tr' => 'Çalışma lokasyonu' ) ),
    'location' => pera_ml_ui( 'Istanbul – European Side', 'theme.template.page_join_our_team.project_sales_location', null, array( 'tr' => 'İstanbul – Avrupa Yakası' ) ),
    'openings_label' => pera_ml_ui( 'Number of hires', 'theme.template.page_join_our_team.project_sales_openings_label', null, array( 'tr' => 'Alınacak kişi sayısı' ) ),
    'position_label' => pera_ml_ui( 'Position', 'theme.template.page_join_our_team.project_sales_position_label', null, array( 'tr' => 'Pozisyon' ) ),
    'application_heading' => pera_ml_ui( 'Application', 'theme.template.page_join_our_team.project_sales_application_heading', null, array( 'tr' => 'Başvuru' ) ),
    'application' => pera_ml_ui( 'Only applications submitted with a CV will be considered.', 'theme.template.page_join_our_team.project_sales_application', null, array( 'tr' => 'Yalnızca özgeçmiş (CV) ile yapılan başvurular değerlendirmeye alınacaktır.' ) ),
    'application_email_body' => pera_ml_ui( 'Please attach your CV to your email.', 'theme.template.page_join_our_team.project_sales_application_email_body', null, array( 'tr' => 'Lütfen e-postanıza özgeçmişinizi (CV) ekleyin.' ) ),
    'apply_button' => pera_ml_ui( 'Apply with your CV', 'theme.template.page_join_our_team.project_sales_apply_button', null, array( 'tr' => 'CV’niz ile başvurun' ) ),
);

$project_sales_schema_description = '<p>' . esc_html( $project_sales['intro'] ) . '</p><p>' . esc_html( $project_sales['openings'] ) . '</p><h3>' . esc_html( $project_sales['qualifications_heading'] ) . '</h3><ul>';
foreach ( $project_sales['qualifications'] as $qualification ) {
    $project_sales_schema_description .= '<li>' . esc_html( $qualification ) . '</li>';
}
$project_sales_schema_description .= '</ul><h3>' . esc_html( $project_sales['position_heading'] ) . '</h3><ul><li>' . esc_html( $project_sales['location_label'] . ': ' . $project_sales['location'] ) . '</li><li>' . esc_html( $project_sales['openings_label'] . ': 4' ) . '</li><li>' . esc_html( $project_sales['position_label'] . ': ' . $project_sales['title'] ) . '</li></ul><h3>' . esc_html( $project_sales['application_heading'] ) . '</h3><p>' . esc_html( $project_sales['application'] ) . '</p>';

add_action( 'wp_head', static function () use ( $project_sales, $project_sales_schema_description ) {
    $post_id = (int) get_queried_object_id();
    $schema = array(
        '@context'           => 'https://schema.org',
        '@type'              => 'JobPosting',
        'title'              => $project_sales['title'],
        'description'        => $project_sales_schema_description,
        'datePosted'         => get_post_time( 'c', true, $post_id ),
        'hiringOrganization' => array(
            '@type' => 'Organization',
            'name'  => 'Pera Property',
            'sameAs' => home_url( '/' ),
        ),
        'jobLocation'        => array(
            '@type'   => 'Place',
            'address' => array(
                '@type'           => 'PostalAddress',
                'addressLocality' => 'Istanbul',
                'addressRegion'   => 'European Side',
                'addressCountry'  => 'TR',
            ),
        ),
        'totalJobOpenings'   => 4,
    );

    echo '<script type="application/ld+json">' . wp_json_encode( $schema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . '</script>' . "\n";
}, 12 );

add_filter( 'pre_get_document_title', static function ( $title ) use ( $project_sales ) {
    return $project_sales['title'] . ' | Pera Property';
}, 30 );

get_header();
?>

<main id="primary" class="site-main">

    <!-- =====================================
     HERO – CAREERS
     Canonical structure + fallback background
     ===================================== -->
        <section class="hero hero--center hero--careers" id="careers-hero">
        
          <div class="hero__media" aria-hidden="true">
            <?php
              // Optional featured image support for the future
              $hero_img_id = get_post_thumbnail_id();
        
              if ( $hero_img_id ) {
                echo wp_get_attachment_image(
                  $hero_img_id,
                  'full',
                  false,
                  array(
                    'class'    => 'hero-media',
                    'loading'  => 'eager',
                    'decoding' => 'async',
                  )
                );
              } else {
                // Fallback background (vopbesiktas.svg – attachment ID 55756)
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
              }
            ?>
            <div class="hero-overlay" aria-hidden="true"></div>
          </div>
        
          <div class="hero-content">
            <div class="pill pill--brand"><?php echo esc_html( pera_ml_ui( 'Careers at Pera Property', 'theme.template.page_join_our_team.careers_at_pera_property', null, array( 'tr' => 'Pera Property’de Kariyer' ) ) ); ?></div>
        
            <h1><?php echo esc_html( pera_ml_ui( 'Join our team in Istanbul.', 'theme.template.page_join_our_team.join_our_team_in_istanbul', null, array( 'tr' => 'İstanbul’daki ekibimize katılın.' ) ) ); ?></h1>
        
            <p class="lead">
              <?php echo esc_html( pera_ml_ui( 'We’re always interested in meeting talented people who are passionate about
              Istanbul real estate, client service and building long-term relationships.', 'theme.template.page_join_our_team.we_re_always_interested_in_meeting_talented_people_who_are_passionate_ab', null, array( 'tr' => 'İstanbul gayrimenkul piyasasına ilgi duyan, müşteri hizmetlerine önem veren ve uzun vadeli ilişkiler kurmayı seven yetenekli kişilerle tanışmak isteriz.' ) ) ); ?>
            </p>
        
            <div class="hero-actions flex-center">
              <a href="#open-roles" class="btn btn--solid btn--blue">
                <?php echo esc_html( pera_ml_ui( 'View open positions', 'theme.template.page_join_our_team.view_open_positions', null, array( 'tr' => 'Açık pozisyonları inceleyin' ) ) ); ?>
              </a>
              <?php if ( 'tr' !== pera_ml_current_language() ) : ?>
                <a class="btn btn--ghost btn--white" href="<?php echo esc_url( pera_ml_url( get_permalink(), 'tr' ) ); ?>" hreflang="tr-TR" lang="tr">Türkçe oku</a>
              <?php endif; ?>
            </div>
          </div>
        
        </section>



    <!-- WHY WORK WITH PERA -->
    <section class="section">
        <div class="content-panel-box">
            <div class="content-panel-grid">

                <div>
                    <header class="section-header">
                        <h2><?php echo esc_html( pera_ml_ui( 'Why work with Pera?', 'theme.template.page_join_our_team.why_work_with_pera', null, array( 'tr' => 'Neden Pera Property?' ) ) ); ?></h2>
                        <p>
                            <?php echo esc_html( pera_ml_ui( 'We combine an entrepreneurial culture with the stability of a well-established
                            Istanbul agency. You’ll work directly with international investors, local owners
                            and developers on meaningful transactions.', 'theme.template.page_join_our_team.we_combine_an_entrepreneurial_culture_with_the_stability_of_a_well_estab', null, array( 'tr' => 'Girişimci bir çalışma kültürünü, İstanbul’da köklü bir gayrimenkul şirketinin sunduğu istikrarla birleştiriyoruz. Satış ve kiralama işlemlerinde uluslararası yatırımcılar, yerel mülk sahipleri ve proje geliştiricileriyle doğrudan çalışırsınız.' ) ) ); ?>
                        </p>
                    </header>

                    <ul class="checklist checklist--circle">
                        <li>
                            <?php echo esc_html( pera_ml_ui( 'Hands-on experience across sales, lettings and investment.', 'theme.template.page_join_our_team.hands_on_experience_across_sales_lettings_and_investment', null, array( 'tr' => 'Satış, kiralama ve yatırım alanlarında uygulamalı deneyim.' ) ) ); ?>
                        </li>
                        <li>
                            <?php echo esc_html( pera_ml_ui( 'Work with international clients every day.', 'theme.template.page_join_our_team.work_with_international_clients_every_day', null, array( 'tr' => 'Her gün uluslararası müşterilerle çalışma fırsatı.' ) ) ); ?>
                        </li>
                        <li>
                            <?php echo esc_html( pera_ml_ui( 'Training and mentoring from senior consultants.', 'theme.template.page_join_our_team.training_and_mentoring_from_senior_consultants', null, array( 'tr' => 'Kıdemli danışmanlardan eğitim ve mentorluk.' ) ) ); ?>
                        </li>
                        <li>
                            <?php echo esc_html( pera_ml_ui( 'Central Istanbul location, modern working environment.', 'theme.template.page_join_our_team.central_istanbul_location_modern_working_environment', null, array( 'tr' => 'İstanbul’un merkezinde modern bir çalışma ortamı.' ) ) ); ?>
                        </li>
                    </ul>
                </div>

                 <!-- <div>
                    <div class="media-frame">
                        <img class="media-embed"
                             src="<?php echo get_stylesheet_directory_uri(); ?>/images/team-office.jpg"
                             alt="<?php echo esc_attr( pera_ml_ui( 'Pera Property team in Istanbul office', 'theme.template.page_join_our_team.alt.pera_property_team_in_istanbul_office', null, array( 'tr' => 'Pera Property ekibi İstanbul ofisinde' ) ) ); ?>">
                    </div>
                </div>-->

            </div>
        </div>
    </section>


    <!-- OPEN ROLES -->
    <section id="open-roles" class="section section-soft">
        <div class="section-header section-header--center">
            <h2><?php echo esc_html( pera_ml_ui( 'Current open positions', 'theme.template.page_join_our_team.current_open_positions', null, array( 'tr' => 'Açık pozisyonlar' ) ) ); ?></h2>
            <p><?php echo esc_html( pera_ml_ui( 'Email your CV to info@peraproperty.com with the role in the subject line. We also welcome general applications.', 'theme.template.page_join_our_team.application_email', null, array( 'tr' => 'Özgeçmişinizi konu satırına pozisyon adını yazarak info@peraproperty.com adresine gönderin. Genel başvuruları da kabul ediyoruz.' ) ) ); ?></p>
        </div>

        <div class="feature-grid">

            <!-- ROLE 1 -->
            <article class="feature-card">
                <div class="feature-card-header">
                    <h3><?php echo esc_html( pera_ml_ui( 'Senior Property Consultant', 'theme.template.page_join_our_team.senior_property_consultant', null, array( 'tr' => 'Kıdemli Gayrimenkul Danışmanı' ) ) ); ?></h3>
                    <p class="price-tag"><?php echo esc_html( pera_ml_ui( 'Full-time · Istanbul', 'theme.template.page_join_our_team.full_time_istanbul', null, array( 'tr' => 'Tam zamanlı · İstanbul' ) ) ); ?></p>
                </div>
                <div class="feature-card-body">
                    <ul class="checklist checklist--circle">
                        <li>
                            <?php echo esc_html( pera_ml_ui( 'Advise international and local buyers on Istanbul property.', 'theme.template.page_join_our_team.advise_international_and_local_buyers_on_istanbul_property', null, array( 'tr' => 'İstanbul’da gayrimenkul almak isteyen yerli ve yabancı müşterilere danışmanlık vermek.' ) ) ); ?>
                        </li>
                        <li>
                            <?php echo esc_html( pera_ml_ui( 'Manage a portfolio of new-build and resale listings.', 'theme.template.page_join_our_team.manage_a_portfolio_of_new_build_and_resale_listings', null, array( 'tr' => 'Yeni projeler ve ikinci el gayrimenkullerden oluşan bir portföyü yönetmek.' ) ) ); ?>
                        </li>
                        <li>
                            <?php echo esc_html( pera_ml_ui( 'Fluent English required; Turkish a strong advantage.', 'theme.template.page_join_our_team.fluent_english_required_turkish_a_strong_advantage', null, array( 'tr' => 'Akıcı İngilizce şarttır, Türkçe bilmek önemli bir avantajdır.' ) ) ); ?>
                        </li>
                    </ul>
                </div>
                <div class="feature-card-footer">
                    <a href="mailto:info@peraproperty.com?subject=Application%20-%20Senior%20Property%20Consultant" class="btn btn--solid btn--blue"><?php echo esc_html( pera_ml_ui( 'Apply for this role', 'theme.template.page_join_our_team.apply_for_this_role', null, array( 'tr' => 'Bu pozisyona başvurun' ) ) ); ?></a>
                </div>
            </article>

            <!-- PROJECT_MARKETING -->
            <article class="feature-card">
                <div class="feature-card-header">
                    <h3><?php echo esc_html( pera_ml_ui( 'Project Marketing Specialist', 'theme.template.page_join_our_team.project_marketing_title', null, array( 'tr' => 'Proje Pazarlama Uzmanı' ) ) ); ?></h3>
                    <p class="price-tag"><?php echo esc_html( pera_ml_ui( 'Full-time · Istanbul', 'theme.template.page_join_our_team.full_time_istanbul', null, array( 'tr' => 'Tam zamanlı · İstanbul' ) ) ); ?></p>
                </div>
                <div class="feature-card-body">
                    <ul class="checklist checklist--circle">
                        <li>
                            <?php echo esc_html( pera_ml_ui( 'Plan the launch campaign for a new luxury residential development in Istanbul.', 'theme.template.page_join_our_team.project_marketing_campaigns', null, array( 'tr' => 'İstanbul’da yeni bir lüks konut projesinin lansman kampanyasını planlayın.' ) ) ); ?>
                        </li>
                        <li>
                            <?php echo esc_html( pera_ml_ui( 'Run Google and Meta ads and coordinate photography, video and social content.', 'theme.template.page_join_our_team.project_marketing_clients', null, array( 'tr' => 'Google ve Meta reklamlarını yönetin, fotoğraf ve video çekimleri ile sosyal medya içeriklerini koordine edin.' ) ) ); ?>
                        </li>
                        <li>
                            <?php echo esc_html( pera_ml_ui( 'Track which campaigns bring qualified buyers to the sales office.', 'theme.template.page_join_our_team.project_marketing_follow_up', null, array( 'tr' => 'Hangi kampanyaların satış ofisine alım potansiyeli yüksek müşteriler getirdiğini takip edin.' ) ) ); ?>
                        </li>
                    </ul>
                </div>
                <div class="feature-card-footer">
                    <a href="mailto:info@peraproperty.com?subject=Application%20-%20Project%20Marketing%20Specialist" class="btn btn--solid btn--blue"><?php echo esc_html( pera_ml_ui( 'Apply for this role', 'theme.template.page_join_our_team.apply_for_this_role', null, array( 'tr' => 'Bu pozisyona başvurun' ) ) ); ?></a>
                </div>
            </article>

            <!-- PROJECT_SALES -->
            <article class="feature-card">
                <div class="feature-card-header">
                    <h3><?php echo esc_html( $project_sales['title'] ); ?></h3>
                </div>
                <div class="feature-card-body">
                    <p><?php echo esc_html( $project_sales['intro'] ); ?></p>
                    <p><?php echo esc_html( $project_sales['openings'] ); ?></p>
                    <h4><?php echo esc_html( $project_sales['qualifications_heading'] ); ?></h4>
                    <ul class="checklist checklist--circle">
                        <?php foreach ( $project_sales['qualifications'] as $qualification ) : ?>
                            <li><?php echo esc_html( $qualification ); ?></li>
                        <?php endforeach; ?>
                    </ul>
                    <h4><?php echo esc_html( $project_sales['position_heading'] ); ?></h4>
                    <ul class="checklist checklist--circle">
                        <li><?php echo esc_html( $project_sales['location_label'] . ': ' . $project_sales['location'] ); ?></li>
                        <li><?php echo esc_html( $project_sales['openings_label'] . ': 4' ); ?></li>
                        <li><?php echo esc_html( $project_sales['position_label'] . ': ' . $project_sales['title'] ); ?></li>
                    </ul>
                    <h4><?php echo esc_html( $project_sales['application_heading'] ); ?></h4>
                    <p><?php echo esc_html( $project_sales['application'] ); ?></p>
                </div>
                <div class="feature-card-footer">
                    <a href="mailto:info@peraproperty.com?subject=<?php echo rawurlencode( 'Application - ' . $project_sales['title'] ); ?>&amp;body=<?php echo rawurlencode( $project_sales['application_email_body'] ); ?>" class="btn btn--solid btn--blue"><?php echo esc_html( $project_sales['apply_button'] ); ?></a>
                </div>
            </article>

            <?php if ( false ) : // Lettings recruitment paused. ?>
            <!-- LETTINGS -->
            <article class="feature-card">
                <div class="feature-card-header">
                    <h3><?php echo esc_html( pera_ml_ui( 'Lettings & Property Manager', 'theme.template.page_join_our_team.lettings_and_property_manager', null, array( 'tr' => 'Kiralama ve Mülk Yönetimi Sorumlusu' ) ) ); ?></h3>
                    <p class="price-tag"><?php echo esc_html( pera_ml_ui( 'Full-time · Istanbul', 'theme.template.page_join_our_team.full_time_istanbul', null, array( 'tr' => 'Tam zamanlı · İstanbul' ) ) ); ?></p>
                </div>
                <div class="feature-card-body">
                    <ul class="checklist checklist--circle">
                        <li>
                            <?php echo esc_html( pera_ml_ui( 'Oversee day-to-day management of long-term rentals.', 'theme.template.page_join_our_team.oversee_day_to_day_management_of_long_term_rentals', null, array( 'tr' => 'Uzun vadeli kiralamaların günlük yönetimini yürütmek.' ) ) ); ?>
                        </li>
                        <li>
                            <?php echo esc_html( pera_ml_ui( 'Coordinate maintenance, inspections and tenant relations.', 'theme.template.page_join_our_team.coordinate_maintenance_inspections_and_tenant_relations', null, array( 'tr' => 'Bakım, mülk kontrolleri ve kiracı ilişkilerini koordine etmek.' ) ) ); ?>
                        </li>
                        <li>
                            <?php echo esc_html( pera_ml_ui( 'Strong organisational skills and client focus.', 'theme.template.page_join_our_team.strong_organisational_skills_and_client_focus', null, array( 'tr' => 'Güçlü organizasyon becerileri ve müşteri odaklı çalışma.' ) ) ); ?>
                        </li>
                    </ul>
                </div>
                <div class="feature-card-footer">
                    <a href="mailto:info@peraproperty.com?subject=Application%20-%20Lettings%20and%20Property%20Manager" class="btn btn--solid btn--green"><?php echo esc_html( pera_ml_ui( 'Apply for this role', 'theme.template.page_join_our_team.apply_for_this_role', null, array( 'tr' => 'Bu pozisyona başvurun' ) ) ); ?></a>
                </div>
            </article>
            <?php endif; ?>

        </div>
    </section>


    <!-- ABOUT PERA (PARTIAL) -->
    <?php get_template_part( 'parts/about-pera' ); ?>

</main>

<?php get_footer(); ?>
