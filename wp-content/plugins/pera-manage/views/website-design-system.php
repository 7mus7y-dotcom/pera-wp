<?php
defined( 'ABSPATH' ) || exit;
if ( ! current_user_can( 'manage_options' ) ) {
    exit;
}
// A private document. Only this view loads the guide controls.
$theme = get_stylesheet_directory_uri();
$assets = plugin_dir_url( dirname( __DIR__ ) . '/pera-manage.php' ) . 'assets/';
$styles = array( 'main', 'property-card', 'cards-post' );
foreach ( $styles as $file ) {
    if ( ! is_readable( get_stylesheet_directory() . "/css/$file.css" ) ) {
        wp_die( esc_html__( 'The website guide requires the Pera child theme stylesheets.', 'pera-manage' ), '', array( 'response' => 503 ) );
    }
}
$groups = array( 'palette' => 'Colours', 'type' => 'Typography', 'actions' => 'Buttons & pills', 'cards' => 'Property & editorial', 'enquiry' => 'Enquiry fields', 'faq' => 'FAQs' );
?>
<!doctype html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title>Website design system · Pera Property</title>
<?php foreach ( $styles as $file ) : ?>
<link rel="stylesheet" data-site-sheet href="<?php echo esc_url( $theme . "/css/$file.css?ver=" . filemtime( get_stylesheet_directory() . "/css/$file.css" ) ); ?>">
<?php endforeach; ?>
<link rel="stylesheet" href="<?php echo esc_url( $assets . 'website-guide.css?ver=' . filemtime( dirname( __DIR__ ) . '/assets/website-guide.css' ) ); ?>">
<script defer src="<?php echo esc_url( $assets . 'website-guide.js?ver=' . filemtime( dirname( __DIR__ ) . '/assets/website-guide.js' ) ); ?>"></script>
</head>
<body class="pm-guide">
<a class="pmg-skip" href="#pmg-main">Skip to examples</a>
<aside class="pmg-rail">
    <div class="pmg-brand">
        <img src="<?php echo esc_url( $theme . '/logos-icons/logo-white.svg' ); ?>" alt="Pera Property">
        <strong>Website</strong>
    </div>
    <nav class="pmg-index" aria-label="Website examples">
    <?php foreach ( $groups as $key => $name ) : ?>
        <a href="#<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $name ); ?></a>
    <?php endforeach; ?>
    </nav>
    <div class="pmg-back">
        <?php if ( function_exists( 'pera_ui_gallery_url' ) ) : ?>
        <a href="<?php echo esc_url( pera_ui_gallery_url() ); ?>">Plugin design system ↗</a>
        <?php endif; ?>
        <a href="<?php echo esc_url( home_url( '/manage/' ) ); ?>">← Manage</a>
    </div>
</aside>
<main id="pmg-main" class="pmg-wrap" tabindex="-1">
<header class="pmg-heading pmg-row">
    <div>
        <p class="pmg-kicker">Pera Property</p>
        <h1>Website design system</h1>
        <p>The public website’s typography, colours and components, rendered with the active theme.</p>
    </div>
    <label>Preview <select id="pmg-mode"><option value="system">System</option><option value="light">Light</option><option value="dark">Dark</option></select></label>
</header>
<p id="pmg-note" hidden></p>
<?php foreach ( $groups as $key => $name ) : ?>
<section id="<?php echo esc_attr( $key ); ?>" class="pmg-section">
    <div class="pmg-row">
        <h2><?php echo esc_html( $name ); ?></h2>
        <code><?php echo 'cards' === $key ? 'property-card.css · cards-post.css' : 'main.css'; ?></code>
    </div>
    <?php if ( 'palette' === $key ) : ?>
    <p class="text-sm">Select a swatch to copy its CSS variable. Values follow the current preview.</p>
    <div class="pmg-swatches">
    <?php foreach ( array( 'brand','accent','brand-yellow','brand-green','brand-red','brand-blue','bg','bg-soft','text','text-soft','border-neutral','inverse' ) as $token ) : ?>
        <button data-site-token="<?php echo esc_attr( $token ); ?>"><span></span><b>--<?php echo esc_html( $token ); ?></b><code></code></button>
    <?php endforeach; ?>
    </div>
    <?php elseif ( 'type' === $key ) : ?>
    <div class="pmg-sample" data-snippet="Typography">
        <h1>Homes in Istanbul</h1>
        <h2>Explore the Bosphorus</h2>
        <h3>Buying a waterfront home</h3>
        <p class="lead">A guide to the neighbourhoods along the European shore.</p>
        <p>Compare the views, walking routes and ferry connections.</p>
        <p class="text-sm">Updated today · 5 minute read</p>
    </div>
    <?php elseif ( 'actions' === $key ) : ?>
    <div class="pmg-row" data-snippet="Buttons">
        <button type="button" class="btn btn--solid btn--blue">View properties</button>
        <button type="button" class="btn btn--ghost btn--blue">Explore district</button>
        <button type="button" class="btn btn--solid btn--green">WhatsApp</button>
        <button type="button" class="btn btn--solid btn--red">Remove</button>
    </div>
    <div class="pmg-row" data-snippet="Pills">
        <span class="pill pill--brand">New build</span><span class="pill pill--green">Available</span>
        <span class="pill pill--red">Sold</span><span class="pill pill--outline">Resale</span>
        <span class="pill pill--subtle">Sea view</span>
    </div>
    <?php elseif ( 'cards' === $key ) : ?>
    <p class="text-sm">Sample content using the theme’s image placeholders. No live listings or enquiries are loaded.</p>
    <div class="pmg-cards">
        <div data-snippet="Property card">
            <article class="property-card card-shell">
                <div class="property-card__inner">
                    <div class="property-card__media"><div class="property-card__media-placeholder"><img alt="Pera Property" class="property-card__media-placeholder-logo" src="<?php echo esc_url( $theme . '/logos-icons/logo-white.svg' ); ?>"></div></div>
                    <div class="property-card__body">
                        <div class="property-card__location"><span class="pill pill--brand">Bakırköy</span><span class="pill pill--outline">3+1</span></div>
                        <h3 class="property-card__title">A family home in Yeşilköy</h3>
                        <p class="property-card__excerpt">Three bedrooms and a balcony near the coast.</p>
                    </div>
                    <div class="property-card__footer"><strong class="price-tag">US$ 680,000</strong></div>
                </div>
            </article>
        </div>
        <div data-snippet="Article card">
            <article class="sidebar-related-item">
                <div class="sidebar-related-thumb-placeholder"></div>
                <div class="sidebar-related-content">
                    <div class="sidebar-related-top"><span class="pill pill--brand">Guide</span><span class="sidebar-related-date">5 min read</span></div>
                    <h3 class="sidebar-related-title">Getting to know Göktürk</h3>
                    <p class="sidebar-related-excerpt">Schools, parks and the metro north of Istanbul.</p>
                </div>
            </article>
        </div>
        <div data-snippet="Search call to action">
            <article class="property-search-cta card-shell">
                <div class="property-search-cta__inner">
                    <div class="property-search-cta__content">
                        <span class="pill pill--green">Personalised search</span>
                        <h3 class="property-search-cta__heading">Looking for a particular home?</h3>
                        <p>Tell us about your preferred district, budget and timeframe.</p>
                    </div>
                    <div class="property-search-cta__actions"><button type="button" class="btn btn--solid btn--blue">Book a consultation</button></div>
                </div>
            </article>
        </div>
    </div>
    <?php elseif ( 'enquiry' === $key ) : ?>
    <div class="cta-fieldset" data-snippet="Enquiry fields">
        <label class="cta-field"><span class="cta-label">Preferred district</span><input class="cta-control" placeholder="For example, Beşiktaş" autocomplete="off"></label>
        <label class="cta-field"><span class="cta-label">Bedrooms</span><select class="cta-control"><option>2+1</option><option>3+1</option></select></label>
        <label class="cta-field"><span class="cta-label">Requirements</span><textarea class="cta-control" rows="2" placeholder="Outdoor space, transport, views"></textarea></label>
        <label class="cta-checkbox"><input type="checkbox"> Include resale properties</label>
    </div>
    <?php else : ?>
    <div class="faq-accordion" data-snippet="FAQ accordion">
        <details class="faq-item"><summary>What does 2+1 mean?</summary><div class="faq-answer"><p>Two bedrooms and one living room.</p></div></details>
        <details class="faq-item"><summary>Can I compare floor plans?</summary><div class="faq-answer"><p>Ask the advisor for layouts and net areas for the homes on your shortlist.</p></div></details>
    </div>
    <?php endif; ?>
</section>
<?php endforeach; ?>
</main>
<dialog id="pmg-source" aria-labelledby="pmg-title">
<h3 id="pmg-title">Example markup</h3>
<textarea readonly rows="10" aria-label="Code"></textarea>
<form method="dialog" class="pmg-row"><button>Close</button><button type="button" id="pmg-copy">Copy</button></form>
</dialog>
<output role="status" hidden></output>
</body></html>
