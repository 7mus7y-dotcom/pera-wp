<?php
namespace Pera\Property;
defined('ABSPATH') || exit();
function copy_text($value, $rich)
{
    check(
        is_string($value) &&
            strlen($value) <= 40000 &&
            !preg_match('/[\[\]\\\\\x00]|&#(?:x0*5[bBdD]|0*9[13]);/i', $value),
        'Invalid text or shortcode',
    );
    $clean = $rich
        ? wp_kses($value, array_fill_keys(['p', 'ul', 'li', 'strong', 'em', 'br'], []))
        : sanitize_textarea_field($value);
    check($clean === $value, 'Use clean, trimmed text and supported HTML only');
    return $clean;
}
function privacy($project, $data)
{
    $name = norm($project);
    check($name !== '', 'Missing project identity');
    unset($data['project_name']);
    array_walk_recursive($data, function ($v) use ($name) {
        if (!is_string($v)) {
            return;
        }
        check(!str_contains(norm($v), $name), 'Private project name in public content');
        check(
            !preg_match(
                '/(?:[$€£₺]|\b(?:USD|EUR|TRY|GBP)\b)\s*\d|\d\s*(?:[$€£₺]|USD|EUR|TRY|GBP)|earthquake[- ]?proof/iu',
                html_entity_decode(strip_tags($v)),
            ),
            'Remove prices or absolute safety claims',
        );
    });
}
function editorial($d)
{
    foreach (['property_faq_text', 'seo_faq_v2'] as $k) {
        if (!empty($d[$k])) {
            $pairs = preg_split('/\R\s*\R/', $d[$k]);
            check(count($pairs) <= 5, 'Five FAQs maximum');
            foreach ($pairs as $pair) {
                check(
                    preg_match('/^[^|\r\n]+\?\s*\|\s*[^|\r\n]+$/uD', $pair),
                    'Use Question?|Answer with blank lines',
                );
            }
        }
    }
    if (!empty($d['project_summary'])) {
        preg_match_all('~<li>(.*?)</li>~si', $d['project_summary'], $m);
        check(count($m[1]) >= 1 && count($m[1]) <= 5, 'Use one to five quick facts');
        foreach ($m[1] as $fact) {
            check(preg_match_all('/./us', wp_strip_all_tags($fact)) <= 100, 'Quick fact too long');
        }
    }
    foreach (['property_district_analysis', 'property_investment_potential'] as $k) {
        $paras = preg_split('~</p>|\R\s*\R~i', $d[$k] ?? '', -1, PREG_SPLIT_NO_EMPTY);
        $paras = array_filter(array_map('trim', $paras));
        check(count($paras) <= 2, "Too many paragraphs in $k");
        foreach ($paras as $p) {
            check(
                count(preg_split('/(?<=[.!?])\s+/u', trim(strip_tags($p)))) <= 4,
                "Too many sentences in $k",
            );
        }
    }
    foreach ($d['facilities'] ?? [] as $facility) {
        check(
            !in_array(
                norm($facility),
                array_map(__NAMESPACE__ . '\norm', explode("\n", $d['property_highlights_text'] ?? '')),
                true,
            ),
            'Repeated facility in highlights',
        );
    }
}
function normalize($k, $v)
{
    check(
        is_string($k) &&
            in_array(
                $k,
                array_merge(array_keys(fields()), array_keys(CORE), taxes(), ['featured_image']),
                true,
            ),
        'Unsupported field',
    );
    check($v !== null, "Omit unknown $k");
    if (in_array($k, taxes(), true)) {
        return resolve($k, $v);
    }
    if ($k === 'slug') {
        check(
            is_string($v) && preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $v) && strlen($v) <= 180,
            'Invalid slug',
        );
        return $v;
    }
    if (isset(CORE[$k])) {
        return copy_text($v, $k === 'content');
    }
    if ($k === 'featured_image') {
        return $v;
    }
    $f = fields()[$k] ?? null;
    check($f && !$f['readonly'] && $f['live'], "Unsupported or missing field: $k");
    switch ($f['type']) {
        case 'checkbox':
            check(
                is_array($v) &&
                    array_is_list($v) &&
                    count(array_filter($v, 'is_string')) === count($v) &&
                    !array_diff($v, $f['choices']) &&
                    count($v) === count(array_unique($v)),
                "Unsupported $k choices",
            );
            return $v;
        case 'true_false':
            check(is_bool($v), 'Expected boolean');
            return $v;
        case 'relationship':
            check(is_array($v) && array_is_list($v) && count($v) <= 20, 'Invalid related posts');
            foreach ($v as $pid) {
                check(
                    is_int($pid) &&
                        $pid > 0 &&
                        get_post_type($pid) === 'post' &&
                        get_post_status($pid) === 'publish',
                    'Invalid related post',
                );
            }
            return $v;
        case 'number':
            return $v === '' ? '' : number($v, $k === 'number_of_units');
        case 'date_picker':
            check(
                is_string($v) &&
                    ($v === '' ||
                        (preg_match('/^\d{8}$/D', $v) &&
                            checkdate(substr($v, 4, 2), substr($v, 6), substr($v, 0, 4)))),
                'Use Ymd',
            );
            return $v;
        case 'google_map':
            if ($v === '') {
                return '';
            }
            only($v, [
                'lat',
                'lng',
                'address',
                'zoom',
                'place_id',
                'name',
                'city',
                'state',
                'country',
                'country_short',
                'state_short',
                'post_code',
                'street_name',
                'street_number',
                'street_name_short',
            ]);
            foreach (['lat' => 90, 'lng' => 180] as $key => $max) {
                check(is_numeric($v[$key] ?? null) && abs($v[$key]) <= $max, 'Invalid coordinates');
            }
            foreach ($v as $key => $x) {
                if ($key === 'zoom') {
                    check(is_int($x) && $x >= 0 && $x <= 22, 'Invalid zoom');
                } elseif (!in_array($key, ['lat', 'lng'])) {
                    copy_text($x, false);
                }
            }
            return $v;
        case 'oembed':
            check(
                is_string($v) &&
                    ($v === '' ||
                        preg_match(
                            '~^https://(?:(?:www\.)?youtube\.com/watch\?v=|youtu\.be/)[\w-]{11}$~D',
                            $v,
                        )),
                'Invalid YouTube URL',
            );
            return $v;
        case 'url':
            check(
                is_string($v) &&
                    ($v === '' || preg_match('~^https://(?:www\.)?peraproperty\.com/[a-z0-9/_-]*$~iD', $v)),
                'Use local HTTPS link',
            );
            return $v;
        case 'image':
        case 'file':
        case 'gallery':
        case 'repeater':
            return $v;
        default:
            return copy_text($v, $f['type'] === 'wysiwyg');
    }
}
function plan($id, $patch, $s = [])
{
    check(is_array($patch), 'Expected property object');
    $current = $id ? record($id) : [];
    $old = $current['property'] ?? [];
    $d = $old;
    foreach ($patch as $key => $value) {
        $d[$key] = $key === 'offers' ? offers($old['offers'] ?? [], $value) : normalize($key, $value);
    }
    $missing = array_values(array_filter(REQUIRED, fn($key) => empty($d[$key])));
    check(!$missing, 'Missing required fields', 422, ['outstanding' => $missing]);
    check(empty($s) || $s['project_name'] === $d['project_name'], 'Session project mismatch');
    check(
        function_exists('pera_v2_units_reindex_on_save') &&
            fields()['v2_units']['live'] &&
            post_type_exists('property'),
        'Site dependencies unavailable',
        503,
    );
    // Preserve omitted optional maxima on existing bedroom rows. An empty
    // string explicitly clears a maximum after a reviewed comparison.
    if($id && isset($patch['v2_units']) && is_array($d['v2_units'])){
        $prior=array_column($old['v2_units'],null,'v2_bedrooms');
        foreach($d['v2_units'] as $i=>$row){
            if(is_array($row)&&is_scalar($row['v2_bedrooms']??null)){
                $d['v2_units'][$i]+=array_intersect_key($prior[$row['v2_bedrooms']]??[],array_flip(['v2_price_usd_max','v2_gross_size_max']));
            }
        }
    }
    $d['v2_units'] = units($d['v2_units'], geography($d));
    if (isset($patch['v2_units']) && $id) {
        check(
            !array_diff(
                array_column($old['v2_units'], 'v2_bedrooms'),
                array_column($d['v2_units'], 'v2_bedrooms'),
            ),
            'Keep existing bedroom rows',
        );
    }
    if (!$id || array_intersect_key($patch, array_flip(['title', 'slug', 'project_name']))) {
        unique_property($d, $id, $s['idempotency_key'] ?? '');
    }
    if (isset($d['offers'])) {
        offers($d['offers'], []);
    }
    // Validate supplied rows and unaffected live structured values without rewriting them.
    foreach (fields() as $name => $field) {
        if (!empty($d[$name]) && $field['type'] === 'checkbox') {
            normalize($name, $d[$name]);
        }
    }
    if ($id && !isset($patch['v2_units'])) {
        verify_index($id, $old['v2_units']);
    }
    editorial($d);
    validate_media($d, $old, $s);
    $public = $d;
    foreach (media_ids($d) as $aid) {
        if (is_int($aid)) {
            $public[] = attachment_info($aid);
        }
    }
    privacy($d['project_name'], $public);
    if (!empty($old['project_name'])) {
        privacy($old['project_name'], $public);
    }
    if (!empty($d['property_developer_profile'])) {
        throw new Problem('Clear the developer profile in WordPress before importing');
    }
    if (!empty($s['media'])) {
        allowed('media');
    }
    $diff = [];
    foreach ($patch as $k => $_) {
        if (($old[$k] ?? null) !== $d[$k]) {
            $diff[$k] = ['before' => $old[$k] ?? null, 'after' => $d[$k]];
        }
    }
    $version = $current['version'] ?? 'new';
    $warnings = [
        'Review images, eligibility, factual claims and approval for merchandising. Translate only after publication.',
    ];
    foreach (['main_image', 'main_gallery', 'seo_title', 'seo_meta_description', 'project_summary'] as $k) {
        if (empty($d[$k])) {
            $warnings[] = "Missing $k";
        }
    }
    if (!empty($d['offers'])) {
        $warnings[] = 'Latest Offers and V2 are independent. Check both against source prices.';
    }
    return [
        'property_id' => $id,
        'version' => $version,
        'confirmation' => digest([$id, $version, $diff, $s['media'] ?? []]),
        'changes' => $diff,
        'changed_fields' => array_keys($diff),
        'media_before' => media_ids($old),
        'media_after' => media_ids($d),
        'warnings' => $warnings,
        'outstanding' => [],
    ];
}
