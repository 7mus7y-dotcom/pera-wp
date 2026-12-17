<?php

if (!defined('ABSPATH')) {
    exit;
}

function peracrm_rest_register_lead_intake()
{
    register_rest_route('peracrm/v1', '/lead-intake', [
        'methods' => WP_REST_Server::CREATABLE,
        'callback' => 'peracrm_rest_receive_lead',
        'permission_callback' => 'peracrm_rest_authorize_lead_intake',
    ]);
}

function peracrm_rest_authorize_lead_intake(WP_REST_Request $request)
{
    $hash = defined('PERACRM_LEAD_INTAKE_TOKEN_SHA256') ? PERACRM_LEAD_INTAKE_TOKEN_SHA256 : '';
    $token = (string) $request->get_header('X-Pera-Lead-Token');
    if (!is_ssl() || !is_string($hash) || !preg_match('/^[a-f0-9]{64}$/D', $hash)
        || !preg_match('/^[a-f0-9]{64}$/D', $token) || !hash_equals($hash, hash('sha256', $token))) {
        return new WP_Error('peracrm_lead_unauthorized', 'Lead intake authentication required.', ['status' => 401]);
    }

    return true;
}

function peracrm_rest_receive_lead(WP_REST_Request $request)
{
    $body = $request->get_json_params();
    if (!is_array($body)) {
        return new WP_Error('peracrm_lead_invalid', 'Send a JSON object.', ['status' => 400]);
    }

    foreach (['phone' => 40, 'message' => 8000, 'name' => 200, 'source_url' => 2000, 'language' => 20] as $field => $limit) {
        if (array_key_exists($field, $body) && (!is_string($body[$field]) || strlen($body[$field]) > $limit)) {
            return new WP_Error('peracrm_lead_invalid', 'Invalid field: ' . $field, ['status' => 400]);
        }
    }

    $raw_phone = $body['phone'] ?? '';
    $phone = peracrm_whatsapp_normalize_phone($raw_phone);
    $message = sanitize_textarea_field($body['message'] ?? '');
    $name = sanitize_text_field($body['name'] ?? '');
    $source = esc_url_raw($body['source_url'] ?? '', ['https']);
    $language = sanitize_text_field($body['language'] ?? '');

    if (!preg_match('/^\+[0-9 ().-]+$/D', $raw_phone)
        || !preg_match('/^\+[1-9][0-9]{6,14}$/D', $phone) || $message === '') {
        return new WP_Error('peracrm_lead_invalid', 'An international phone number with + and a message are required.', ['status' => 400]);
    }
    if (!empty($body['source_url'])) {
        $parts = wp_parse_url($source);
        if (($parts['scheme'] ?? '') !== 'https'
            || !in_array(strtolower($parts['host'] ?? ''), ['peraproperty.com', 'www.peraproperty.com'], true)
            || isset($parts['user']) || isset($parts['port'])) {
            return new WP_Error('peracrm_lead_invalid', 'Source URL must be an HTTPS Pera Property URL.', ['status' => 400]);
        }
    }
    if ($language !== '' && !preg_match('/^[a-z]{2,3}(?:-[a-z0-9]{2,8})?$/iD', $language)) {
        return new WP_Error('peracrm_lead_invalid', 'Language must be a language code such as ar.', ['status' => 400]);
    }

    $note = "WhatsApp enquiry (manual intake)\n\n" . $message;
    if ($language !== '') {
        $note .= "\n\nLanguage: " . $language;
    }
    if ($source !== '') {
        $note .= "\n\nSource page: " . $source;
    }

    return peracrm_with_target_blog(static function () use ($phone, $name, $note) {
        return peracrm_persist_manual_whatsapp_lead($phone, $name, $note);
    });
}

function peracrm_persist_manual_whatsapp_lead($phone, $name, $note)
{
    global $wpdb;
    $unavailable = new WP_Error('peracrm_lead_unavailable', 'Lead intake is temporarily unavailable.', ['status' => 503]);

    if (peracrm_whatsapp_is_business_phone($phone)) {
        return new WP_Error('peracrm_lead_invalid', 'Use the sender’s phone number.', ['status' => 400]);
    }

    $actor = function_exists('peracrm_ingest_default_admin_user_id') ? (int) peracrm_ingest_default_admin_user_id() : 0;
    if ($actor <= 0 || !peracrm_notes_table_exists()) {
        return $unavailable;
    }

    $lock = peracrm_whatsapp_client_lock_option_name($phone);
    $claim = peracrm_whatsapp_acquire_client_lock($lock);
    if (!is_array($claim)) {
        return $unavailable;
    }

    try {
        $client_id = peracrm_whatsapp_find_client_by_phone($phone);
        $state = 'attached';
        if (!$client_id) {
            $client_id = peracrm_whatsapp_create_client_from_inbound($phone, $name, 'whatsapp_manual');
            if (!$client_id) {
                return $unavailable;
            }
            $state = 'created';
        }

        $table = peracrm_table('crm_notes');
        $visibility = peracrm_notes_table_has_visibility_column() ? " AND visibility = 'internal'" : '';
        $note = sanitize_textarea_field($note);
        $note_id = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM {$table} WHERE client_id = %d AND BINARY note_body = %s{$visibility} LIMIT 1",
            $client_id,
            $note
        ));

        if ($wpdb->last_error !== '' || (!$note_id && !peracrm_notes_create($client_id, $actor, $note))) {
            if ($state === 'created') {
                peracrm_whatsapp_rollback_created_client($client_id);
            }
            return $unavailable;
        }

        return new WP_REST_Response([
            'result' => $note_id ? 'already_recorded' : $state,
            'client_id' => $client_id,
            'client_url' => home_url('/crm/client/' . $client_id . '/'),
        ], $state === 'created' ? 201 : 200);
    } finally {
        peracrm_whatsapp_release_client_lock($lock, $claim);
    }
}
