<?php
defined( 'ABSPATH' ) || exit;
if ( ! current_user_can( 'manage_options' ) ) {
    exit;
}
$icon = static function ( string $name ) use ( $base ): void {
    echo '<svg class="pera-icon" aria-hidden="true"><use href="' . esc_url( $base . 'icons/symbols.svg#po-i-' . $name ) . '"></use></svg>';
};
$sections = array(
    'overview' => array( 'home', 'Overview' ),
    'colours' => array( 'gallery-stack', 'Colours' ),
    'type' => array( 'notes', 'Typography' ),
    'actions' => array( 'filter-sliders', 'Buttons & forms' ),
    'inventory' => array( 'building', 'Tables & badges' ),
    'feedback' => array( 'shield-check', 'Alerts & dialogs' ),
    'icons' => array( 'floor-plan', 'Icons' ),
);
$tones = array( 'accent', 'secondary', 'highlight', 'action', 'shell', 'soft', 'ink', 'muted', 'positive', 'warn', 'negative', 'line' );
$icons = explode( ' ', 'home users user-add users-group phone-call envelope notes key-ready building floor-plan currency legal valuation gallery-stack upload filter-sliders wp-admin property tapu bars play shield-check folder-duplicate folded-map search user map calendar clock chart moon sun print sort' );
?>
<!doctype html>
<html <?php language_attributes(); ?> data-pera-ui data-pera-preference data-appearance="system">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title>Design system · Pera UI</title>
<?php wp_print_styles( array( 'pera-ui-gallery' ) ); wp_print_scripts( array( 'pera-ui-gallery' ) ); ?>
</head>
<body class="pui-gallery">
<a class="pui-skip pera-btn" href="#main">Skip to components</a>
<aside class="pera-rail">
    <div class="pui-brand"><img alt="Pera Property" src="<?php echo esc_url( $base . 'pera.svg' ); ?>"><strong>UI</strong></div>
    <nav class="pera-nav" aria-label="Component library">
        <?php foreach ( $sections as $id => $item ) : ?>
        <a href="#<?php echo esc_attr( $id ); ?>"><?php $icon( $item[0] ); echo esc_html( $item[1] ); ?></a>
        <?php endforeach; ?>
    </nav>
    <a class="pui-back" href="<?php echo esc_url( class_exists( 'Pera_Manage' ) ? home_url( '/manage/' ) : admin_url() ); ?>">← Back to management</a>
</aside>
<main id="main" tabindex="-1">
    <header class="pera-row pera-between">
        <div><div class="pera-label">Pera UI &nbsp; / &nbsp; v<?php echo esc_html( PERA_UI_VERSION ); ?></div>
        <h1 class="pera-title">Design system</h1></div>
        <div class="pui-modes" role="group" aria-label="Appearance">
        <?php foreach ( array( 'system' => 'wp-admin', 'light' => 'sun', 'dark' => 'moon' ) as $mode => $symbol ) : ?>
            <button class="pera-btn pera-btn--ghost" data-pera-mode="<?php echo esc_attr( $mode ); ?>"><?php $icon( $symbol ); echo esc_html( ucfirst( $mode ) ); ?></button>
        <?php endforeach; ?>
        </div>
    </header>
    <section id="overview">
        <div class="pera-row pera-between"><h2 class="pera-heading">Sales office</h2><span class="pera-muted">Sample data</span></div>
        <div class="pera-grid" data-example="Stat cards">
            <?php foreach ( array( array( 'Available', 24, 'building' ), array( 'Reserved', 6, 'clock' ), array( 'Sold', 18, 'key-ready' ) ) as $stat ) : ?>
            <article class="pera-card pera-stat">
                <span class="pera-label"><?php echo esc_html( $stat[0] ); ?></span>
                <strong><?php echo (int) $stat[1]; ?></strong><?php $icon( $stat[2] ); ?>
            </article>
            <?php endforeach; ?>
        </div>
    </section>
    <section id="colours">
        <div class="pera-row pera-between"><h2 class="pera-heading">Colours</h2><span class="pera-muted">Select a swatch to copy its CSS variable</span></div>
        <div class="pui-palette">
        <?php foreach ( $tones as $name ) : ?>
            <button data-token="<?php echo esc_attr( $name ); ?>">
                <span></span><strong><?php echo esc_html( ucfirst( $name ) ); ?></strong><code></code>
            </button>
        <?php endforeach; ?>
        </div>
    </section>
    <section id="type">
        <h2 class="pera-heading">Typography</h2>
        <div class="pera-card pera-stack" data-example="Typography">
            <span class="pera-label">Montserrat · 400 / 700 / 800</span>
            <span class="pera-title">Residences in Yeşilköy</span>
            <span class="pera-heading">Three-bedroom apartment</span>
            <span>144 m² gross area · 117 m² net area · Fifth floor</span>
            <span class="pera-muted">Updated today by the sales team</span>
        </div>
    </section>
    <section id="actions">
        <h2 class="pera-heading">Buttons &amp; forms</h2>
        <div class="pera-card pera-stack">
            <div class="pera-row" data-example="Buttons">
                <button class="pera-btn pera-btn--primary">Primary</button>
                <button class="pera-btn pera-btn--secondary">Secondary</button>
                <button class="pera-btn pera-btn--ghost">Ghost</button>
                <button class="pera-btn pera-btn--danger">Danger</button>
                <button class="pera-btn" disabled>Disabled</button>
            </div>
            <div class="pera-grid" data-example="Form fields">
                <label class="pera-field">District<input class="pera-input" value="Bakırköy"></label>
                <label class="pera-field">Bedrooms<select class="pera-input"><option>2+1</option><option>3+1</option></select></label>
                <label class="pera-field">Notes<textarea class="pera-input" rows="1" placeholder="Add a note"></textarea></label>
                <label class="pera-check"><input type="checkbox" checked> Include resales</label>
            </div>
        </div>
    </section>
    <section id="inventory">
        <div class="pera-row pera-between"><h2 class="pera-heading">Tables &amp; badges</h2>
        <label class="pera-field"><span class="pera-sr">Filter sample units</span><select class="pera-input" id="status"><option value="">All statuses</option><option>Available</option><option>Reserved</option><option>Sold</option></select></label></div>
        <div class="pera-card">
            <div class="pera-scroll" data-example="Inventory table" tabindex="0" role="region" aria-label="Example inventory">
                <table class="pera-table">
                    <thead><tr><th scope="col">Unit</th><th scope="col">Layout</th><th scope="col">Gross area</th><th scope="col">Status</th></tr></thead>
                    <tbody>
                    <?php foreach ( array( array( 'A-204','2+1','112','success','Available' ),array( 'B-302','3+1','144','warning','Reserved' ),array( 'C-501','4+1','210','danger','Sold' ) ) as $unit ) : ?>
                    <tr><td><?php echo esc_html( $unit[0] ); ?></td><td><?php echo esc_html( $unit[1] ); ?></td><td><?php echo (int) $unit[2]; ?> m²</td>
                        <td><span class="pera-badge" data-tone="<?php echo esc_attr( $unit[3] ); ?>"><?php echo esc_html( $unit[4] ); ?></span></td></tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </section>
    <section id="feedback">
        <h2 class="pera-heading">Alerts &amp; dialogs</h2>
        <div class="pera-card pera-stack">
            <div class="pera-stack" data-example="Notices">
                <div class="pera-notice">Your appointment starts in 15 minutes.</div>
                <div class="pera-notice" data-tone="success">Viewing confirmed.</div>
                <div class="pera-notice" data-tone="warning">A client already uses this email address.</div>
                <div class="pera-notice" data-tone="danger">This reservation has expired.</div>
            </div>
            <div><button class="pera-btn pera-btn--primary" id="preview">Preview dialog</button></div>
            <dialog class="pera-dialog" aria-labelledby="dialog-title" data-example="Dialog">
                <h3 class="pera-heading" id="dialog-title">Confirm viewing?</h3>
                <p>This example won’t save an appointment or send a message.</p>
                <form method="dialog" class="pera-row pera-end"><button class="pera-btn">Cancel</button><button class="pera-btn pera-btn--primary" value="ok">Confirm</button></form>
            </dialog>
        </div>
    </section>
    <section id="icons">
        <div class="pera-row pera-between"><h2 class="pera-heading">Icons</h2><span class="pera-muted">Select an icon to copy the SVG markup</span></div>
        <div class="pui-icons">
            <?php foreach ( $icons as $name ) : ?>
            <button data-icon="<?php echo esc_attr( $name ); ?>"><?php $icon( $name ); echo esc_html( $name ); ?></button>
            <?php endforeach; ?>
        </div>
    </section>
    <?php if ( class_exists( 'Pera_Manage' ) && current_user_can( 'pera_access_manage_dashboard' ) ) : ?>
    <a class="pera-link" href="<?php echo esc_url( home_url( '/manage/website-design-system/' ) ); ?>">Open the website design system →</a>
    <?php endif; ?>
    <p class="pera-muted">The sidebar uses <code>.pera-rail</code> and <code>.pera-nav</code>. Wrap shared components in <code>data-pera-ui</code>.</p>
    <dialog class="pera-dialog" id="source" aria-labelledby="source-title">
        <h2 class="pera-heading" id="source-title">Component markup</h2>
        <textarea class="pera-input" rows="9" aria-label="Copy this code" readonly></textarea>
        <form method="dialog" class="pera-row pera-end"><button class="pera-btn">Close</button><button type="button" class="pera-btn pera-btn--primary" id="copy">Copy</button></form>
    </dialog>
    <output class="pera-notice" role="status" hidden></output>
</main>
</body></html>
