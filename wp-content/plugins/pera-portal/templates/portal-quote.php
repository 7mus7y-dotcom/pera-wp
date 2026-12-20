<?php

if (!defined('ABSPATH')) {
    exit;
}

$token = sanitize_text_field((string) get_query_var('pera_quote_token'));
$quote = $token !== '' ? pera_portal_quote_find_by_token($token) : null;

if (!($quote instanceof WP_Post) || $quote->post_type !== 'pera_quote') {
    global $wp_query;
    if (isset($wp_query) && $wp_query instanceof WP_Query) {
        $wp_query->set_404();
    }
    status_header(404);
    nocache_headers();
    $not_found_template = get_404_template();
    if ($not_found_template) {
        include $not_found_template;
    }
    exit;
}

$status = pera_portal_quote_get_business_status($quote->ID);
$payload = json_decode((string) get_post_meta($quote->ID, '_pera_quote_payload_v1', true), true);
$payload = is_array($payload) ? $payload : [];
$quoted_unit_code = sanitize_text_field((string) ($payload['unit_code'] ?? ''));
$floor_unit_codes = isset($payload['floor_unit_codes']) && is_array($payload['floor_unit_codes']) ? array_values(array_filter(array_map('sanitize_text_field', $payload['floor_unit_codes']), static function ($code) {
    return $code !== '';
})) : [];
$floor_svg = (string) get_post_meta($quote->ID, '_pera_quote_floor_plan_svg', true);
$floor_svg_renderable = function_exists('pera_portal_quote_sanitize_svg_markup')
    ? pera_portal_quote_sanitize_svg_markup($floor_svg)
    : '';
$apartment_plan_id = absint(get_post_meta($quote->ID, '_pera_quote_apartment_plan_attachment_id', true));
$apartment_plan_url = $apartment_plan_id > 0 ? wp_get_attachment_url($apartment_plan_id) : '';

$banner = $status === 'revoked'
    ? __('This quote has been revoked. Please contact your consultant for an updated offer.', 'pera-portal')
    : ($status === 'expired'
        ? __('This quote has expired. Please contact your consultant for a refreshed quote.', 'pera-portal')
        : __('Quote is active and valid until the expiry date below.', 'pera-portal'));
$status_label = $status === 'revoked'
    ? __('Revoked', 'pera-portal')
    : ($status === 'expired'
        ? __('Expired', 'pera-portal')
        : __('Active', 'pera-portal'));
$quote_reference = (string) ($payload['reference'] ?? get_post_meta($quote->ID, '_pera_quote_reference', true));
$issued_gmt = trim((string) ($payload['issued_gmt'] ?? ''));
$expires_gmt = trim((string) ($payload['expires_gmt'] ?? ''));
$price_raw = $payload['price'] ?? null;
$price_currency = trim((string) ($payload['currency'] ?? ''));
$price_display = is_numeric($price_raw)
    ? trim(number_format((float) $price_raw, 2) . ' ' . $price_currency)
    : __('—', 'pera-portal');

$identity=$payload['office_style'] ?? [];
if (!is_array($identity)) $identity=[];
wp_enqueue_style('pera-identity',pera_portal_get_dist_asset_url('identity.css'),[],pera_portal_get_asset_version('identity.css'));
wp_enqueue_style('pera-quote',pera_portal_get_dist_asset_url('quote.css'),['pera-identity'],pera_portal_get_asset_version('quote.css'));
status_header(200);
nocache_headers();
?>
<!doctype html>
<html <?php language_attributes(); ?>>
<head>
    <meta charset="<?php bloginfo('charset'); ?>" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <?php wp_head(); ?>

</head>
<body <?php body_class('pera-quote-public-page'); ?> style="<?php echo esc_attr(pera_office_tokens($identity)); ?>">
    <script id="pera-quote-floor-unit-codes" type="application/json"><?php echo wp_json_encode($floor_unit_codes); ?></script>
    <main class="pera-quote-page">
        <section class="pera-quote-header">
            <?php if (!empty($identity['logo'])) : ?><img class="pera-quote-logo" alt="" src="<?php echo esc_url($identity['logo']); ?>"><?php endif; ?>
            <?php if (!empty($payload['office_name'])) : ?><strong><?php echo esc_html($payload['office_name']); ?></strong><?php endif; ?>
            <h1><?php echo esc_html($payload['building_title'] ?? get_bloginfo('name')); ?></h1>
            <div class="pera-quote-meta">
                <span class="pera-quote-meta-item"><strong><?php esc_html_e('Reference', 'pera-portal'); ?></strong> <span><?php echo esc_html($quote_reference !== '' ? $quote_reference : '—'); ?></span></span>
                <span class="pera-quote-meta-item"><strong><?php esc_html_e('Status', 'pera-portal'); ?></strong> <span class="pera-quote-status-inline status-<?php echo esc_attr($status); ?>"><?php echo esc_html($status_label); ?></span></span>
                <?php if ($issued_gmt !== '') : ?>
                    <span class="pera-quote-meta-item"><strong><?php esc_html_e('Issued', 'pera-portal'); ?></strong> <span><?php echo esc_html($issued_gmt); ?> GMT</span></span>
                <?php endif; ?>
            </div>
            <div class="pera-quote-status status-<?php echo esc_attr($status); ?>"><?php echo esc_html($banner); ?></div>
        </section>

        <section class="pera-quote-section pera-quote-section--price">
            <p class="pera-quote-price-label"><?php esc_html_e('Price', 'pera-portal'); ?></p>
            <div class="pera-quote-price"><?php echo esc_html($price_display); ?></div>
            <p class="pera-quote-validity"><strong><?php esc_html_e('Valid Until', 'pera-portal'); ?></strong> <?php echo esc_html($expires_gmt !== '' ? $expires_gmt . ' GMT' : '—'); ?></p>
        </section>

        <?php if (!empty($payload['payment_plan']) && is_array($payload['payment_plan'])) :
            $terms = $payload['payment_plan'];
            $amount = static function ($minor) use ($price_currency) {
                return number_format($minor / 100, 2) . ' ' . $price_currency;
            };
            ?>
            <section class="pera-quote-section pera-quote-payments">
                <h2><?php echo esc_html($terms['label']); ?></h2>
                <table>
                    <tbody>
                        <tr><th scope="row">List price</th><td><?php echo esc_html($amount($terms['list_minor'])); ?></td></tr>
                        <tr><th scope="row">Discount (<?php echo esc_html($terms['discount_bp'] / 100); ?>%)</th><td><?php echo esc_html($amount($terms['discount_minor'])); ?></td></tr>
                        <tr><th scope="row">Final price</th><td><?php echo esc_html($amount($terms['total_minor'])); ?></td></tr>
                        <tr><th scope="row">Upfront (<?php echo esc_html($terms['deposit_bp'] / 100); ?>%)</th><td><?php echo esc_html($amount($terms['deposit_minor'])); ?></td></tr>
                        <?php if ($terms['months']) : ?>
                            <tr><th scope="row">Remaining balance</th><td><?php echo esc_html($amount($terms['balance_minor'])); ?></td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
                <?php if ($terms['months']) : ?>
                    <p>Monthly instalments start one month after the upfront payment.</p>
                    <table>
                        <thead><tr><th scope="col">Month</th><th scope="col">Amount due</th></tr></thead>
                        <tbody>
                            <?php foreach ($terms['instalments'] as $i => $payment) : ?>
                                <tr><th scope="row"><?php echo (int) $i + 1; ?></th><td><?php echo esc_html($amount($payment)); ?></td></tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </section>
        <?php endif; ?>

        <section class="pera-quote-section pera-quote-grid">
            <p><strong><?php esc_html_e('Floor', 'pera-portal'); ?>:</strong> <?php echo esc_html((string) ($payload['floor_label'] ?? '-')); ?></p>
            <p><strong><?php esc_html_e('Unit Code', 'pera-portal'); ?>:</strong> <?php echo esc_html((string) ($payload['unit_code'] ?? '-')); ?></p>
            <p><strong><?php esc_html_e('Unit Type', 'pera-portal'); ?>:</strong> <?php echo esc_html((string) ($payload['unit_type'] ?? '-')); ?></p>
            <p><strong><?php esc_html_e('Net Size', 'pera-portal'); ?>:</strong> <?php echo esc_html((string) ($payload['net_size'] ?? '-')); ?></p>
            <p><strong><?php esc_html_e('Gross Size', 'pera-portal'); ?>:</strong> <?php echo esc_html((string) ($payload['gross_size'] ?? '-')); ?></p>
            <p><strong><?php esc_html_e('Issued By', 'pera-portal'); ?>:</strong> <?php echo esc_html((string) ($payload['issued_by'] ?? '-')); ?></p>
        </section>

        <section class="pera-quote-section pera-quote-plan" data-quoted-unit-code="<?php echo esc_attr($quoted_unit_code); ?>">
            <h3><?php esc_html_e('Frozen Floor Plan', 'pera-portal'); ?></h3>
            <?php echo $floor_svg_renderable !== '' ? $floor_svg_renderable : '<p>' . esc_html__('No floor plan available.', 'pera-portal') . '</p>'; ?>
        </section>

        <section class="pera-quote-section pera-quote-plan">
            <h3><?php esc_html_e('Frozen Apartment Plan', 'pera-portal'); ?></h3>
            <?php if ($apartment_plan_url) : ?>
                <img src="<?php echo esc_url($apartment_plan_url); ?>" alt="<?php echo esc_attr__('Apartment plan snapshot', 'pera-portal'); ?>" />
            <?php else : ?>
                <p><?php esc_html_e('Apartment plan was unavailable at issue time.', 'pera-portal'); ?></p>
            <?php endif; ?>
        </section>

        <?php if (!empty($payload['consultant_note'])) : ?>
            <section class="pera-quote-section">
                <h3><?php esc_html_e('Consultant Note', 'pera-portal'); ?></h3>
                <p><?php echo nl2br(esc_html((string) $payload['consultant_note'])); ?></p>
            </section>
        <?php endif; ?>

        <section class="pera-quote-section">
            <p><strong><?php esc_html_e('Client', 'pera-portal'); ?>:</strong> <?php echo esc_html((string) ($payload['client_name'] ?? '-')); ?> <?php echo esc_html((string) ($payload['client_email'] ?? '')); ?> <?php echo esc_html((string) ($payload['client_phone'] ?? '')); ?></p>
            <p><?php echo esc_html((string) ($payload['disclaimer'] ?? '')); ?></p>
        </section>
    </main>
    <script>
        (function () {
            function onReady(fn) {
                if (document.readyState === 'loading') {
                    document.addEventListener('DOMContentLoaded', fn);
                    return;
                }

                fn();
            }

            onReady(function () {
                var section = document.querySelector('.pera-quote-plan[data-quoted-unit-code]');
                if (!section) {
                    return;
                }

                var svg = section.querySelector('svg');
                if (!svg || !svg.querySelector) {
                    return;
                }

                var selectedUnitCode = String(section.getAttribute('data-quoted-unit-code') || '').trim();
                var floorUnitCodes = [];
                var floorUnitCodesScript = document.getElementById('pera-quote-floor-unit-codes');

                if (floorUnitCodesScript && floorUnitCodesScript.textContent) {
                    try {
                        var parsedCodes = JSON.parse(floorUnitCodesScript.textContent);
                        if (Array.isArray(parsedCodes)) {
                            floorUnitCodes = parsedCodes
                                .map(function (code) {
                                    return String(code || '').trim();
                                })
                                .filter(function (code) {
                                    return code.length > 0;
                                });
                        }
                    } catch (error) {
                        floorUnitCodes = [];
                    }
                }

                var hasSelectedUnit = false;
                var seen = {};

                floorUnitCodes.forEach(function (code) {
                    if (seen[code]) {
                        return;
                    }
                    seen[code] = true;

                    var escaped = (window.CSS && typeof window.CSS.escape === 'function')
                        ? window.CSS.escape(code)
                        : code.replace(/[^a-zA-Z0-9_\-]/g, '\\$&');

                    var node = svg.querySelector('#' + escaped);
                    if (!node || !node.classList) {
                        return;
                    }

                    if (selectedUnitCode !== '' && code === selectedUnitCode) {
                        node.classList.add('is-quoted-unit');
                        hasSelectedUnit = true;
                        return;
                    }

                    node.classList.add('is-other-unit');
                });

                if (!hasSelectedUnit && selectedUnitCode !== '') {
                    var escapedSelected = (window.CSS && typeof window.CSS.escape === 'function')
                        ? window.CSS.escape(selectedUnitCode)
                        : selectedUnitCode.replace(/[^a-zA-Z0-9_\-]/g, '\\$&');

                    var selectedNode = svg.querySelector('#' + escapedSelected);
                    if (selectedNode && selectedNode.classList) {
                        selectedNode.classList.add('is-quoted-unit');
                        hasSelectedUnit = true;
                    }
                }

                if (hasSelectedUnit) {
                    section.classList.add('has-quoted-unit');
                }

            });
        })();
    </script>
    <?php wp_footer(); ?>
</body>
</html>
