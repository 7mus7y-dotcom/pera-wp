<?php
/**
 * Enquiry Handlers (Sell / Rent / Property / Citizenship)
 * Location: /inc/enquiry.php
 *
 * Loads only when required (see functions.php loader snippet below).
 */

if ( ! defined( 'ABSPATH' ) ) {
  exit;
}

if ( ! defined( 'PERA_CRM_DEBUG_FORMS' ) ) {
  define( 'PERA_CRM_DEBUG_FORMS', false );
}

if ( ! defined( 'PERA_CITIZENSHIP_SPAM_LOG' ) ) {
  define( 'PERA_CITIZENSHIP_SPAM_LOG', false );
}

function pera_forms_get_request_id() {
  static $request_id = null;

  if ( null !== $request_id ) {
    return $request_id;
  }

  if ( function_exists( 'wp_generate_uuid4' ) ) {
    $request_id = sanitize_key( wp_generate_uuid4() );
  }

  if ( empty( $request_id ) ) {
    $request_id = sanitize_key( uniqid( 'pera_forms_', true ) );
  }

  return $request_id;
}

function pera_forms_debug_log( $message, array $context = array() ) {
  if ( ! ( defined( 'PERA_CRM_DEBUG_FORMS' ) && PERA_CRM_DEBUG_FORMS ) ) {
    return;
  }

  $context['rid'] = pera_forms_get_request_id();

  $safe_context = array();
  foreach ( $context as $key => $value ) {
    $safe_key = sanitize_key( (string) $key );
    if ( is_scalar( $value ) || null === $value ) {
      $safe_context[ $safe_key ] = $value;
    }
  }

  $line = '[Pera forms] ' . sanitize_text_field( (string) $message ) . ' ' . wp_json_encode( $safe_context );

  $upload_dir = wp_get_upload_dir();
  $log_dir    = isset( $upload_dir['basedir'] ) ? trailingslashit( $upload_dir['basedir'] ) : '';
  $log_file   = $log_dir ? $log_dir . 'pera-forms.log' : '';

  if ( $log_dir && ( is_dir( $log_dir ) || wp_mkdir_p( $log_dir ) ) && is_writable( $log_dir ) ) {
    $can_write_target = ( ! file_exists( $log_file ) && is_writable( $log_dir ) ) || ( file_exists( $log_file ) && is_writable( $log_file ) );

    if ( $can_write_target ) {
      clearstatcache( true, $log_file );
      if ( file_exists( $log_file ) && filesize( $log_file ) > 5 * 1024 * 1024 ) {
        $rotated = $log_dir . 'pera-forms.log.1';
        if ( file_exists( $rotated ) && is_writable( $rotated ) ) {
          @unlink( $rotated );
        }
        @rename( $log_file, $rotated );
      }

      @file_put_contents( $log_file, gmdate( 'c' ) . ' ' . $line . PHP_EOL, FILE_APPEND );
      return;
    }
  }

  error_log( $line );
}


function pera_citizenship_allowed_redirect_paths() {
  return array( '/citizenship-by-investment/', '/zh-citizenship-by-investment/' );
}

function pera_citizenship_redirect_path_from_post() {
  $redirect_path = isset( $_POST['citizenship_redirect_path'] ) ? sanitize_text_field( wp_unslash( $_POST['citizenship_redirect_path'] ) ) : '/citizenship-by-investment/';

  if ( ! in_array( $redirect_path, pera_citizenship_allowed_redirect_paths(), true ) ) {
    return '/citizenship-by-investment/';
  }

  return $redirect_path;
}

function pera_citizenship_redirect_url( $status ) {
  $status = sanitize_key( (string) $status );
  if ( '' === $status ) {
    $status = 'failed';
  }

  return home_url( pera_citizenship_redirect_path_from_post() . '?enquiry=' . rawurlencode( $status ) . '#citizenship-form' );
}

function pera_forms_nonce_failure_redirect( $form_key, $fallback_url, $query_arg, $anchor = '' ) {
  if ( 'pera_citizenship_action' === $form_key ) {
    $redirect = pera_citizenship_redirect_url( 'failed' );
  } else {
    $redirect = ! empty( $_POST['_wp_http_referer'] )
      ? esc_url_raw( wp_unslash( $_POST['_wp_http_referer'] ) )
      : home_url( $fallback_url );

    $redirect = preg_replace( '/#.*$/', '', $redirect );
    $redirect = add_query_arg(
      array(
        $query_arg => 'failed',
        'reason'   => 'nonce',
      ),
      $redirect
    );

    if ( $anchor ) {
      $redirect .= $anchor;
    }
  }

  pera_forms_debug_log(
    'nonce_redirect',
    array(
      'form_key'     => $form_key,
      'handler'      => __FUNCTION__,
      'nonce_status' => 'fail',
      'redirect'     => $redirect,
    )
  );

  wp_safe_redirect( $redirect );
  exit;
}


function pera_forms_log_keyword_block( $form_key, $context = '' ) {
  $form_key = sanitize_key( (string) $form_key );
  $context  = sanitize_key( (string) $context );

  pera_forms_debug_log(
    'keyword_blocked',
    array(
      'form_key' => $form_key,
      'handler'  => __FUNCTION__,
      'context'  => $context,
    )
  );

  error_log( '[Pera forms] blocked keyword spam ' . wp_json_encode( array( 'form_key' => $form_key, 'context' => $context ) ) );
}

function pera_forms_blocked_submission_exit( $form_key, $context = '' ) {
  pera_forms_log_keyword_block( $form_key, $context );
  wp_safe_redirect( pera_forms_failed_submission_redirect_url() );
  exit;
}

function pera_forms_failed_submission_redirect_url() {
  $redirect = ! empty( $_POST['_wp_http_referer'] )
    ? esc_url_raw( wp_unslash( $_POST['_wp_http_referer'] ) )
    : home_url();

  $redirect = preg_replace( '/#.*$/', '', $redirect );
  $anchor   = '';

  if ( isset( $_POST['sr_action'] ) ) {
    $redirect     = add_query_arg( 'sr_status', 'failed', $redirect );
    $form_context = isset( $_POST['form_context'] ) ? sanitize_text_field( wp_unslash( $_POST['form_context'] ) ) : '';
    $anchor       = ( 'property' === $form_context ) ? '#contact-form' : '#contact';
  } elseif ( isset( $_POST['fav_enquiry_action'] ) ) {
    $redirect = add_query_arg( 'enquiry', 'failed', $redirect );
    $anchor   = '#favourites-enquiry';
  } elseif ( isset( $_POST['pera_citizenship_action'] ) ) {
    return pera_citizenship_redirect_url( 'failed' );
  } else {
    $redirect = add_query_arg( 'enquiry', 'failed', $redirect );
  }

  return $redirect . $anchor;
}

/**
 * Shared request IP helper.
 */
function pera_forms_client_ip() {
  if ( ! empty( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) {
    $parts = explode( ',', sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) );
    return trim( $parts[0] );
  }

  if ( ! empty( $_SERVER['REMOTE_ADDR'] ) ) {
    return sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) );
  }

  return '';
}

function pera_forms_global_rate_limit() {
  $ip = pera_forms_client_ip();

  if ( $ip === '' ) {
    return;
  }

  $ua = $_SERVER['HTTP_USER_AGENT'] ?? '';

  $key = 'pera_forms_daily_' . md5( $ip . '|' . $ua );

  $count = (int) get_transient( $key );
  $count++;

  set_transient( $key, $count, DAY_IN_SECONDS );

  if ( $count > 5 ) {
    pera_forms_debug_log(
      'rate_limit_blocked',
      array(
        'handler' => __FUNCTION__,
      )
    );
    wp_safe_redirect( pera_forms_failed_submission_redirect_url() );
    exit;
  }
}

function pera_forms_honeypot_triggered() {
  if ( isset( $_POST['pera_hp'] ) && trim( (string) $_POST['pera_hp'] ) !== '' ) {
    return true;
  }

  return false;
}

function pera_citizenship_turnstile_site_key() {
  return defined( 'PERA_TURNSTILE_SITE_KEY' ) ? sanitize_text_field( (string) PERA_TURNSTILE_SITE_KEY ) : '';
}

function pera_citizenship_turnstile_secret_key() {
  return defined( 'PERA_TURNSTILE_SECRET_KEY' ) ? sanitize_text_field( (string) PERA_TURNSTILE_SECRET_KEY ) : '';
}

function pera_forms_ip_hash() {
  $ip = pera_forms_client_ip();

  return $ip !== '' ? md5( $ip ) : '';
}

function pera_citizenship_turnstile_log_context( $token, $status, $http_code = null, array $siteverify = array() ) {
  $home_host = wp_parse_url( home_url(), PHP_URL_HOST );
  $token     = sanitize_text_field( (string) $token );

  $context = array(
    'handler'        => __FUNCTION__,
    'status'         => sanitize_key( (string) $status ),
    'request_host'   => is_string( $home_host ) ? sanitize_text_field( $home_host ) : '',
    'remote_ip_hash' => pera_forms_ip_hash(),
    'token_present'  => $token !== '' ? 1 : 0,
    'token_len'      => strlen( $token ),
    'http_code'      => is_numeric( $http_code ) ? (int) $http_code : 0,
    'cf_success'     => isset( $siteverify['success'] ) ? (int) (bool) $siteverify['success'] : 0,
    'cf_errors'      => '',
    'cf_action'      => '',
    'cf_cdata'       => '',
    'cf_hostname'    => '',
    'cf_challenge_ts'=> '',
  );

  if ( ! empty( $siteverify['error-codes'] ) && is_array( $siteverify['error-codes'] ) ) {
    $errors = array_map( 'sanitize_key', array_map( 'strval', $siteverify['error-codes'] ) );
    $errors = array_filter( $errors, 'strlen' );
    if ( ! empty( $errors ) ) {
      $context['cf_errors'] = implode( ',', $errors );
    }
  }

  if ( isset( $siteverify['action'] ) ) {
    $context['cf_action'] = sanitize_text_field( (string) $siteverify['action'] );
  }

  if ( isset( $siteverify['cdata'] ) ) {
    $context['cf_cdata'] = sanitize_text_field( (string) $siteverify['cdata'] );
  }

  if ( isset( $siteverify['hostname'] ) ) {
    $context['cf_hostname'] = sanitize_text_field( (string) $siteverify['hostname'] );
  }

  if ( isset( $siteverify['challenge_ts'] ) ) {
    $context['cf_challenge_ts'] = sanitize_text_field( (string) $siteverify['challenge_ts'] );
  }

  return $context;
}

function pera_citizenship_log_blocked_attempt( $reason ) {
  if ( ! ( defined( 'PERA_CITIZENSHIP_SPAM_LOG' ) && PERA_CITIZENSHIP_SPAM_LOG ) ) {
    return;
  }

  $ip = pera_forms_client_ip();
  $ua = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';

  error_log( '[Pera citizenship spam] ' . wp_json_encode( array(
    'reason'    => sanitize_key( (string) $reason ),
    'timestamp' => time(),
    'ip_hash'   => $ip !== '' ? md5( $ip ) : '',
    'ua'        => $ua,
  ) ) );
}


function pera_citizenship_turnstile_check( $token ) {
  $cached_status = isset( $_POST['_pera_citizenship_turnstile_status'] ) ? sanitize_key( (string) wp_unslash( $_POST['_pera_citizenship_turnstile_status'] ) ) : '';
  if ( in_array( $cached_status, array( 'ok', 'turnstile_missing_token', 'turnstile_invalid', 'turnstile_api_error' ), true ) ) {
    pera_forms_debug_log(
      'turnstile_check_reused_cached_result',
      array_merge(
        pera_citizenship_turnstile_log_context( $token, $cached_status ),
        array( 'verification_source' => 'reused_cached_result' )
      )
    );

    return $cached_status;
  }

  $secret = pera_citizenship_turnstile_secret_key();
  if ( $secret === '' ) {
    $_POST['_pera_citizenship_turnstile_status'] = 'turnstile_api_error';
    $_POST['_pera_citizenship_turnstile_valid']  = '0';
    pera_forms_debug_log(
      'turnstile_check_api_error',
      array_merge(
        pera_citizenship_turnstile_log_context( $token, 'turnstile_api_error' ),
        array( 'verification_source' => 'remote_checked' )
      )
    );
    return 'turnstile_api_error';
  }

  $token = sanitize_text_field( (string) $token );
  if ( $token === '' ) {
    $_POST['_pera_citizenship_turnstile_status'] = 'turnstile_missing_token';
    $_POST['_pera_citizenship_turnstile_valid']  = '0';
    pera_forms_debug_log(
      'turnstile_check_missing_token',
      array_merge(
        pera_citizenship_turnstile_log_context( $token, 'turnstile_missing_token' ),
        array( 'verification_source' => 'remote_checked' )
      )
    );
    return 'turnstile_missing_token';
  }

  $response = wp_remote_post(
    'https://challenges.cloudflare.com/turnstile/v0/siteverify',
    array(
      'timeout' => 10,
      'body'    => array(
        'secret'   => $secret,
        'response' => $token,
        'remoteip' => pera_forms_client_ip(),
      ),
    )
  );

  if ( is_wp_error( $response ) ) {
    $_POST['_pera_citizenship_turnstile_status'] = 'turnstile_api_error';
    $_POST['_pera_citizenship_turnstile_valid']  = '0';
    pera_forms_debug_log(
      'turnstile_check_api_error',
      array_merge(
        pera_citizenship_turnstile_log_context( $token, 'turnstile_api_error' ),
        array( 'verification_source' => 'remote_checked' )
      )
    );
    return 'turnstile_api_error';
  }

  $http_code = wp_remote_retrieve_response_code( $response );
  $body      = json_decode( (string) wp_remote_retrieve_body( $response ), true );
  $is_valid  = is_array( $body ) && ! empty( $body['success'] );
  $status    = $is_valid ? 'ok' : 'turnstile_invalid';

  $_POST['_pera_citizenship_turnstile_status'] = $status;
  $_POST['_pera_citizenship_turnstile_valid']  = $is_valid ? '1' : '0';

  if ( ! $is_valid ) {
    pera_forms_debug_log(
      'turnstile_check_invalid',
      array_merge(
        pera_citizenship_turnstile_log_context( $token, 'turnstile_invalid', $http_code, is_array( $body ) ? $body : array() ),
        array( 'verification_source' => 'remote_checked' )
      )
    );
  } else {
    pera_forms_debug_log(
      'turnstile_check_ok',
      array_merge(
        pera_citizenship_turnstile_log_context( $token, 'ok', $http_code, $body ),
        array( 'verification_source' => 'remote_checked' )
      )
    );
  }

  return $status;
}

function pera_citizenship_failed_redirect( $reason = 'blocked' ) {
  $redirect = pera_citizenship_redirect_url( 'failed' );
  pera_forms_debug_log(
    'redirect',
    array(
      'form_key'        => 'pera_citizenship_action',
      'handler'         => __FUNCTION__,
      'redirect_status' => 'failed',
      'reason'          => sanitize_key( (string) $reason ),
      'redirect'        => $redirect,
    )
  );
  wp_safe_redirect( $redirect );
  exit;
}

/**
 * Conservative URL-like detector for spam payloads.
 */
function pera_citizenship_has_url_like_content( $value ) {
  $value = strtolower( trim( (string) $value ) );
  if ( $value === '' ) {
    return false;
  }

  if ( preg_match( '/(?:https?:\/\/|www\.)/i', $value ) ) {
    return true;
  }

  return (bool) preg_match( '/\b[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.(?:com|net|org|info|biz|co|io|ru|cn|xyz|top)\b/i', $value );
}

function pera_citizenship_is_obvious_spam_payload( $name, $message ) {
  $name    = trim( (string) $name );
  $message = trim( (string) $message );
  $joined  = strtolower( $name . ' ' . $message );

  if ( preg_match( '/(.)\1{6,}/u', $joined ) ) {
    return true;
  }

  if ( preg_match( '/\b(?:seo services|guest post|backlink(?:s)?|casino|forex signals|crypto pump|telegram channel)\b/i', $joined ) ) {
    return true;
  }

  if ( $message !== '' && preg_match_all( '/(?:https?:\/\/|www\.)/i', $message ) >= 2 ) {
    return true;
  }

  return false;
}

function pera_citizenship_is_too_fast( $submitted_start ) {
  $started_at = absint( $submitted_start );
  if ( $started_at <= 0 ) {
    return true;
  }

  return ( time() - $started_at ) < 5;
}

function pera_citizenship_is_rate_limited() {
  if ( isset( $_POST['_pera_citizenship_rate_limited'] ) ) {
    return $_POST['_pera_citizenship_rate_limited'] === '1';
  }

  $ip = pera_forms_client_ip();
  $ua = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
  $fingerprint = md5( $ip . '|' . $ua );

  $blocked_key = 'pera_citizenship_block_' . $fingerprint;
  if ( get_transient( $blocked_key ) ) {
    $_POST['_pera_citizenship_rate_limited'] = '1';
    return true;
  }

  $count_key = 'pera_citizenship_count_' . $fingerprint;
  $count     = (int) get_transient( $count_key );
  $count++;
  set_transient( $count_key, $count, 5 * MINUTE_IN_SECONDS );

  if ( $count > 2 ) {
    set_transient( $blocked_key, 1, 15 * MINUTE_IN_SECONDS );
    $_POST['_pera_citizenship_rate_limited'] = '1';
    return true;
  }

  $_POST['_pera_citizenship_rate_limited'] = '0';

  return false;
}

function pera_citizenship_verify_turnstile( $token ) {
  return pera_citizenship_turnstile_check( $token ) === 'ok';
}

/**
 * Build canonical sr_phone value from new split fields or legacy field.
 *
 * @param array<string,mixed>|null $source Optional source array (defaults to $_POST).
 */
function pera_enquiry_canonical_sr_phone( $source = null ) {
  $source = is_array( $source ) ? $source : $_POST;

  if ( function_exists( 'peracrm_phone_canonical_from_source' ) ) {
    return peracrm_phone_canonical_from_source( $source, 'sr_phone_country', 'sr_phone_national', 'sr_phone' );
  }

  $country_raw = isset( $source['sr_phone_country'] ) ? sanitize_text_field( wp_unslash( (string) $source['sr_phone_country'] ) ) : '';
  $national_raw = isset( $source['sr_phone_national'] ) ? sanitize_text_field( wp_unslash( (string) $source['sr_phone_national'] ) ) : '';
  $legacy_raw = isset( $source['sr_phone'] ) ? sanitize_text_field( wp_unslash( (string) $source['sr_phone'] ) ) : '';

  $country_digits = preg_replace( '/\D+/', '', $country_raw );
  $country_code = $country_digits !== '' ? '+' . $country_digits : '';

  $national_digits = preg_replace( '/\D+/', '', $national_raw );
  $national_digits = ltrim( (string) $national_digits, '0' );

  if ( $country_code !== '' && $national_digits !== '' ) {
    return $country_code . $national_digits;
  }

  if ( $legacy_raw !== '' ) {
    return preg_replace( '/[^0-9+]/', '', $legacy_raw );
  }

  return '';
}

/**
 * Phone value for human-readable email output.
 *
 * @param array<string,mixed>|null $source Optional source array (defaults to $_POST).
 */
function pera_enquiry_email_sr_phone( $source = null ) {
  $source = is_array( $source ) ? $source : $_POST;

  $canonical = pera_enquiry_canonical_sr_phone( $source );
  if ( $canonical !== '' ) {
    return $canonical;
  }

  $country_raw   = isset( $source['sr_phone_country'] ) ? sanitize_text_field( wp_unslash( (string) $source['sr_phone_country'] ) ) : '';
  $national_raw  = isset( $source['sr_phone_national'] ) ? sanitize_text_field( wp_unslash( (string) $source['sr_phone_national'] ) ) : '';
  $country_value = preg_replace( '/\D+/', '', $country_raw );
  $number_value  = preg_replace( '/\D+/', '', $national_raw );
  $number_value  = ltrim( (string) $number_value, '0' );

  return trim( ( $country_value ? '+' . $country_value : '' ) . $number_value );
}

/**
 * Auto-reply helpers.
 */
function pera_enquiry_autoreply_is_rate_limited( $context, $email ) {
  $ip = '';
  if ( ! empty( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) {
    $parts = explode( ',', sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) );
    $ip    = trim( $parts[0] );
  } elseif ( ! empty( $_SERVER['REMOTE_ADDR'] ) ) {
    $ip = sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) );
  }

  $email = strtolower( sanitize_email( $email ) );
  $key   = 'pera_autoreply_' . md5( $context . '|' . $email . '|' . $ip );

  if ( get_transient( $key ) ) {
    return true;
  }

  set_transient( $key, 1, 60 );
  return false;
}

function pera_enquiry_autoreply_first_name( $name ) {
  $name = trim( (string) $name );
  if ( $name === '' ) {
    return '';
  }

  $parts = preg_split( '/\s+/', $name );
  return $parts ? $parts[0] : '';
}

function pera_enquiry_send_logged_mail( $form_key, $mail_context, $to, $subject, $body, array $headers = array(), array $meta = array() ) {
  pera_forms_debug_log(
    'mail_attempt',
    array(
      'form_key' => $form_key,
      'handler'  => __FUNCTION__,
      'context'  => $mail_context,
      'recipient'=> is_array( $to ) ? implode( ',', $to ) : (string) $to,
    )
  );

  $sent   = true;
  $status = 'sent';

  if ( ! defined( 'PERA_DISABLE_ENQUIRY_EMAIL' ) || ! PERA_DISABLE_ENQUIRY_EMAIL ) {
    if ( function_exists( 'pera_enquiry_email_last_failure_clear' ) ) {
      pera_enquiry_email_last_failure_clear();
    }

    $sent   = wp_mail( $to, $subject, $body, $headers );
    $status = $sent ? 'sent' : 'failed';

    if ( ! $sent && function_exists( 'pera_enquiry_email_last_failure_get' ) ) {
      $wp_mail_error = trim( (string) pera_enquiry_email_last_failure_get() );
      if ( $wp_mail_error !== '' ) {
        $meta['wp_mail_error'] = $wp_mail_error;
      }
    }
  } else {
    $status = 'skipped';
    pera_forms_debug_log(
      'mail_skipped',
      array(
        'form_key' => $form_key,
        'reason'   => 'email_disabled',
      )
    );
  }

  if ( function_exists( 'pera_enquiry_email_log_event' ) ) {
    pera_enquiry_email_log_event(
      array(
        'form_key'     => $form_key,
        'mail_context' => $mail_context,
        'recipient'    => $to,
        'subject'      => $subject,
        'status'       => $status,
        'meta'         => $meta,
      )
    );
  }

  pera_forms_debug_log(
    'mail_result',
    array(
      'form_key' => $form_key,
      'handler'  => __FUNCTION__,
      'context'  => $mail_context,
      'wp_mail'  => $sent ? '1' : '0',
    )
  );

  return $sent;
}

function pera_send_enquiry_autoreply( $context, $to_email, $subject, array $lines ) {
  if ( function_exists( 'pera_client_autoreply_enabled' ) && ! pera_client_autoreply_enabled() ) {
    return false;
  }

  if ( ! is_email( $to_email ) ) {
    return false;
  }

  if ( pera_enquiry_autoreply_is_rate_limited( $context, $to_email ) ) {
    return false;
  }

  $host = wp_parse_url( home_url(), PHP_URL_HOST );
  $host = $host ? preg_replace( '/^www\./', '', $host ) : 'peraproperty.com';

  $headers = array(
    'From: Pera Property <no-reply@' . $host . '>',
    'Reply-To: Pera Property <info@peraproperty.com>',
    'Content-Type: text/plain; charset=UTF-8',
  );

  $body = implode( "\n", array_filter( $lines, 'strlen' ) );
  $sent = pera_enquiry_send_logged_mail(
    'enquiry_autoreply',
    sanitize_key( (string) $context ),
    $to_email,
    $subject,
    $body,
    $headers
  );

  if ( ! $sent ) {
    error_log( 'Auto-reply failed for ' . $context . ' enquiry.' );
  }

  return $sent;
}

/**
 * Master handler for both Citizenship and Sell/Rent/Property enquiries.
 */
function pera_handle_citizenship_enquiry() {
  static $handled = false;

  if ( $_SERVER['REQUEST_METHOD'] !== 'POST' ) {
    return;
  }

  $has_enquiry_key = isset( $_POST['sr_action'] ) || isset( $_POST['pera_citizenship_action'] ) || isset( $_POST['fav_enquiry_action'] );
  if ( ! $has_enquiry_key ) {
    return;
  }

  if ( pera_forms_honeypot_triggered() ) {
    pera_forms_debug_log(
      'honeypot_triggered',
      array(
        'handler' => __FUNCTION__,
      )
    );

    wp_safe_redirect( pera_forms_failed_submission_redirect_url() );
    exit;
  }

  pera_forms_global_rate_limit();

  if ( $handled ) {
    pera_forms_debug_log( 'double_process_guard', array( 'handler' => __FUNCTION__ ) );
    return;
  }

  $handled = true;

  /* =========================================
   * A) SELL / RENT / PROPERTY ENQUIRY BRANCH
   * Trigger: <input type="hidden" name="sr_action" value="1">
   * ========================================= */
  if ( isset( $_POST['sr_action'] ) ) {
    pera_forms_debug_log(
      'handler_hit',
      array(
        'form_key' => 'sr_action',
        'route'    => 'init',
        'handler'  => __FUNCTION__,
      )
    );

    // Security: SR nonce
    $sr_nonce = isset( $_POST['sr_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['sr_nonce'] ) ) : '';
    if ( '' === $sr_nonce || ! wp_verify_nonce( $sr_nonce, 'pera_seller_landlord_enquiry' ) ) {
      $failed_context = isset( $_POST['form_context'] ) ? sanitize_text_field( wp_unslash( $_POST['form_context'] ) ) : '';
      $failed_anchor  = ( 'property' === $failed_context ) ? '#contact-form' : '#contact';
      pera_forms_debug_log( 'nonce_fail', array( 'form_key' => 'sr_action', 'handler' => __FUNCTION__, 'nonce_status' => '' === $sr_nonce ? 'missing' : 'invalid' ) );
      pera_forms_nonce_failure_redirect( 'sr_action', '/', 'sr_status', $failed_anchor );
    }
    pera_forms_debug_log( 'nonce_pass', array( 'form_key' => 'sr_action', 'handler' => __FUNCTION__, 'nonce_status' => 'pass' ) );

    // Honeypot check – bots fill this, humans don't
    if ( ! empty( $_POST['sr_company'] ?? '' ) ) {
      pera_forms_debug_log( 'spam_trap', array( 'form_key' => 'sr_action', 'handler' => __FUNCTION__, 'spam_trap' => 'triggered' ) );
      $redirect = add_query_arg( 'sr_status', 'failed', home_url( '/' ) ) . '#contact';
      pera_forms_debug_log( 'redirect', array( 'form_key' => 'sr_action', 'handler' => __FUNCTION__, 'redirect_status' => 'failed', 'reason' => 'honeypot', 'redirect' => $redirect ) );
      wp_safe_redirect( $redirect );
      exit;
    }


    // Context (whitelist)
    $raw_context  = isset( $_POST['form_context'] ) ? sanitize_text_field( wp_unslash( $_POST['form_context'] ) ) : 'general';
    $sr_context   = isset( $_POST['sr_context'] ) ? sanitize_text_field( wp_unslash( $_POST['sr_context'] ) ) : '';
    $allowed_ctx  = array( 'sell-page', 'rent-page', 'property', 'general', 'general-contact', 'sell', 'rent', 'asia-partner' );
    $form_context = in_array( $raw_context, $allowed_ctx, true ) ? $raw_context : 'general';
    $sr_context   = ( $sr_context === 'bodrum_property' ) ? $sr_context : '';

    // Core fields
    $name    = isset( $_POST['sr_name'] )  ? sanitize_text_field( wp_unslash( $_POST['sr_name'] ) )  : '';
    $email   = isset( $_POST['sr_email'] ) ? sanitize_email( wp_unslash( $_POST['sr_email'] ) )      : '';
    $phone   = pera_enquiry_canonical_sr_phone( $_POST );
    if ( $phone === '' ) {
      $phone = pera_enquiry_email_sr_phone( $_POST );
    }

    // Keep canonical sr_phone available for downstream handlers expecting legacy field.
    $_POST['sr_phone'] = $phone;
    $consent = ! empty( $_POST['sr_consent'] ) ? 'Yes' : 'No';

    // Optional message
    $message = isset( $_POST['sr_message'] )
      ? sanitize_textarea_field( wp_unslash( $_POST['sr_message'] ) )
      : '';

    // Sell/Rent-only fields
    $intent       = isset( $_POST['sr_intent'] )       ? sanitize_text_field( wp_unslash( $_POST['sr_intent'] ) )       : '';
    $location     = isset( $_POST['sr_location'] )     ? sanitize_text_field( wp_unslash( $_POST['sr_location'] ) )     : '';
    $details      = isset( $_POST['sr_details'] )      ? sanitize_textarea_field( wp_unslash( $_POST['sr_details'] ) )  : '';
    $expectations = isset( $_POST['sr_expectations'] ) ? sanitize_text_field( wp_unslash( $_POST['sr_expectations'] ) ) : '';

    // Property-only hidden fields
    $property_id    = isset( $_POST['sr_property_id'] )    ? absint( $_POST['sr_property_id'] ) : 0;
    $property_title = isset( $_POST['sr_property_title'] ) ? sanitize_text_field( wp_unslash( $_POST['sr_property_title'] ) ) : '';
    $property_url   = isset( $_POST['sr_property_url'] )   ? esc_url_raw( wp_unslash( $_POST['sr_property_url'] ) ) : '';

    $spam_text = implode(
      "\n",
      array_filter(
        array(
          $name,
          $email,
          $phone,
          $message,
          $intent,
          $location,
          $details,
          $expectations,
          $property_title,
          $property_url,
        ),
        'strlen'
      )
    );

    if ( pera_contains_blocked_keywords( $spam_text ) ) {
      pera_forms_blocked_submission_exit( 'sr_action', $sr_context !== '' ? $sr_context : $form_context );
    }

    $to = 'info@peraproperty.com';

    if ( $form_context === 'property' ) {

      $ref     = $property_id ? (string) $property_id : 'N/A';
      $subject_prefix = ( $sr_context === 'bodrum_property' ) ? 'Bodrum property enquiry' : 'Property enquiry';
      $subject = $subject_prefix . ' – ' . ( $property_title ?: 'Listing' ) . ' (Ref: ' . $ref . ')';

      $body  = "New property enquiry submitted:\n\n";
      $body .= "Name: {$name}\n";
      $body .= "Phone: {$phone}\n";
      $body .= "Email: {$email}\n\n";
      $body .= "Listing Ref: {$ref}\n";
      $body .= "Listing Title: " . ( $property_title ?: 'N/A' ) . "\n";
      $body .= "Listing URL: " . ( $property_url ?: 'N/A' ) . "\n\n";
      $body .= "Enquiry context: " . ( $sr_context ?: $form_context ) . "\n";

      if ( $message !== '' ) {
        $body .= "Message:\n{$message}\n\n";
      }

      $body .= "Consent to contact: {$consent}\n";
      $body .= "Form context: {$form_context}\n";

    } else {

      // Normalize intent (sell page may not send radios; rent page does)
      $intent_norm = $intent ?: ( ( $form_context === 'sell-page' ) ? 'sell' : '' );

      if ( $intent_norm === 'sell' ) {
        $subject = 'I want to sell my property';
      } elseif ( $intent_norm === 'rent' ) {
        $subject = 'I want to rent out my property (long-term)';
      } elseif ( $intent_norm === 'short-term' ) {
        $subject = 'I want to rent out my property (short-term / Airbnb)';
      } else {
        $subject = 'New enquiry – ' . $name . ' (' . $form_context . ')';
      }

      $body  = "New enquiry submitted:\n\n";
      $body .= "Name: {$name}\n";
      $body .= "Phone: {$phone}\n";
      $body .= "Email: {$email}\n\n";
      $body .= "Intent: {$intent_norm}\n";
      $body .= "Property location: {$location}\n\n";
      $body .= "Property details:\n{$details}\n\n";
      $body .= "Price / rent expectations: {$expectations}\n\n";

      if ( $message !== '' ) {
        $body .= "Message:\n{$message}\n\n";
      }

      $body .= "Consent to contact: {$consent}\n";
      $body .= "Form context: {$form_context}\n";
    }

    $headers = array(
      'From: ' . ( $name ?: 'Website Enquiry' ) . ' <info@peraproperty.com>',
      'Content-Type: text/plain; charset=UTF-8',
    );
    
    if ( is_email( $email ) ) {
      $headers[] = 'Reply-To: ' . $name . ' <' . $email . '>';
    }


    $sent = pera_enquiry_send_logged_mail(
      'sr_action',
      $sr_context !== '' ? $sr_context : $form_context,
      $to,
      $subject,
      $body,
      $headers,
      array(
        'handler'      => __FUNCTION__,
        'form_context' => $form_context,
        'sr_context'   => $sr_context,
      )
    );

    if ( $sent && $form_context === 'property' && is_email( $email ) ) {
      $first_name = pera_enquiry_autoreply_first_name( $name );
      $greeting   = $first_name ? 'Hello ' . $first_name . ',' : 'Hello,';
      $ref        = $property_id ? (string) $property_id : 'N/A';

      $auto_context_label = ( $sr_context === 'bodrum_property' ) ? 'Bodrum property' : 'Property';
      $auto_lines = array(
        $greeting,
        "We've received your enquiry and recorded the details below.",
        'Name: ' . ( $name ?: 'Not provided' ),
        'Listing title: ' . ( $property_title ?: 'Not provided' ),
        'Listing ref: ' . $ref,
        'Listing link: ' . ( $property_url ?: 'Not provided' ),
        'Enquiry type: ' . $auto_context_label,
        "If any of these details are incorrect, reply to this email and we'll update them.",
        'A consultant will review and contact you via your preferred method.',
        'If you need to add details, reply to this email.',
        'Pera Property',
        'info@peraproperty.com',
      );

      $auto_subject_prefix = ( $sr_context === 'bodrum_property' ) ? 'We received your Bodrum property enquiry' : 'We received your enquiry';
      $auto_subject = $auto_subject_prefix . ' — ' . ( $property_title ?: 'Property listing' );
      $auto_context = ( $sr_context === 'bodrum_property' ) ? 'bodrum_property' : 'property';
      pera_send_enquiry_autoreply( $auto_context, $email, $auto_subject, $auto_lines );
    }

    // Redirect: base (referer), add sr_status, then force the correct fragment by context.
    $redirect = ! empty( $_POST['_wp_http_referer'] )
      ? esc_url_raw( wp_unslash( $_POST['_wp_http_referer'] ) )
      : home_url( '/' );

    // Remove any existing fragment so we can set a deterministic one.
    $redirect = preg_replace( '/#.*$/', '', $redirect );

    // Append success flag
    $redirect = add_query_arg( 'sr_status', $sent ? 'sent' : 'failed', $redirect );

    // Append fragment
    if ( $form_context === 'property' ) {
      $redirect .= '#contact-form';
    } else {
      // Sell / Rent / General enquiries should return to the contact section.
      $redirect .= '#contact';
    }

    pera_forms_debug_log( 'redirect', array( 'form_key' => 'sr_action', 'handler' => __FUNCTION__, 'redirect' => $redirect ) );
    wp_safe_redirect( $redirect );
    exit;
  }

  /* ==============================
   * C) FAVOURITES ENQUIRY BRANCH
   * Trigger: <input type="hidden" name="fav_enquiry_action" value="1">
   * ============================== */
  if ( isset( $_POST['fav_enquiry_action'] ) ) {
    pera_forms_debug_log( 'handler_hit', array( 'form_key' => 'fav_enquiry_action', 'route' => 'init', 'handler' => __FUNCTION__ ) );

    $fav_nonce = isset( $_POST['fav_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['fav_nonce'] ) ) : '';
    if ( '' === $fav_nonce || ! wp_verify_nonce( $fav_nonce, 'pera_favourites_enquiry' ) ) {
      pera_forms_debug_log( 'nonce_fail', array( 'form_key' => 'fav_enquiry_action', 'handler' => __FUNCTION__, 'nonce_status' => '' === $fav_nonce ? 'missing' : 'invalid' ) );
      pera_forms_nonce_failure_redirect( 'fav_enquiry_action', '/my-favourites/', 'enquiry', '#favourites-enquiry' );
    }
    pera_forms_debug_log( 'nonce_pass', array( 'form_key' => 'fav_enquiry_action', 'handler' => __FUNCTION__, 'nonce_status' => 'pass' ) );

    if ( ! empty( $_POST['fav_company'] ?? '' ) ) {
      pera_forms_debug_log( 'spam_trap', array( 'form_key' => 'fav_enquiry_action', 'handler' => __FUNCTION__, 'spam_trap' => 'triggered' ) );
      $redirect = add_query_arg( 'enquiry', 'failed', home_url( '/my-favourites/' ) ) . '#favourites-enquiry';
      pera_forms_debug_log( 'redirect', array( 'form_key' => 'fav_enquiry_action', 'handler' => __FUNCTION__, 'redirect_status' => 'failed', 'reason' => 'honeypot', 'redirect' => $redirect ) );
      wp_safe_redirect( $redirect );
      exit;
    }

    $raw_ids = $_POST['fav_post_ids'] ?? '';
    $ids = array();

    if ( is_array( $raw_ids ) ) {
      $ids = array_map( 'absint', wp_unslash( $raw_ids ) );
    } else {
      $raw_ids = sanitize_text_field( wp_unslash( $raw_ids ) );
      $parts = preg_split( '/[,\s]+/', $raw_ids );
      $ids = array_map( 'absint', $parts ? $parts : array() );
    }

    $ids = array_values( array_unique( array_filter( $ids ) ) );
    $ids = array_slice( $ids, 0, 100 );

    $valid_posts = array();
    if ( ! empty( $ids ) ) {
      $valid_posts = get_posts(
        array(
          'post_type'      => 'property',
          'post_status'    => 'publish',
          'post__in'       => $ids,
          'orderby'        => 'post__in',
          'posts_per_page' => 100,
        )
      );
    }

    $first_name = '';
    $last_name  = '';
    $email      = '';
    $phone      = '';

    if ( is_user_logged_in() ) {
      $current_user = wp_get_current_user();
      $first_name = get_user_meta( $current_user->ID, 'first_name', true );
      $last_name  = get_user_meta( $current_user->ID, 'last_name', true );
      $email      = $current_user->user_email;

      $phone_keys = array( 'phone', 'mobile', 'billing_phone' );
      foreach ( $phone_keys as $phone_key ) {
        $candidate = get_user_meta( $current_user->ID, $phone_key, true );
        if ( $candidate ) {
          $phone = $candidate;
          break;
        }
      }
    }

    $first_name = $first_name ? $first_name : ( isset( $_POST['fav_first_name'] ) ? sanitize_text_field( wp_unslash( $_POST['fav_first_name'] ) ) : '' );
    $last_name  = $last_name ? $last_name : ( isset( $_POST['fav_last_name'] ) ? sanitize_text_field( wp_unslash( $_POST['fav_last_name'] ) ) : '' );
    $email      = $email ? $email : ( isset( $_POST['fav_email'] ) ? sanitize_email( wp_unslash( $_POST['fav_email'] ) ) : '' );
    $phone      = $phone ? $phone : ( isset( $_POST['fav_phone'] ) ? sanitize_text_field( wp_unslash( $_POST['fav_phone'] ) ) : '' );

    $message = isset( $_POST['fav_message'] )
      ? sanitize_textarea_field( wp_unslash( $_POST['fav_message'] ) )
      : '';


    $spam_text = implode(
      "\n",
      array_filter(
        array(
          $first_name,
          $last_name,
          $email,
          $phone,
          $message,
        ),
        'strlen'
      )
    );

    if ( pera_contains_blocked_keywords( $spam_text ) ) {
      pera_forms_blocked_submission_exit( 'fav_enquiry_action', 'favourites' );
    }

    if ( ! $first_name || ! $last_name || ! $phone || ! is_email( $email ) ) {
      wp_die( 'Required fields missing', 'Error', array( 'response' => 400 ) );
    }

    $full_name = trim( $first_name . ' ' . $last_name );
    $to = 'info@peraproperty.com';
    $subject = 'Favourites Enquiry — ' . ( $full_name ?: 'Website user' );

    $body  = "User enquired on all favourites.\n\n";
    $body .= "Name: {$full_name}\n";
    $body .= "Email: {$email}\n";
    $body .= "Mobile: {$phone}\n\n";

    if ( $message !== '' ) {
      $body .= "Message:\n{$message}\n\n";
    }

    $body .= "Favourites:\n";
    $auto_favourites_lines = array();

    if ( ! empty( $valid_posts ) ) {
      foreach ( $valid_posts as $post ) {
        $post_id = $post->ID;
        $title = get_the_title( $post_id );
        $link = get_permalink( $post_id );
        $body .= '#' . $post_id . ' — ' . ( $title ?: 'Untitled' ) . "\n";
        $body .= $link . "\n\n";
        $auto_favourites_lines[] = ( $title ?: 'Untitled' ) . ' — ' . $link;
      }
    } else {
      $body .= "No valid favourites were submitted.\n";
    }

    $headers = array(
      'From: ' . ( $full_name ?: 'Website Enquiry' ) . ' <info@peraproperty.com>',
      'Content-Type: text/plain; charset=UTF-8',
    );

    if ( is_email( $email ) ) {
      $headers[] = 'Reply-To: ' . $full_name . ' <' . $email . '>';
    }

    $sent = pera_enquiry_send_logged_mail(
      'fav_enquiry_action',
      'favourites',
      $to,
      $subject,
      $body,
      $headers,
      array(
        'handler'   => __FUNCTION__,
        'fav_count' => count( $ids ),
      )
    );

    if ( $sent && is_email( $email ) ) {
      $first = pera_enquiry_autoreply_first_name( $full_name );
      $greeting = $first ? 'Hello ' . $first . ',' : 'Hello,';
      $auto_lines = array(
        $greeting,
        "Thanks for your favourites enquiry. We'll respond shortly with details on the properties below.",
        'Requested properties:',
      );

      if ( ! empty( $auto_favourites_lines ) ) {
        foreach ( $auto_favourites_lines as $line ) {
          $auto_lines[] = '- ' . $line;
        }
      } else {
        $auto_lines[] = '- No properties were received.';
      }

      $auto_lines[] = 'If you need to add or update your list, reply to this email.';
      $auto_lines[] = 'Pera Property';
      $auto_lines[] = 'info@peraproperty.com';

      $auto_subject = 'We received your favourites enquiry';
      pera_send_enquiry_autoreply( 'favourites', $email, $auto_subject, $auto_lines );
    }

    if ( is_user_logged_in() && ! empty( $ids ) ) {
      update_user_meta(
        get_current_user_id(),
        'pera_last_fav_enquiry',
        array(
          'timestamp' => current_time( 'mysql' ),
          'ids'       => array_values( array_unique( array_map( 'absint', $ids ) ) ),
        )
      );
    }

    $redirect = ! empty( $_POST['_wp_http_referer'] )
      ? esc_url_raw( wp_unslash( $_POST['_wp_http_referer'] ) )
      : home_url( '/my-favourites/' );
    $redirect = preg_replace( '/#.*$/', '', $redirect );
    $redirect = add_query_arg( 'enquiry', $sent ? 'sent' : 'failed', $redirect );
    $redirect .= '#favourites-enquiry';

    pera_forms_debug_log( 'redirect', array( 'form_key' => 'fav_enquiry_action', 'handler' => __FUNCTION__, 'redirect' => $redirect ) );
    wp_safe_redirect( $redirect );
    exit;
  }

  /* ==============================
   * B) CITIZENSHIP ENQUIRY BRANCH
   * Trigger: <input type="hidden" name="pera_citizenship_action" value="1">
   * ============================== */
  if ( isset( $_POST['pera_citizenship_action'] ) ) {
    pera_forms_debug_log( 'handler_hit', array( 'form_key' => 'pera_citizenship_action', 'route' => 'init', 'handler' => __FUNCTION__ ) );

    $cit_nonce = isset( $_POST['pera_citizenship_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['pera_citizenship_nonce'] ) ) : '';
    if ( '' === $cit_nonce || ! wp_verify_nonce( $cit_nonce, 'pera_citizenship_enquiry' ) ) {
      pera_forms_debug_log( 'nonce_fail', array( 'form_key' => 'pera_citizenship_action', 'handler' => __FUNCTION__, 'nonce_status' => '' === $cit_nonce ? 'missing' : 'invalid' ) );
      pera_forms_nonce_failure_redirect( 'pera_citizenship_action', '/citizenship-by-investment/', 'enquiry', '#citizenship-form' );
    }
    pera_forms_debug_log( 'nonce_pass', array( 'form_key' => 'pera_citizenship_action', 'handler' => __FUNCTION__, 'nonce_status' => 'pass' ) );

    // Anti-spam gate: policy consent must be explicitly provided.
    if ( empty( $_POST['policy'] ) ) {
      pera_citizenship_log_blocked_attempt( 'policy_missing' );
      pera_citizenship_failed_redirect( 'policy_missing' );
    }

    // Anti-spam gate: citizenship honeypot must remain empty.
    $citizenship_company = isset( $_POST['citizenship_company'] ) ? sanitize_text_field( wp_unslash( $_POST['citizenship_company'] ) ) : '';
    if ( $citizenship_company !== '' ) {
      pera_citizenship_log_blocked_attempt( 'honeypot' );
      pera_citizenship_failed_redirect( 'honeypot' );
    }

    // Anti-spam gate: reject forms submitted too quickly.
    $form_start = isset( $_POST['form_start'] ) ? wp_unslash( $_POST['form_start'] ) : '';
    if ( pera_citizenship_is_too_fast( $form_start ) ) {
      pera_citizenship_log_blocked_attempt( 'too_fast' );
      pera_citizenship_failed_redirect( 'too_fast' );
    }

    $name  = isset( $_POST['name'] )  ? sanitize_text_field( wp_unslash( $_POST['name'] ) )  : '';
    $phone = isset( $_POST['phone'] ) ? sanitize_text_field( wp_unslash( $_POST['phone'] ) ) : '';
    $email = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) )      : '';

    $enquiry_type = isset( $_POST['enquiry_type'] ) ? sanitize_text_field( wp_unslash( $_POST['enquiry_type'] ) ) : '';
    $family       = isset( $_POST['family'] )       ? sanitize_text_field( wp_unslash( $_POST['family'] ) )       : '';
    $message      = isset( $_POST['message'] )      ? wp_kses_post( wp_unslash( $_POST['message'] ) )             : '';


    $spam_text = implode(
      "\n",
      array_filter(
        array(
          $name,
          $phone,
          $email,
          $enquiry_type,
          $family,
          wp_strip_all_tags( $message ),
        ),
        'strlen'
      )
    );

    if ( pera_contains_blocked_keywords( $spam_text ) ) {
      pera_citizenship_log_blocked_attempt( 'keyword_spam' );
      pera_forms_blocked_submission_exit( 'pera_citizenship_action', 'citizenship' );
    }

    // Anti-spam gate: conservative validation on name/message payloads.
    if ( pera_citizenship_has_url_like_content( $name ) || pera_citizenship_is_obvious_spam_payload( $name, wp_strip_all_tags( $message ) ) ) {
      pera_citizenship_log_blocked_attempt( 'spam_content' );
      pera_citizenship_failed_redirect( 'spam_content' );
    }

    // Anti-spam gate: form-level rate limit by IP + user agent.
    if ( pera_citizenship_is_rate_limited() ) {
      pera_citizenship_log_blocked_attempt( 'throttled' );
      pera_citizenship_failed_redirect( 'throttled' );
    }

    // Anti-spam gate: Turnstile token must validate server-side.
    $turnstile_token = isset( $_POST['cf-turnstile-response'] ) ? wp_unslash( $_POST['cf-turnstile-response'] ) : '';
    $turnstile_check = pera_citizenship_turnstile_check( $turnstile_token );
    if ( $turnstile_check !== 'ok' ) {
      pera_citizenship_log_blocked_attempt( $turnstile_check );
      pera_citizenship_failed_redirect( $turnstile_check );
    }

    $contact_methods = array();
    if ( ! empty( $_POST['contact_method'] ) && is_array( $_POST['contact_method'] ) ) {
      $contact_methods = array_map( 'sanitize_text_field', wp_unslash( $_POST['contact_method'] ) );
    }

    $to      = 'info@peraproperty.com';
    $subject = 'New Citizenship Enquiry from ' . $name;

    $body  = "New citizenship enquiry submitted:\n\n";
    $body .= "Name: {$name}\n";
    $body .= "Phone: {$phone}\n";
    $body .= "Email: {$email}\n\n";

    $body .= "Preferred contact method(s): " . ( ! empty( $contact_methods ) ? implode( ', ', $contact_methods ) : 'Not specified' ) . "\n";
    $body .= "Type of enquiry: {$enquiry_type}\n";
    $body .= "Family members: {$family}\n\n";
    $body .= "Questions / Comments:\n{$message}\n";

    $headers = array();
    if ( is_email( $email ) ) {
      $headers[] = 'Reply-To: ' . $name . ' <' . $email . '>';
    }

    $sent = pera_enquiry_send_logged_mail(
      'pera_citizenship_action',
      'citizenship',
      $to,
      $subject,
      $body,
      $headers,
      array(
        'handler'   => __FUNCTION__,
        'turnstile' => $turnstile_check,
      )
    );

    if ( $sent && is_email( $email ) ) {
      $first_name = pera_enquiry_autoreply_first_name( $name );
      $greeting   = $first_name ? 'Hello ' . $first_name . ',' : 'Hello,';

      $auto_lines = array(
        $greeting,
        "We've received your enquiry and recorded the details below.",
        'Name: ' . ( $name ?: 'Not provided' ),
        'Enquiry type: ' . ( $enquiry_type ?: 'Not specified' ),
        'Preferred contact methods: ' . ( ! empty( $contact_methods ) ? implode( ', ', $contact_methods ) : 'Not specified' ),
        'Family members: ' . ( $family ?: 'Not specified' ),
        "If any of these details are incorrect, reply to this email and we'll update them.",
        'A consultant will review and contact you via your preferred method.',
        'If you need to add details, reply to this email.',
        'Pera Property',
        'info@peraproperty.com',
      );

      $auto_subject = 'We received your citizenship enquiry';
      pera_send_enquiry_autoreply( 'citizenship', $email, $auto_subject, $auto_lines );
    }

    $status   = $sent ? 'ok' : 'mail-failed';
    $redirect = pera_citizenship_redirect_url( $status );

    pera_forms_debug_log( 'redirect', array( 'form_key' => 'pera_citizenship_action', 'handler' => __FUNCTION__, 'redirect' => $redirect ) );
    wp_safe_redirect( $redirect );
    exit;
  }

  // If neither branch, do nothing.
}

/**
 * Gateway on init: decide whether to call the handler at all.
 * Keeps the original behaviour but now supports both forms.
 */
function pera_maybe_handle_citizenship_enquiry() {

  if ( $_SERVER['REQUEST_METHOD'] !== 'POST' ) {
    return;
  }

  if ( isset( $_POST['sr_action'] ) || isset( $_POST['pera_citizenship_action'] ) || isset( $_POST['fav_enquiry_action'] ) ) {
    pera_handle_citizenship_enquiry();
  }
}
add_action( 'init', 'pera_maybe_handle_citizenship_enquiry' );

function pera_ajax_get_enquiry_nonces() {
  $ip = '';
  if ( ! empty( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) {
    $parts = explode( ',', sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) );
    $ip    = trim( $parts[0] );
  } elseif ( ! empty( $_SERVER['REMOTE_ADDR'] ) ) {
    $ip = sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) );
  }

  $rate_key = 'pera_enquiry_nonce_refresh_' . md5( $ip );
  if ( get_transient( $rate_key ) ) {
    pera_forms_debug_log( 'nonce_refresh_rate_limited', array( 'form_key' => 'public_enquiry_nonce_refresh', 'handler' => __FUNCTION__ ) );
    wp_send_json_error( array( 'message' => 'Too many requests.' ), 429 );
  }

  set_transient( $rate_key, 1, 30 );

  $payload = array(
    'sr_nonce'               => wp_create_nonce( 'pera_seller_landlord_enquiry' ),
    'fav_nonce'              => wp_create_nonce( 'pera_favourites_enquiry' ),
    'pera_citizenship_nonce' => wp_create_nonce( 'pera_citizenship_enquiry' ),
    'generated_at'           => time(),
  );

  pera_forms_debug_log( 'nonce_refresh', array( 'form_key' => 'public_enquiry_nonce_refresh', 'handler' => __FUNCTION__, 'nonce_status' => 'refresh' ) );
  wp_send_json_success( $payload );
}
add_action( 'wp_ajax_pera_get_enquiry_nonces', 'pera_ajax_get_enquiry_nonces' );
add_action( 'wp_ajax_nopriv_pera_get_enquiry_nonces', 'pera_ajax_get_enquiry_nonces' );
