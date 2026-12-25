<?php
/**
 * Access control helpers for employee/admin equivalents.
 */

if ( ! defined( 'ABSPATH' ) ) {
  exit;
}

if ( ! function_exists( 'pera_is_employee' ) ) {
  /**
   * Check whether a user has the Employee role.
   */
  function pera_is_employee( int $user_id = 0 ): bool {
    $user = $user_id > 0 ? get_user_by( 'id', $user_id ) : wp_get_current_user();

    if ( ! $user || ! $user->exists() ) {
      return false;
    }

    return in_array( 'employee', (array) $user->roles, true );
  }
}

if ( ! function_exists( 'pera_is_frontend_admin_equivalent' ) ) {
  /**
   * Check whether a user should see admin-equivalent front-end content.
   */
  function pera_is_frontend_admin_equivalent( int $user_id = 0 ): bool {
    $user = $user_id > 0 ? get_user_by( 'id', $user_id ) : wp_get_current_user();

    if ( ! $user || ! $user->exists() ) {
      return false;
    }

    $roles = (array) $user->roles;

    return in_array( 'administrator', $roles, true ) || in_array( 'employee', $roles, true );
  }
}

if ( ! function_exists( 'pera_is_crm_frontend_request_path' ) ) {
  function pera_is_crm_frontend_request_path(): bool {
    if ( is_admin() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
      return false;
    }

    $request_uri = isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( (string) $_SERVER['REQUEST_URI'] ) : '';
    $request_path = wp_parse_url( $request_uri, PHP_URL_PATH );
    $request_path = is_string( $request_path ) ? $request_path : '';

    $request_path = strtolower( $request_path );

    return $request_path === '/crm' || strpos( trailingslashit( $request_path ), '/crm/' ) === 0;
  }
}

if ( ! function_exists( 'pera_is_crm_frontend_request' ) ) {
  /**
   * Detect front-end CRM requests without affecting wp-admin, AJAX, or REST.
   */
  function pera_is_crm_frontend_request(): bool {
    if ( is_admin() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
      return false;
    }

    if ( function_exists( 'pera_is_crm_route' ) && pera_is_crm_route() ) {
      return true;
    }

    return pera_is_crm_frontend_request_path();
  }
}

if ( ! function_exists( 'pera_current_user_can_access_wp_admin' ) ) {
  /**
   * Capability gate for real wp-admin access.
   */
  function pera_current_user_can_access_wp_admin( int $user_id = 0 ): bool {
    $id = $user_id > 0 ? $user_id : get_current_user_id();
    return user_can( $id, 'manage_options' ) || user_can( $id, 'pera_identity_editorial_admin' );
  }
}

if ( ! function_exists( 'pera_should_show_admin_bar' ) ) {
  /**
   * Show admin bar in wp-admin, and on front-end for administrators/employees.
   */
  function pera_should_show_admin_bar(): bool {
    if ( is_admin() ) {
      return true;
    }

    if ( pera_is_crm_frontend_request() ) {
      return false;
    }

    if ( ! is_user_logged_in() ) {
      return false;
    }

    return pera_is_frontend_admin_equivalent();
  }
}

add_filter( 'show_admin_bar', function ( bool $show ): bool {
  if ( is_admin() ) {
    return $show;
  }

  if ( pera_is_crm_frontend_request() ) {
    return false;
  }

  return pera_should_show_admin_bar();
}, PHP_INT_MAX );
