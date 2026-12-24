<?php

defined('ABSPATH') || exit;

/**
 * Resolve an uploaded apartment plan consistently for staff and viewer payloads.
 * Native metadata is authoritative (Manage Stock writes the attachment ID directly).
 * ACF's formatted value is only a compatibility fallback when metadata is absent.
 */
function pera_portal_resolve_unit_plan($unit_id)
{
    $empty = ['has_plan' => false, 'attachment_id' => 0, 'url' => '', 'filename' => '', 'mime_type' => ''];
    $value = get_post_meta($unit_id, 'unit_detail_plan', true);
    if (($value === '' || $value === null || $value === false) && function_exists('get_field')) {
        $value = get_field('unit_detail_plan', $unit_id);
    }

    // ACF file arrays normally include ID. A legacy URL may still identify a
    // local media attachment; do not trust a stale array URL for a deleted ID.
    if (is_array($value)) {
        $value = $value['ID'] ?? $value['id'] ?? $value['url'] ?? '';
    }
    if (is_int($value) || (is_string($value) && preg_match('/^[0-9]+$/D', $value))) {
        $attachment_id = (int) $value;
    } elseif (is_string($value) && preg_match('#^https?://#i', $value)) {
        $attachment_id = attachment_url_to_postid($value);
    } else {
        return $empty;
    }

    if ($attachment_id <= 0 || get_post_type($attachment_id) !== 'attachment' || get_post_status($attachment_id) === 'trash') {
        return $empty;
    }

    $mime = (string) get_post_mime_type($attachment_id);
    // Keep the viewer's existing WebP support for legacy attachments as well.
    if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'], true)) {
        return $empty;
    }

    $url = wp_get_attachment_url($attachment_id);
    if (!is_string($url) || !preg_match('#^https?://#i', $url)) {
        return $empty;
    }
    $url = esc_url_raw($url, ['http', 'https']);
    if ($url === '') {
        return $empty;
    }
    $file = get_attached_file($attachment_id);
    $filename = is_string($file) && $file !== '' ? basename($file) : basename((string) parse_url($url, PHP_URL_PATH));

    return [
        'has_plan' => true,
        'attachment_id' => $attachment_id,
        'url' => $url,
        'filename' => sanitize_file_name($filename),
        'mime_type' => sanitize_mime_type($mime),
    ];
}
