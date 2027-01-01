<?php
namespace Pera\Property;
defined('ABSPATH') || exit();
function persist($s)
{
    save_option('ppa_session_' . $s['import_id'], $s);
}
function start_import($body)
{
    only($body, ['idempotency_key', 'project_name', 'property_id']);
    $key = $body['idempotency_key'] ?? '';
    check(
        is_string($key) && preg_match('/^[a-zA-Z0-9_-]{12,100}$/D', $key),
        'Expected stable idempotency key',
    );
    $project = copy_text($body['project_name'] ?? null, false);
    check(norm($project) !== '' && strlen($project) <= 200, 'Invalid project name');
    $id = array_key_exists('property_id', $body) ? $body['property_id'] : 0;
    check(is_int($id) && ($id > 0 || !array_key_exists('property_id', $body)), 'Invalid property ID');
    if ($id) {
        target($id, true);
    } else {
        allowed('create');
    }
    $import_id = hash_hmac('sha256', $key, wp_salt('auth'));
    $existing = get_option('ppa_session_' . $import_id);
    if ($existing) {
        check(
            $existing['target'] === $id && $existing['project_name'] === $project,
            'Import key conflict',
            409,
        );
        return $existing;
    }
    $sessions = get_option('ppa_sessions', []);
    check(count($sessions) < 200, 'Import capacity exceeded', 429);
    $s = [
        'import_id' => $import_id,
        'target' => $id,
        'project_name' => $project,
        'idempotency_key' => $key,
        'media' => [],
        'expires' => time() + DAY_IN_SECONDS,
        'status' => 'open',
    ];
    $sessions[$import_id] = $s['expires'];
    save_option('ppa_sessions', $sessions);
    persist($s);
    return $s;
}
function session($key)
{
    check(is_string($key) && preg_match('/^[a-f0-9]{64}$/D', $key), 'Invalid session ID');
    $s = get_option('ppa_session_' . $key);
    check($s, 'Unknown session', 404);
    return $s;
}
function cleanup($s)
{
    if (!staging()) {
        return empty($s['media']);
    }
    $ok = true;
    foreach ($s['media'] as $item) {
        $path = staged_file($s, $item);
        if (is_file($path) && !unlink($path)) {
            $ok = false;
        }
    }
    return $ok;
}
function expire()
{
    try {
        $unlock = lock_api();
    } catch (Problem $e) {
        return;
    }
    try {
        $sessions = get_option('ppa_sessions', []);
        foreach ($sessions as $key => $time) {
            if (time() > $time) {
                $s = get_option('ppa_session_' . $key);
                if ($s && !cleanup($s)) {
                    audit('cleanup failed', 0, $key);
                    continue;
                }
                delete_option('ppa_session_' . $key);
                unset($sessions[$key]);
            }
        }
        update_option('ppa_sessions', $sessions, false);
    } finally {
        $unlock();
    }
}
function import_action($s, $action, $body, $files)
{
    $id = $s['target'];
    if ($action === 'cancel') {
        only($body, []);
    }
    if ($s['status']==='open' && time()>=$s['expires']) {
        if (!$action) { $s['status']='expired'; return $s; }
        throw new Problem('Import expired',409);
    }
    if (!$action) {
        return $s;
    }
    if ($action === 'commit' && $s['status'] === 'committed') {
        check(($s['commit_hash'] ?? '') === digest($body), 'Different request for committed session', 409);
        return record($s['property_id']) + ['replayed' => true];
    }
    if ($action === 'cancel' && $s['status'] === 'cancelled') {
        return $s;
    }
    check($s['status'] === 'open' && time() < $s['expires'], 'Closed or expired session', 409);
    if ($action === 'cancel') {
        check(cleanup($s), 'Cleanup incomplete', 500);
        $s['status'] = 'cancelled';
        persist($s);
        return $s;
    }
    if ($id) {
        target($id, true);
    } else {
        allowed('create');
    }
    if ($action === 'media') {
        upload($s, $body, $files);
        return $s;
    }
    if ($action === 'validate') {
        only($body, ['property']);
        try {
            $result = plan($id, $body['property'] ?? null, $s);
        } catch (Problem $e) {
            $s['validation'] = ['errors' => [$e->getMessage()]] + $e->details;
            persist($s);
            throw $e;
        }
        $s['validation'] = [
            'changed_fields'=>$result['changed_fields'],
            'confirmation' => $result['confirmation'],
            'warnings' => $result['warnings'],
            'outstanding' => [],
        ];
        persist($s);
        return $result;
    }
    only($body, ['property', 'version', 'confirmation', 'confirmed_property_id']);
    check(
        !empty($s['validation']['confirmation']) &&
            $s['validation']['confirmation'] === ($body['confirmation'] ?? null),
        'Validate this import first',
        409,
    );
    try {
        return apply_change($id, $body, $s);
    } catch (Problem $e) {
        if (isset($e->details['recovered'])) {
            $s['status'] = 'failed';
            $s['validation'] = $e->details;
            if ($e->details['recovered']) {
                cleanup($s);
            }
            persist($s);
        }
        throw $e;
    }
}
