<?php
namespace Pera\Property;
defined('ABSPATH') || exit();
function routes()
{
    foreach (json_decode(file_get_contents(ROOT . '/openapi.json'), true)['paths'] as $path => $methods) {
        foreach ($methods as $method => $op) {
            $pattern = strtr($path, [
                '{id}' => '(?P<id>[1-9][0-9]{0,17})',
                '{taxonomy}' => '(?P<taxonomy>[a-z_]+)',
                '{import_id}' => '(?P<import_id>[a-f0-9]{64})',
            ]);
            register_rest_route(API, $pattern, [
                'methods' => strtoupper($method),
                'permission_callback' => __NAMESPACE__ . '\authorize',
                'callback' => fn($r) => respond($r, $op['operationId']),
            ]);
        }
    }
}
function respond($r, $op)
{
    $correlation=(string)$r->get_header('X-Request-ID');
    $request = wp_is_uuid($correlation,4)?$correlation:wp_generate_uuid4();
    $params = $r->get_url_params();
    $id = (int) ($params['id'] ?? 0);
    $key = $params['import_id'] ?? '';
    $status = 200;
    $result = [];
    $errors = [];
    $unlock = null;
    try {
        $q = $r->get_query_params();
        unset($q['rest_route']);
        foreach ($q as $v) {
            check(is_string($v) && strlen($v) <= 200, 'Invalid query', 400);
        }
        if (!in_array($op, ['terms', 'searchProperties'], true)) {
            only($q, []);
        }
        $upload = $op === 'uploadMedia';
        check(
            (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) <= ($upload ? limit() + 65536 : 262144) &&
                ($upload || strlen((string) $r->get_body()) <= 262144),
            'Request too large',
            413,
        );
        $body = [];
        if (!in_array($r->get_method(), ['GET', 'HEAD'])) {
            $unlock = lock_api();
            if ($upload) {
                $body = $r->get_body_params();
            } elseif ((string) $r->get_body() !== '') {
                check(
                    $r->is_json_content_type() && str_starts_with(ltrim($r->get_body()), '{'),
                    'Expected JSON object',
                    400,
                );
                $body = $r->get_json_params();
                check(is_array($body), 'Invalid body', 400);
            }
        }
        if ($key) {
            $action = [
                'getImport' => '',
                'uploadMedia' => 'media',
                'validateImport' => 'validate',
                'commitImport' => 'commit',
                'cancelImport' => 'cancel',
            ][$op];
            $result = import_action(session($key), $action, $body, $r->get_file_params());
        } else {
            switch ($op) {
                case 'health':
                    $result = health();
                    break;
                case 'schema':
                    $result = schema();
                    break;
                case 'taxonomies':
                    $result = ['taxonomies' => taxes()];
                    break;
                case 'terms':
                    only($q, ['search', 'page', 'per_page']);
                    $result = [
                        'items' => terms(
                            $params['taxonomy'],
                            $q['search'] ?? '',
                            page_number($q, 'page', 1, 10000),
                            page_number($q, 'per_page', 50, 100),
                        ),
                    ];
                    break;
                case 'searchProperties':
                    $result = search($q);
                    break;
                case 'getProperty':
                    $result = record($id);
                    break;
                case 'preview':
                    $result = links($id);
                    break;
                case 'createImport':
                    $result = start_import($body);
                    break;
                case 'validateProperty':
                case 'validateNew':
                    only($body, ['property', 'rollback']);
                    check(
                        !isset($body['rollback']) || is_bool($body['rollback']),
                        'Expected rollback boolean',
                    );
                    if (!empty($body['rollback'])) {
                        only($body, ['rollback']);
                        target($id, true);
                        $result = rollback_plan($id);
                    } else {
                        $result = plan($id, $body['property'] ?? []);
                        if ($id && empty($body['property'])) {
                            $d = record($id)['property'];
                            verify_index($id, $d['v2_units']);
                            foreach (fields() as $name => $field) {
                                if (metadata_exists('post', $id, $name)) {
                                    check(
                                        get_post_meta($id, '_' . $name, true) === $field['key'],
                                        "Invalid reference: $name",
                                    );
                                }
                            }
                            $result['verification_results'] = ['index' => true, 'references' => true];
                        }
                    }
                    break;
                case 'updateProperty':
                case 'rollback':
                    only(
                        $body,
                        $op === 'rollback'
                            ? ['version', 'confirmation', 'confirmed_property_id']
                            : ['property', 'version', 'confirmation', 'confirmed_property_id'],
                    );
                    $result = apply_change($id, $body, [], $op === 'rollback');
                    break;
                default:
                    throw new Problem('Unknown route', 404);
            }
        }
    } catch (\Throwable $e) {
        $known = $e instanceof Problem;
        $status = $known ? $e->getCode() : 500;
        $errors[] = $known ? $e->getMessage() : 'Internal processing error';
        $result = $known ? $e->details : [];
    } finally {
        if ($unlock) {
            $unlock();
        }
    }
    $id = $result['property_id'] ?? $id;
    $key = $result['import_id'] ?? $key;
    audit($op . ($errors ? ' error ' . $status . ' ' . $errors[0] : ' ok'), $id, $key, $request);
    $response = new \WP_REST_Response(
        $result + [
            'success' => !$errors,
            'request_id' => $request,
            'property_id' => $id,
            'import_id' => $key,
            'status' => $errors ? 'error' : 'ok',
            'errors' => $errors,
            'warnings' => [],
            'changed_fields' => [],
            'verification_results' => [],
        ],
        $status,
    );
    $response->header('Cache-Control', 'private, no-store');
    return $response;
}
