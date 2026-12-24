<?php
/**
 * Count-only Portal extraction preflight.
 * Run explicitly on an isolated staging clone (or disposable CI fixture).
 * This file performs SELECT queries only; it does not load Portal code or export rows.
 */
if (!defined('WP_CLI') || !WP_CLI || getenv('PERA_EXTRACTION_AUDIT') !== '1') {
    throw new RuntimeException('Use WP-CLI on an isolated clone and explicitly enable PERA_EXTRACTION_AUDIT.');
}

global $wpdb;
$previous_suppression = $wpdb->suppress_errors(true);

try {
    // Validate identifiers independently of SQL values; a blog prefix is installation-specific.
    $identifier = static function ($name): string {
        if (!is_string($name) || !preg_match('/^[A-Za-z0-9_]+$/D', $name)) {
            throw new RuntimeException('Unsupported database identifier.');
        }
        return chr(96) . $name . chr(96);
    };
    $count = static function (string $sql) use ($wpdb): int {
        $value = $wpdb->get_var($sql);
        if ($wpdb->last_error || $value === null || !ctype_digit((string) $value)) {
            throw new RuntimeException('Count query failed.');
        }
        return (int) $value;
    };
    $exists = static function (string $name) use ($wpdb): bool {
        $result = $wpdb->get_var($wpdb->prepare(
            'SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=%s',
            $name
        ));
        if ($wpdb->last_error || $result === null) throw new RuntimeException('Table presence query failed.');
        return (int) $result === 1;
    };

    $posts = $identifier($wpdb->posts);
    $meta = $identifier($wpdb->postmeta);
    $options = $identifier($wpdb->options);
    $report = [
        'schema_version' => 1,
        'scope' => 'current_site_counts_only',
        'multisite' => is_multisite(),
        'post_types' => [],
        'tables' => [],
        'published_relationships' => [],
        'metadata_presence' => [],
        'office_record_kinds' => [],
        'option_presence' => [],
    ];

    foreach (['pera_development', 'pera_building', 'pera_floor', 'pera_unit', 'pera_quote'] as $type) {
        $report['post_types'][$type] = [
            'total' => $count($wpdb->prepare("SELECT COUNT(*) FROM $posts WHERE post_type=%s", $type)),
            'published' => $count($wpdb->prepare("SELECT COUNT(*) FROM $posts WHERE post_type=%s AND post_status='publish'", $type)),
        ];
    }

    foreach (['pera_desk_clients', 'pera_desk_activity', 'pera_desk_profiles', 'pera_desk_enquiries',
        'pera_desk_responses', 'pera_portal_reservations', 'pera_office_records'] as $suffix) {
        $name = $wpdb->prefix . $suffix;
        $table = $identifier($name);
        $present = $exists($name);
        $report['tables'][$suffix] = [
            'present' => $present,
            'rows' => $present ? $count("SELECT COUNT(*) FROM $table") : null,
        ];
    }

    // Classify each published child once. Building-to-development membership can
    // legitimately be absent on old standalone stock; report, never repair.
    foreach ([
        ['pera_building', '_pera_development', 'pera_development'],
        ['pera_floor', 'building', 'pera_building'],
        ['pera_unit', 'floor', 'pera_floor'],
    ] as [$child, $key, $parent]) {
        $label = $child . '_to_' . $parent;
        $base = $wpdb->prepare("FROM $posts c WHERE c.post_type=%s AND c.post_status='publish'", $child);
        $nonempty = $wpdb->prepare("SELECT 1 FROM $meta m WHERE m.post_id=c.ID AND m.meta_key=%s AND m.meta_value NOT IN ('','0')", $key);
        $valid = $wpdb->prepare("SELECT 1 FROM $meta m INNER JOIN $posts p ON p.ID=CAST(m.meta_value AS UNSIGNED)
            WHERE m.post_id=c.ID AND m.meta_key=%s AND m.meta_value REGEXP '^[1-9][0-9]*$'
            AND p.post_type=%s AND p.post_status='publish'", $key, $parent);
        $duplicates = $wpdb->prepare("SELECT COUNT(*) FROM $meta m WHERE m.post_id=c.ID AND m.meta_key=%s", $key);
        $report['published_relationships'][$label] = [
            'missing' => $count("SELECT COUNT(*) $base AND NOT EXISTS ($nonempty)"),
            'nonempty_without_valid_published_parent' => $count("SELECT COUNT(*) $base AND EXISTS ($nonempty) AND NOT EXISTS ($valid)"),
            'multiple_meta_rows' => $count("SELECT COUNT(*) $base AND ($duplicates)>1"),
        ];
    }

    // Count presence only; a non-empty field is not proof that the media exists,
    // SVG parses, attachment ID is valid, or quote snapshot is complete.
    foreach ([
        ['pera_floor', 'floor_svg'], ['pera_floor', '_pera_office_svg'],
        ['pera_unit', 'unit_detail_plan'], ['pera_unit', 'unit_code'],
        ['pera_building', '_pera_architecture'], ['pera_building', '_pera_payment_rules'],
        ['pera_quote', '_pera_quote_payload_v1'], ['pera_quote', '_pera_quote_token'],
        ['pera_quote', '_pera_quote_apartment_plan_attachment_id'],
        ['pera_quote', '_pera_quote_floor_plan_attachment_id'],
    ] as [$type, $key]) {
        $report['metadata_presence'][$type . '.' . $key] = $count($wpdb->prepare(
            "SELECT COUNT(*) FROM $posts p WHERE p.post_type=%s AND EXISTS (
                SELECT 1 FROM $meta m WHERE m.post_id=p.ID AND m.meta_key=%s AND m.meta_value NOT IN ('','0'))",
            $type, $key
        ));
    }

    if ($report['tables']['pera_office_records']['present']) {
        $table = $identifier($wpdb->prefix . 'pera_office_records');
        $known = ['visit', 'agreement', 'referral', 'dispatch', 'delivery', 'contract', 'spend', 'weekly'];
        $known_total = 0;
        foreach ($known as $kind) {
            $report['office_record_kinds'][$kind] = $count($wpdb->prepare("SELECT COUNT(*) FROM $table WHERE kind=%s", $kind));
            $known_total += $report['office_record_kinds'][$kind];
        }
        $report['office_record_kinds']['other'] = $report['tables']['pera_office_records']['rows'] - $known_total;
    }

    foreach (['pera_office_brand', 'pera_office_language', 'pera_followup_hours', 'pera_response_settings',
        'pera_portal_hold_hours', 'pera_desk_schema', 'pera_desk_leads_schema',
        'pera_response_schema', 'pera_portal_reservation_schema', 'pera_office_records_version'] as $option) {
        $report['option_presence'][$option] = $count($wpdb->prepare("SELECT COUNT(*) FROM $options WHERE option_name=%s", $option)) > 0;
    }

    // Emit no customer/record data, option values, database identifiers or secrets.
    echo json_encode($report, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . PHP_EOL;
} catch (Throwable $e) {
    // Do not include SQL, database names, internal paths, or query parameters.
    WP_CLI::error('Portal extraction inventory could not complete. Check the selected site and database access privately.');
} finally {
    $wpdb->suppress_errors($previous_suppression);
}
