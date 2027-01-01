<?php
namespace Pera\Property;
defined('ABSPATH') || exit();

class Problem extends \RuntimeException
{
    function __construct(string $message, int $status = 422, public array $details = [])
    {
        parent::__construct($message, $status);
    }
}
function check($condition, string $message, int $code = 422, array $details = []): void
{
    if (!$condition) {
        throw new Problem($message, $code, $details);
    }
}
function only($data, array $keys): void
{
    check(is_array($data) && !array_diff(array_keys($data), $keys), 'Unknown fields or invalid object', 400, [
        'allowed' => $keys,
    ]);
}
function capabilities()
{
    return array_intersect_key(
        (array) get_option('ppa_settings', []),
        array_flip(['enabled', 'create', 'update', 'published', 'media', 'limit']),
    );
}
function allowed($cap)
{
    check(!empty(capabilities()[$cap]), "Permission disabled: $cap", 403);
}
function audit($event, $id = 0, $session = '', $request = '')
{
    $items = get_option('ppa_log', []);
    array_unshift($items, [gmdate('c'), $event, (int) $id, $session, $request]);
    update_option('ppa_log', array_slice($items, 0, 100), false);
}
// No WP principal is created. A machine credential has no ambient WP REST permissions.
function authentic($token)
{
    $hash = get_option('ppa_hash', '');
    return is_ssl() &&
        !empty(capabilities()['enabled']) &&
        $hash &&
        preg_match('/^[a-f0-9]{64}$/D', $token) &&
        hash_equals($hash, hash('sha256', $token));
}
function authorize($r)
{
    global $wpdb;
    $ok = authentic((string) $r->get_header('X-Pera-Property-Token'));
    $bucket =
        'ppa_rate_' . ($ok ? 'integration' : substr(hash('sha256', $_SERVER['REMOTE_ADDR'] ?? ''), 0, 3));
    $minute = intdiv(time(), 60);
    // One bounded counter per bucket. Atomic even without a persistent object cache.
    $sql = $wpdb->prepare(
        "INSERT INTO $wpdb->options(option_name,option_value,autoload) VALUES(%s,%d,'no') ON DUPLICATE KEY UPDATE option_value=IF(option_value < %d,%d,option_value+1)",
        $bucket,
        $minute * 100000 + 1,
        $minute * 100000,
        $minute * 100000 + 1,
    );
    $count =
        $wpdb->query($sql) === false
            ? PHP_INT_MAX
            : (int) $wpdb->get_var(
                    $wpdb->prepare("SELECT option_value FROM $wpdb->options WHERE option_name=%s", $bucket),
                ) -
                $minute * 100000;
    if ($count < 1 || $count > ($ok ? 120 : 15)) {
        return new \WP_Error('rate_limit', 'Try again later', ['status' => 429]);
    }
    update_option($ok ? 'ppa_success' : 'ppa_failure', gmdate('c'), false);
    if (!$ok) {
        return new \WP_Error('unauthorized', 'HTTPS and property integration token required', [
            'status' => 401,
        ]);
    }
    // Prevent cookie or application-password privileges leaking into post hooks.
    wp_set_current_user(0);
    return true;
}
function lock_api()
{
    global $wpdb;
    $key = 'ppa_' . md5(DB_NAME . $wpdb->prefix);
    check(1 == $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 5)', $key)), 'Import busy', 409);
    return function () use ($key, $wpdb) {
        $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $key));
    };
}
function save_option($key, $value)
{
    check(update_option($key, $value, false) || get_option($key) === $value, 'Session storage failed', 500);
}
