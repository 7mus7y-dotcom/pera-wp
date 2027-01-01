<?php
namespace Pera\Property;
defined('ABSPATH') || exit();
const MIMES = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'webp' => 'image/webp', 'png' => 'image/png'];
const PIXELS = 20000000;
const ROLES = ['main_image', 'featured_image', 'main_gallery', 'floor_plans', 'seo_social_image'];
function staging()
{
    if (!defined('PERA_PROPERTY_STAGING')) {
        return false;
    }
    $dir = realpath(PERA_PROPERTY_STAGING);
    if (!$dir || !is_dir($dir) || !is_writable($dir) || fileperms($dir) & 0077) {
        return false;
    }
    foreach ([ABSPATH, $_SERVER['DOCUMENT_ROOT'] ?? ABSPATH, WP_CONTENT_DIR] as $root) {
        if ($root && str_starts_with($dir . '/', rtrim(realpath($root), '/') . '/')) {
            return false;
        }
    }
    return $dir;
}
function limit()
{
    $post_limit=wp_convert_hr_to_bytes(ini_get('post_max_size'));
    return min(16777216, $post_limit>0?max(0,$post_limit-65536):PHP_INT_MAX, wp_max_upload_size(), (capabilities()['limit'] ?? 8) * 1048576);
}
function staged_file($s, $item)
{
    check(staging(), 'Configure private staging', 503);
    return staging() . '/ppa-' . digest([$s['import_id'], $item['checksum']]);
}
function upload(&$s, $body, $files)
{
    allowed('media');
    only($body, [
        'reference',
        'filename',
        'title',
        'alt',
        'caption',
        'description',
        'role',
        'order',
        'offer',
        'checksum',
    ]);
    check(count($files) === 1 && isset($files['file']), 'Send one file');
    $f = $files['file'];
    check(is_array($f)&&is_string($f['tmp_name']??null)&&is_int($f['error']??null),'Expected a single file');
    $tmp = $f['tmp_name'];
    check(!$f['error'] && is_uploaded_file($tmp) && filesize($tmp) <= limit(), 'Invalid upload or size', 413);
    foreach (['reference', 'filename', 'title', 'alt', 'role'] as $k) {
        check(is_string($body[$k] ?? null) && trim($body[$k]) !== '', "Missing $k");
    }
    check(
        preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)+\.(jpeg|jpg|png|webp)$/D', $body['filename'], $match) &&
            strlen($body['filename']) <= 140,
        'Descriptive lowercase filename required',
    );
    $mime = MIMES[$match[1]];
    $size = wp_getimagesize($tmp);
    check(
        $size &&
            $size[0] * $size[1] <= PIXELS &&
            max($size[0], $size[1]) <= 8192 &&
            wp_get_image_mime($tmp) === $mime &&
            wp_check_filetype_and_ext($tmp, $body['filename'])['type'] === $mime,
        'Invalid image',
    );
    check(!is_wp_error(wp_get_image_editor($tmp)), 'Cannot decode image');
    check(
        is_string($f['name']) &&
            strlen($f['name']) <= 255 &&
            isset(MIMES[strtolower(pathinfo($f['name'], PATHINFO_EXTENSION))]),
        'Invalid source extension',
    );
    foreach ($body as $field) {
        check(is_string($field) && strlen($field) <= 2048, 'Invalid multipart field');
    }
    $ref = $body['reference'];
    $hash = hash_file('sha256', $tmp);
    check(
        preg_match('/^[a-z][a-z0-9_-]{0,47}$/D', $ref) &&
            in_array($body['role'], ROLES, true) &&
            ($body['checksum'] ?? $hash) === $hash,
        'Invalid media reference, role or checksum',
    );
    foreach (['order', 'offer'] as $k) {
        if (isset($body[$k])) {
            check(ctype_digit((string) $body[$k]) && $body[$k] < 100, 'Invalid position');
        }
    }
    if (isset($body['offer'])) {
        check($body['role'] === 'floor_plans' && $mime === 'image/jpeg', 'Offer requires JPEG plan');
    }
    foreach (['title', 'alt', 'caption', 'description'] as $k) {
        $body[$k] = copy_text($body[$k] ?? '', false);
    }
    privacy(
        $s['project_name'],
        array_intersect_key($body, array_flip(['title', 'caption', 'description', 'alt', 'filename'])),
    );
    $item = $body + [
        'original' => sanitize_file_name(wp_basename($f['name'])),
        'checksum' => $hash,
        'mime' => $mime,
    ];
    if (isset($s['media'][$ref])) {
        check($item === $s['media'][$ref], 'Media reference conflict', 409);
        return;
    }
    check(
        count($s['media']) < 100 && !in_array($hash, array_column($s['media'], 'checksum'), true),
        'Duplicate or excessive media',
        409,
    );
    $path = staged_file($s, $item);
    check(move_uploaded_file($tmp, $path), 'Cannot stage file', 500);
    $s['media'][$ref] = $item;
    unset($s['validation']);
    try {
        persist($s);
    } catch (\Throwable $e) {
        unlink($path);
        throw $e;
    }
}
function attachment_info($id)
{
    $p = get_post($id);
    if (!$p || $p->post_type !== 'attachment' || $p->post_status !== 'inherit') {
        return [];
    }
    return [
        'url' => wp_get_attachment_url($id),
        'mime' => $p->post_mime_type,
        'title' => $p->post_title,
        'alt' => get_post_meta($id, '_wp_attachment_image_alt', true),
        'caption' => $p->post_excerpt,
        'description' => $p->post_content,
    ];
}
function media_ids($d)
{
    $all = [];
    foreach (array_merge(ROLES, ['video_file']) as $key) {
        foreach ((array) ($d[$key] ?? []) as $id) {
            if ($id) {
                $all[] = $id;
            }
        }
    }
    foreach ($d['offers'] ?? [] as $offer) {
        foreach (['floor_plan_id', 'video_id'] as $k) {
            if (!empty($offer[$k])) {
                $all[] = $offer[$k];
            }
        }
    }
    return array_unique($all, SORT_REGULAR);
}
function validate_media($d, $before, $s)
{
    $refs = [];
    foreach (array_merge(ROLES, ['video_file']) as $role) {
        if (!array_key_exists($role, $d)) {
            continue;
        }
        $list = $d[$role];
        $multi = in_array($role, ['main_gallery', 'floor_plans']);
        if ($multi) {
            check(
                is_array($list) &&
                    array_is_list($list) &&
                    count($list) <= 100 &&
                    count(array_unique($list, SORT_REGULAR)) === count($list),
                'Invalid gallery',
            );
        } else {
            if ($list === 0) {
                continue;
            }
            $list = [$list];
        }
        foreach ($list as $pos => $id) {
            $mime = media_type($id, $role, $before, $s, $refs);
            check(
                $role === 'video_file' ? $mime === 'video/mp4' : in_array($mime, MIMES, true),
                'Wrong attachment type',
            );
            if (is_string($id)) {
                $item = $s['media'][substr($id, 1)];
                check(!isset($item['order']) || (int) $item['order'] === $pos, 'Media order mismatch');
                if (isset($item['offer'])) {
                    check(
                        ($d['offers'][(int) $item['offer']]['floor_plan_id'] ?? null) === $id,
                        'Offer plan mismatch',
                    );
                }
            }
        }
    }
    foreach ($d['offers'] ?? [] as $row) {
        if (!empty($row['floor_plan_id'])) {
            $id = $row['floor_plan_id'];
            check(
                in_array($id, $d['floor_plans'] ?? [], true) &&
                    media_type($id, 'floor_plans', $before, $s, $refs) === 'image/jpeg',
                'Offer requires matching JPEG plan',
            );
        }
        if (!empty($row['video_id'])) {
            check(
                media_type($row['video_id'], 'video_file', $before, $s, $refs) === 'video/mp4',
                'Invalid MP4',
            );
        }
    }
    check(empty($d['fp_check_box']) || !empty($d['floor_plans']), 'Missing plans');
    check(!array_diff(array_keys($s['media'] ?? []), $refs), 'Unused staged media');
}
function media_type($id, $role, $before, $s, &$refs)
{
    if (is_string($id) && str_starts_with($id, '@')) {
        $ref = substr($id, 1);
        $item = $s['media'][$ref] ?? [];
        check(
            $item &&
                ($item['role'] === $role || ($role === 'featured_image' && $item['role'] === 'main_image')),
            'Unknown media or role mismatch',
        );
        $path = staged_file($s, $item);
        check(
            is_file($path) && filesize($path) <= limit() && hash_file('sha256', $path) === $item['checksum'],
            'Staged image changed',
        );
        $refs[] = $ref;
        return $item['mime'];
    }
    check(is_int($id) && $id > 0, 'Expected attachment ID or @reference');
    $info = attachment_info($id);
    $parent = wp_get_post_parent_id($id);
    $public =
        $parent &&
        get_post_type($parent) === 'property' &&
        get_post_status($parent) === 'publish' &&
        !get_post_field('post_password', $parent, 'raw');
    check(
        $info && (in_array($id, media_ids($before), true) || $public) && is_file(get_attached_file($id)),
        'Unavailable media',
    );
    if ($role !== 'video_file') {
        check(wp_get_image_mime(get_attached_file($id)) === $info['mime'], 'Invalid image attachment');
    }
    return $info['mime'];
}
// A fresh directory isolates all generated originals, scaled images and thumbnails.
function isolated_media($s, &$d, &$created, &$directory)
{
    $subdir = '/pera-' . bin2hex(random_bytes(16));
    $isolate = function ($paths) use ($subdir, &$directory) {
        $paths['subdir'] .= $subdir;
        $paths['path'] .= $subdir;
        $paths['url'] .= $subdir;
        $directory = $paths['path'];
        return $paths;
    };
    add_filter('upload_dir', $isolate, PHP_INT_MAX);
    try {
        materialize($s, $d, $created);
    } finally {
        remove_filter('upload_dir', $isolate, PHP_INT_MAX);
    }
}
function remove_failed_files($directory)
{
    if (!$directory || !is_dir($directory)) {
        return true;
    }
    if (is_link($directory) || !preg_match('/^pera-[a-f0-9]{32}$/D', basename($directory))) {
        return false;
    }
    foreach (new \DirectoryIterator($directory) as $item) {
        if ($item->isDot()) {
            continue;
        }
        if (
            !$item->isFile() ||
            $item->isLink() ||
            !wp_delete_file_from_directory($item->getPathname(), wp_get_upload_dir()['basedir'])
        ) {
            return false;
        }
    }
    return rmdir($directory);
}
function materialize($s, &$d, &$created)
{
    require_once ABSPATH . 'wp-admin/includes/image.php';
    require_once ABSPATH . 'wp-admin/includes/file.php';
    require_once ABSPATH . 'wp-admin/includes/media.php';
    foreach ($s['media'] as $ref => $item) {
        allowed('media');
        $path = staged_file($s, $item);
        $tmp = wp_tempnam($item['filename']);
        check($tmp, 'Cannot allocate temporary file', 500);
        try {
            check(copy($path,$tmp)&&hash_equals($item['checksum'],hash_file('sha256',$tmp)), 'Staged image changed',500);
            $id = media_handle_sideload(
                ['name' => $item['filename'], 'tmp_name' => $tmp, 'error' => 0, 'size' => filesize($tmp)],
                0,
                null,
                [
                    'post_title' => $item['title'],
                    'post_excerpt' => $item['caption'],
                    'post_content' => $item['description'],
                ],
            );
        } finally {
            if (is_file($tmp)) {
                unlink($tmp);
            }
        }
        check(!is_wp_error($id), 'Media import failed', 500);
        $created[$ref] = $id;
        update_post_meta($id, '_wp_attachment_image_alt', wp_slash($item['alt']));
        $info = attachment_info($id);
        check(
            $info &&
                wp_get_attachment_metadata($id) &&
                str_starts_with(wp_basename($info['url']), pathinfo($item['filename'], PATHINFO_FILENAME)),
            'Attachment verification failed',
            500,
        );
        foreach (['title', 'caption', 'description', 'alt', 'mime'] as $k) {
            check($info[$k] === $item[$k], "Attachment $k mismatch", 500);
        }
        foreach (ROLES as $role) {
            if (isset($d[$role])) {
                if (is_array($d[$role])) {
                    $d[$role] = array_map(fn($v) => $v === '@' . $ref ? $id : $v, $d[$role]);
                } elseif ($d[$role] === '@' . $ref) {
                    $d[$role] = $id;
                }
            }
        }
        foreach ($d['offers'] ?? [] as $i => $row) {
            if (($row['floor_plan_id'] ?? 0) === '@' . $ref) {
                $d['offers'][$i]['floor_plan_id'] = $id;
            }
        }
    }
}
