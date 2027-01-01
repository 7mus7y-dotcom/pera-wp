<?php
// Private CLI fixture only. Never install on a web site.
if (
    PHP_SAPI !== 'cli-server' ||
    ($_SERVER['REMOTE_ADDR'] ?? '') !== '127.0.0.1' ||
    strlen(getenv('PPA_TEST_TOKEN')) !== 64
) {
    exit(1);
}
require __DIR__ . '/fixture.php';
update_option('ppa_hash', hash('sha256', getenv('PPA_TEST_TOKEN')));
update_option('ppa_settings', ['enabled' => true, 'create' => true, 'media' => true, 'update' => true]);
if (isset($_SERVER['HTTP_X_TEST_MISMATCH'])) {
    add_filter('wp_insert_post_data', function ($d) {
        if ($d['post_type'] === 'property') {
            $d['post_title'] = 'Unexpected';
        }
        return $d;
    });
}
rest_get_server()->serve_request(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));
