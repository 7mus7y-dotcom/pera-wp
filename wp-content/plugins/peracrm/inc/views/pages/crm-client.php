<?php
/**
 * Front-end CRM client view.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$client_id = function_exists( 'pera_crm_client_view_get_client_id' ) ? pera_crm_client_view_get_client_id() : (int) get_query_var( 'pera_crm_client_id', 0 );
$access    = function_exists( 'pera_crm_client_view_access_state' ) ? pera_crm_client_view_access_state( $client_id ) : array( 'allowed' => false, 'message' => __( 'Access denied.', 'peracrm' ) );
$data      = ! empty( $access['allowed'] ) && function_exists( 'pera_crm_client_view_load_data' ) ? pera_crm_client_view_load_data( $client_id, $timeline_filter_override ?? null ) : array();

$hidden_panels = !empty($access['allowed']) ? peracrm_client_panels_hidden($client_id) : [];

$client = $data['client'] ?? null;
if ( ! ( $client instanceof WP_Post ) ) {
	$access = array(
		'allowed' => false,
		'message' => __( 'Client not found.', 'peracrm' ),
	);
}

$profile         = is_array( $data['profile'] ?? null ) ? $data['profile'] : array();
$party           = is_array( $data['party'] ?? null ) ? $data['party'] : array();
$health          = is_array( $data['health'] ?? null ) ? $data['health'] : array();
$assigned_id     = (int) ( $data['assigned_id'] ?? 0 );
$assigned_user   = $data['assigned_user'] ?? null;
$linked_user     = $data['linked_user'] ?? null;
$notes           = is_array( $data['notes'] ?? null ) ? $data['notes'] : array();
$reminders       = is_array( $data['reminders'] ?? null ) ? $data['reminders'] : array();
$deals           = is_array( $data['deals'] ?? null ) ? $data['deals'] : array();
$property_groups = is_array( $data['property_groups'] ?? null ) ? $data['property_groups'] : array();
$enquiry_submissions = is_array( $data['enquiry_submissions'] ?? null ) ? $data['enquiry_submissions'] : array();
$timeline_items  = is_array( $data['timeline'] ?? null ) ? $data['timeline'] : array();
$timeline_filter = sanitize_key( (string) ( $data['timeline_filter'] ?? 'all' ) );

$portfolio_link_state = function_exists( 'pera_crm_client_view_with_target_blog' ) ? (array) pera_crm_client_view_with_target_blog(
	static function () use ( $client_id ): array {
		$url        = esc_url_raw( (string) get_post_meta( $client_id, '_peracrm_portfolio_url', true ) );
		$token      = sanitize_text_field( (string) get_post_meta( $client_id, '_peracrm_portfolio_token', true ) );
		$post_id    = (int) get_post_meta( $client_id, '_peracrm_portfolio_post_id', true );
		$expires_at = (int) get_post_meta( $client_id, '_peracrm_portfolio_expires_at', true );
		$revoked    = false;

		if ( $post_id > 0 ) {
			$revoked = (int) get_post_meta( $post_id, '_portfolio_revoked', true ) === 1;
		}

		return array(
			'url'        => $url,
			'token'      => $token,
			'post_id'    => $post_id,
			'expires_at' => $expires_at,
			'revoked'    => $revoked,
		);
	}
) : array();

$portfolio_saved_url         = (string) ( $portfolio_link_state['url'] ?? '' );
$portfolio_saved_post_id     = (int) ( $portfolio_link_state['post_id'] ?? 0 );
$portfolio_saved_expires_at  = (int) ( $portfolio_link_state['expires_at'] ?? 0 );
$portfolio_saved_is_revoked  = ! empty( $portfolio_link_state['revoked'] );
$portfolio_saved_is_active   = '' !== $portfolio_saved_url && $portfolio_saved_expires_at > time() && ! $portfolio_saved_is_revoked;
$portfolio_saved_expires_txt = $portfolio_saved_expires_at > 0
	? wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $portfolio_saved_expires_at )
	: '';


$theme_portfolio_preview = function_exists( 'pera_crm_client_view_get_theme_portfolio_preview' )
	? (array) pera_crm_client_view_get_theme_portfolio_preview( $client_id )
	: array();
$theme_portfolio_properties = is_array( $theme_portfolio_preview['properties'] ?? null ) ? $theme_portfolio_preview['properties'] : array();
$theme_portfolio_offers     = is_array( $theme_portfolio_preview['offers'] ?? null ) ? $theme_portfolio_preview['offers'] : array();
$theme_portfolio_state      = function_exists( 'pera_crm_client_view_theme_portfolio_url_state' )
	? (array) pera_crm_client_view_theme_portfolio_url_state( $client_id )
	: array();
$theme_portfolio_url        = (string) ( $theme_portfolio_state['url'] ?? '' );
$theme_portfolio_url_display = preg_replace( '#^www\.#i', '', preg_replace( '#^https?://#i', '', $theme_portfolio_url ) );
$theme_portfolio_url_display = is_string( $theme_portfolio_url_display ) ? $theme_portfolio_url_display : '';
$theme_portfolio_updated_at = (int) ( $theme_portfolio_state['updated_at'] ?? 0 );
$theme_portfolio_updated    = $theme_portfolio_updated_at > 0
	? wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $theme_portfolio_updated_at )
	: '';
$format_price_or_dash       = static function ( $value ): string {
	$raw = is_scalar( $value ) ? trim( (string) $value ) : '';
	if ( '' === $raw ) {
		return '—';
	}

	if ( function_exists( 'pera_latest_offers_format_price' ) ) {
		return (string) pera_latest_offers_format_price( $raw );
	}

	return '$' . ltrim( $raw, '$' );
};

$open_reminders    = (int) ( $data['open_reminders'] ?? 0 );
$overdue_reminders = (int) ( $data['overdue_reminders'] ?? 0 );
$property_total    = (int) ( $data['property_total'] ?? 0 );
$deals_count       = count( $deals );
$last_activity     = (string) ( $data['last_activity'] ?? '—' );

$health_label = isset( $health['label'] ) ? (string) $health['label'] : __( 'None', 'peracrm' );
$engagement_options = function_exists( 'peracrm_party_engagement_options' ) ? (array) peracrm_party_engagement_options() : array();
$engagement_key     = sanitize_key( (string) ( $party['engagement_state'] ?? '' ) );
$status_label       = isset( $engagement_options[ $engagement_key ] )
    ? (string) $engagement_options[ $engagement_key ]
    : ( isset( $profile['status'] ) && '' !== (string) $profile['status'] ? ucfirst( str_replace( '_', ' ', (string) $profile['status'] ) ) : __( '—', 'peracrm' ) );
$advisor_label = $assigned_user instanceof WP_User ? (string) $assigned_user->display_name : __( 'Unassigned', 'peracrm' );
$link_label    = $linked_user instanceof WP_User ? sprintf( __( 'Linked (%s)', 'peracrm' ), (string) $linked_user->user_login ) : __( 'Not linked', 'peracrm' );

$client_type_value = sanitize_key( (string) ( ( $profile['client_type'] ?? '' ) ?: get_post_meta( $client_id, 'peracrm_client_type', true ) ) );
$is_agent = 'agent' === $client_type_value;
$role_types = is_array( $profile['role_types'] ?? null ) && $profile['role_types'] ? $profile['role_types'] : array( $client_type_value ?: 'buyer' );
$role_labels = peracrm_party_role_labels( $role_types );
$buyer_types = array_values( array_intersect( $role_types, array( 'buyer', 'citizenship', 'investor', 'lifestyle' ) ) );
$buyer_type = $buyer_types[0] ?? 'buyer';
$show_buyer_requirements = ! empty( $buyer_types );
$primary_role = peracrm_party_role_for_type( $client_type_value );
$party_stages       = function_exists( 'peracrm_party_stage_options' ) ? (array) peracrm_party_stage_options( $client_type_value ) : array();
$lead_pipeline_stage_key   = isset( $party['lead_pipeline_stage'] ) ? sanitize_key( (string) $party['lead_pipeline_stage'] ) : '';
$stage_field = $is_agent ? 'partnership_stage' : 'lead_pipeline_stage';
$status_stage_options = $is_agent ? peracrm_agent_partnership_stage_options() : $party_stages;
$status_stage = $is_agent ? peracrm_agent_partnership_stage_get( $client_id, $lead_pipeline_stage_key ) : $lead_pipeline_stage_key;
$status_stage_label = $status_stage_options[ $status_stage ] ?? '';
if ( '' === $status_stage_label ) {
	$status_stage_label = $is_agent ? __( 'Stage needs review', 'peracrm' ) : ( $status_stage === '' ? '—' : ucwords( str_replace( '_', ' ', $status_stage ) ) );
}
$disposition_opts   = function_exists( 'peracrm_party_disposition_options' ) ? (array) peracrm_party_disposition_options() : array();
$deal_stage_options = function_exists( 'peracrm_deal_stage_options' ) ? (array) peracrm_deal_stage_options() : array();
$source_pills       = function_exists( 'pera_crm_client_view_source_pills' ) ? (array) pera_crm_client_view_source_pills( $client_id, $data['activity'] ?? array() ) : array();

$can_manage_assignments = function_exists( 'peracrm_admin_user_can_reassign' ) && peracrm_admin_user_can_reassign();
$can_delete_client      = false;
$delete_cap_check       = static function () use ( $client_id ) {
	if ( $client_id <= 0 ) {
		return false;
	}

	return current_user_can( 'delete_post', $client_id );
};

if ( function_exists( 'peracrm_with_target_blog' ) ) {
	$can_delete_client = (bool) peracrm_with_target_blog( $delete_cap_check );
} else {
	$can_delete_client = (bool) $delete_cap_check();
}

if ( function_exists( 'peracrm_admin_user_can_reassign' ) ) {
	$can_delete_client = $can_delete_client && ( peracrm_admin_user_can_reassign() || current_user_can( 'manage_options' ) );
}

$can_set_dormant        = $can_manage_assignments;
$danger_trigger_label = $can_delete_client ? __( 'Delete client', 'peracrm' ) : __( 'Open danger actions', 'peracrm' );
$danger_dialog_title  = $can_delete_client ? __( 'Delete client', 'peracrm' ) : __( 'Client state actions', 'peracrm' );
$danger_dialog_copy   = $can_delete_client
	? __( 'Are you sure you want to delete this client? This cannot be undone. You can alternatively make it dormant.', 'peracrm' )
	: __( 'Delete is not available for your account. You can still set this client to dormant from this dialog.', 'peracrm' );

$frontend_url = function_exists( 'pera_crm_client_view_url' ) ? pera_crm_client_view_url( $client_id ) : home_url( '/crm/client/' . $client_id . '/' );
$clients_url  = home_url( '/crm/clients/' );
$leads_url    = home_url( '/crm/leads/' );
$notice_key   = isset( $_GET['peracrm_notice'] ) ? sanitize_key( wp_unslash( (string) $_GET['peracrm_notice'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
$notice_data  = function_exists( 'pera_crm_client_view_notice_message' ) ? pera_crm_client_view_notice_message( $notice_key ) : array( '', '' );

$derived_type      = sanitize_key( (string) ( $data['derived_type'] ?? 'lead' ) );
$derived_type      = in_array( $derived_type, array( 'lead', 'client' ), true ) ? $derived_type : 'lead';
$derived_type_label = 'client' === $derived_type ? __( 'Client', 'peracrm' ) : __( 'Lead', 'peracrm' );
$delete_redirect_url = 'lead' === $derived_type ? $leads_url : $clients_url;
$client_type_options = is_array( $data['client_type_options'] ?? null ) ? $data['client_type_options'] : array( 'citizenship' => 'Citizenship', 'investor' => 'Investor', 'lifestyle' => 'Lifestyle', 'seller' => 'Seller', 'landlord' => 'Landlord', 'agent' => 'Agent' );
$source_value = sanitize_key( (string) get_post_meta( $client_id, 'crm_source', true ) );
$source_options = function_exists( 'peracrm_source_options' ) ? (array) peracrm_source_options() : array(
	'meta_ads'     => __( 'Meta Ads', 'peracrm' ),
	'instagram_dm' => __( 'Instagram', 'peracrm' ),
	'whatsapp_dm'  => __( 'WhatsApp', 'peracrm' ),
	'email'        => __( 'Email', 'peracrm' ),
	'website'      => __( 'Website', 'peracrm' ),
	'referral'     => __( 'Referral', 'peracrm' ),
	'other'        => __( 'Other', 'peracrm' ),
);
if ( '' !== $source_value && ! isset( $source_options[ $source_value ] ) ) {
	$source_options = array( $source_value => function_exists( 'peracrm_source_label' ) ? peracrm_source_label( $source_value ) : ucwords( str_replace( '_', ' ', $source_value ) ) ) + $source_options;
}
$preferred_contact_options = function_exists( 'peracrm_preferred_contact_options' ) ? (array) peracrm_preferred_contact_options() : array( 'call' => 'Call', 'whatsapp' => 'WhatsApp', 'email' => 'Email' );
$preferred_contact_values  = function_exists( 'peracrm_normalize_preferred_contact' ) ? (array) peracrm_normalize_preferred_contact( $profile['preferred_contact'] ?? '', 'array' ) : array();

$profile_phone_value = isset( $profile['phone'] ) ? trim( (string) $profile['phone'] ) : '';
$available_phone_countries = function_exists( 'peracrm_phone_dial_code_options' )
  ? (array) peracrm_phone_dial_code_options()
  : array(
      array( 'iso' => 'TR', 'dial_code' => '+90', 'label' => 'Turkey +90', 'search_tokens' => 'Turkey TR +90' ),
      array( 'iso' => 'GB', 'dial_code' => '+44', 'label' => 'United Kingdom +44', 'search_tokens' => 'United Kingdom UK GB +44' ),
      array( 'iso' => 'AE', 'dial_code' => '+971', 'label' => 'United Arab Emirates +971', 'search_tokens' => 'United Arab Emirates UAE AE +971' ),
      array( 'iso' => 'US', 'dial_code' => '+1', 'label' => 'United States +1', 'search_tokens' => 'United States USA US +1' ),
    );

$phone_country_lookup = array();
foreach ( $available_phone_countries as $country_row ) {
  if ( ! is_array( $country_row ) ) {
    continue;
  }

  $dial_code = isset( $country_row['dial_code'] ) ? (string) $country_row['dial_code'] : '';
  if ( '' === $dial_code ) {
    continue;
  }

  $phone_country_lookup[ $dial_code ] = true;
}

$crm_phone_country_value  = '+90';
$crm_phone_national_value = '';
$profile_phone_trimmed = ltrim( $profile_phone_value );
if ( '' !== $profile_phone_trimmed && '+' === substr( $profile_phone_trimmed, 0, 1 ) ) {
  $digits = preg_replace( '/\D+/', '', $profile_phone_trimmed );
  $sorted_codes = function_exists( 'peracrm_phone_country_dial_codes' ) ? (array) peracrm_phone_country_dial_codes() : array_keys( $phone_country_lookup );
  usort(
    $sorted_codes,
    static function ( $left, $right ) {
      return strlen( (string) $right ) <=> strlen( (string) $left );
    }
  );

  foreach ( $sorted_codes as $country_code ) {
    $country_digits = preg_replace( '/\D+/', '', (string) $country_code );
    if ( '' === $country_digits ) {
      continue;
    }

    if ( strpos( $digits, $country_digits ) === 0 ) {
      $crm_phone_country_value  = (string) $country_code;
      $crm_phone_national_value = substr( $digits, strlen( $country_digits ) );
      break;
    }
  }
}

if ( '' === $crm_phone_national_value && isset( $_POST['peracrm_phone_national'] ) ) {
  $crm_phone_national_value = sanitize_text_field( wp_unslash( (string) $_POST['peracrm_phone_national'] ) );
}
if ( isset( $_POST['peracrm_phone_country'] ) ) {
  $posted_country = sanitize_text_field( wp_unslash( (string) $_POST['peracrm_phone_country'] ) );
  if ( isset( $phone_country_lookup[ $posted_country ] ) ) {
    $crm_phone_country_value = $posted_country;
  }
}

$call_link = '' !== $profile_phone_value ? 'tel:' . rawurlencode( $profile_phone_value ) : '';
$whatsapp_link = function_exists( 'peracrm_whatsapp_url_from_phone' )
  ? peracrm_whatsapp_url_from_phone( $profile_phone_value )
  : '';
$email_value_raw = isset( $profile['email'] ) ? (string) $profile['email'] : '';
$email_value = '' !== $email_value_raw ? sanitize_email( $email_value_raw ) : '';
if ( '' !== $email_value && ! is_email( $email_value ) ) {
  $email_value = '';
}
$email_link = '' !== $email_value ? 'mailto:' . rawurlencode( $email_value ) : '';

$deal_edit_id   = isset( $_GET['deal_id'] ) ? absint( wp_unslash( (string) $_GET['deal_id'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
$editing_deal   = null;
$deal_form_mode = 'create';
$can_delete_deals = current_user_can( 'manage_options' ) || current_user_can( 'delete_posts' );

$reminder_buckets  = function_exists( 'pera_crm_client_view_bucket_reminders' )
	? (array) pera_crm_client_view_bucket_reminders( $reminders )
	: array();
$today_reminders   = is_array( $reminder_buckets['today'] ?? null ) ? $reminder_buckets['today'] : array();
$overdue_task_rows = is_array( $reminder_buckets['overdue'] ?? null ) ? $reminder_buckets['overdue'] : array();
$upcoming_rows     = is_array( $reminder_buckets['upcoming'] ?? null ) ? $reminder_buckets['upcoming'] : array();
$upcoming_rows     = array_merge( $today_reminders, $upcoming_rows );
usort(
	$upcoming_rows,
	static function ( array $left, array $right ): int {
		return (int) ( $left['due_ts'] ?? 0 ) <=> (int) ( $right['due_ts'] ?? 0 );
	}
);

$active_reminder_rows = array_merge( $overdue_task_rows, $upcoming_rows );
$reminder_actor_id = peracrm_get_actor_user_id();
$can_manage_all_reminders = ! empty( $active_reminder_rows ) && peracrm_with_target_blog(
    static function () use ( $reminder_actor_id ): bool {
        return user_can( $reminder_actor_id, 'manage_options' ) || user_can( $reminder_actor_id, 'peracrm_manage_all_reminders' );
    }
);
$render_reminder_date_editor = static function ( int $reminder_id, array $reminder ) use ( $client_id, $reminder_actor_id, $can_manage_all_reminders ): void {
    if ( ! $can_manage_all_reminders && (int) ( $reminder['advisor_user_id'] ?? 0 ) !== $reminder_actor_id ) {
        return;
    }

    $due_at = (string) $reminder['due_at'];
    ?>
    <details>
      <summary class="btn btn--ghost btn--blue crm-task-edit-trigger"><?php esc_html_e( 'Edit task', 'peracrm' ); ?></summary>
      <form class="crm-form-stack" method="post" action="<?php echo esc_url( home_url( '/wp-admin/admin-post.php' ) ); ?>">
        <?php wp_nonce_field( 'peracrm_update_reminder_due_at_' . $client_id . '_' . $reminder_id, '_wpnonce', false ); ?>
        <input type="hidden" name="action" value="peracrm_update_reminder_due_at" />
        <input type="hidden" name="peracrm_client_id" value="<?php echo esc_attr( (string) $client_id ); ?>" />
        <input type="hidden" name="peracrm_reminder_id" value="<?php echo esc_attr( (string) $reminder_id ); ?>" />
        <label>
          <?php esc_html_e( 'Due date', 'peracrm' ); ?>
          <input type="date" name="peracrm_due_date" value="<?php echo esc_attr( substr( $due_at, 0, 10 ) ); ?>" required />
        </label>
        <label>
          <?php esc_html_e( 'Due time', 'peracrm' ); ?>
          <input type="time" name="peracrm_due_time" value="<?php echo esc_attr( substr( $due_at, 11, 5 ) ); ?>" required />
        </label>
        <label>
          <?php esc_html_e( 'Task type', 'peracrm' ); ?>
          <select name="peracrm_task_type">
            <?php foreach ( peracrm_reminder_type_options() as $task_type_value => $task_type_label ) : ?>
              <option value="<?php echo esc_attr( $task_type_value ); ?>" <?php selected( peracrm_reminder_normalize_type( $reminder['task_type'] ?? '' ), $task_type_value ); ?>><?php echo esc_html( $task_type_label ); ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <button type="submit" class="btn btn--solid btn--blue"><?php esc_html_e( 'Save changes', 'peracrm' ); ?></button>
      </form>
    </details>
    <?php
};
$reminder_assignee_ids = array_values(
	array_unique(
		array_filter(
			array_map(
				static function ( array $row ): int {
					return (int) ( $row['advisor_user_id'] ?? 0 );
				},
				$active_reminder_rows
			)
		)
	)
);
$reminder_assignee_lookup = array();
foreach ( $reminder_assignee_ids as $assignee_id ) {
	$assignee = get_userdata( (int) $assignee_id );
	if ( $assignee instanceof WP_User ) {
		$reminder_assignee_lookup[ (int) $assignee_id ] = $assignee;
	}
}
if ( $deal_edit_id > 0 ) {
	foreach ( $deals as $deal_row ) {
		if ( (int) ( $deal_row['id'] ?? 0 ) === $deal_edit_id ) {
			$editing_deal   = $deal_row;
			$deal_form_mode = 'update';
			break;
		}
	}
}

peracrm_frontend_render_shell_header();
?>

<main id="primary" class="site-main crm-page crm-page--client-view">
  <?php
  $header_args = array(
	  'title' => __( 'Client View', 'peracrm' ),
	  'description' => '',
	  'meta' => '',
	  'date_pill_label' => __( 'Today', 'peracrm' ),
	  'actions' => array(),
	  'active_view' => 'clients',
  );

  if ( function_exists( 'peracrm_frontend_render_partial' ) ) {
	  peracrm_frontend_render_partial( 'crm-header', $header_args );
  }
  ?>

  <section class="content-panel content-panel--overlap-hero">
    <div class="content-panel-box border-dm crm-layout">
	  <div class="crm-layout__main">
	  <?php if ( empty( $access['allowed'] ) ) : ?>
        <article class="crm-panel-surface crm-section crm-client-state-panel crm-client-state-panel--locked">
          <header class="crm-section__header">
            <div class="crm-section__heading-group">
              <span class="crm-chip crm-chip--neutral"><?php echo esc_html__( 'Access denied', 'peracrm' ); ?></span>
              <h2 class="crm-section__title"><?php echo esc_html__( 'Client access is restricted', 'peracrm' ); ?></h2>
            </div>
          </header>
          <div class="crm-section__body">
            <p><?php echo esc_html( (string) ( $access['message'] ?? __( 'You do not have access to this client.', 'peracrm' ) ) ); ?></p>
          </div>
        </article>
	  <?php else : ?>
		<?php if ( ! empty( $notice_data[0] ) && ! empty( $notice_data[1] ) ) : ?>
          <article class="crm-panel-surface crm-section crm-client-notice crm-client-notice--<?php echo esc_attr( (string) $notice_data[0] ); ?>">
            <div class="crm-section__body">
              <p><?php echo esc_html( (string) $notice_data[1] ); ?></p>
            </div>
          </article>
		<?php endif; ?>

        <?php
        $summary_meta_items = array(
          sprintf( __( 'Record type: %s', 'peracrm' ), $derived_type_label ),
          sprintf( __( 'Advisor: %s', 'peracrm' ), $advisor_label ),
          sprintf( __( 'Last activity: %s', 'peracrm' ), $last_activity ),
          $link_label,
        );
        $client_type_summary = implode( ' · ', $role_labels );
        $primary_source_label = ! empty( $source_pills ) ? (string) reset( $source_pills ) : __( 'Not captured', 'peracrm' );
        $next_step_label      = __( 'Add next reminder', 'peracrm' );
        $next_step_tone       = 'crm-chip--neutral';

        if ( ! empty( $overdue_task_rows ) ) {
          $next_step_label = sprintf(
            __( 'Overdue reminder: %s', 'peracrm' ),
            peracrm_reminder_type_short_label( $overdue_task_rows[0]['task_type'] ?? '' )
          );
          $next_step_tone  = 'crm-chip--urgent';
        } elseif ( ! empty( $today_reminders ) ) {
          $next_step_label = sprintf(
            __( 'Due today reminder: %s', 'peracrm' ),
            peracrm_reminder_type_short_label( $today_reminders[0]['task_type'] ?? '' )
          );
          $next_step_tone  = 'crm-chip--status';
        } elseif ( ! empty( $upcoming_rows ) ) {
          $next_step_label = sprintf(
            __( 'Upcoming reminder: %s', 'peracrm' ),
            peracrm_reminder_type_short_label( $upcoming_rows[0]['task_type'] ?? '' )
          );
        }

        $summary_fact_items = array(
          array(
            'label' => __( 'Lifecycle', 'peracrm' ),
            'value' => $status_label,
            'variant' => 'crm-chip--status',
          ),
          array(
            'label' => __( 'Record health', 'peracrm' ),
            'value' => $health_label,
            'variant' => $overdue_reminders > 0 ? 'crm-chip--urgent' : 'crm-chip--neutral',
          ),
          array(
            'label' => __( 'Next step', 'peracrm' ),
            'value' => $next_step_label,
            'variant' => $next_step_tone,
          ),
        );
        $summary_context_items = array(
          array( 'label' => __( 'Business roles', 'peracrm' ), 'value' => $client_type_summary, 'roles' => true ),
          array( 'label' => __( 'Primary source', 'peracrm' ), 'value' => $primary_source_label ),
          array( 'label' => __( 'Contact', 'peracrm' ), 'value' => '' !== $profile_phone_value ? $profile_phone_value : ( '' !== $email_value ? $email_value : __( 'No direct contact saved', 'peracrm' ) ) ),
          array( 'label' => __( 'Linked account', 'peracrm' ), 'value' => $link_label ),
        );
        $summary_stat_items = array(
          array( 'label' => __( 'Open reminders', 'peracrm' ), 'value' => $open_reminders ),
          array( 'label' => __( 'Overdue', 'peracrm' ), 'value' => $overdue_reminders ),
          array( 'label' => __( 'Properties', 'peracrm' ), 'value' => $property_total ),
          array( 'label' => __( 'Deals', 'peracrm' ), 'value' => $deals_count ),
        );
        $client_title_name = get_the_title( $client );
        $portfolio_items   = is_array( $property_groups['portfolio'] ?? null ) ? $property_groups['portfolio'] : array();
        $enquiry_relations = array( 'favourite', 'enquiry' );
        ?>

        <div class="crm-client-toolbar" aria-label="<?php esc_attr_e( 'Client navigation', 'peracrm' ); ?>">
          <a class="btn btn--ghost btn--blue crm-client-toolbar__back" href="<?php echo esc_url( 'lead' === $derived_type ? $leads_url : $clients_url ); ?>"><?php esc_html_e( '← Back to clients', 'peracrm' ); ?></a>
        </div>

        <?php $sticky_meta = implode( ' · ', array_filter( array_merge( array( $derived_type_label, $status_stage_label ), $role_labels ) ) ); ?>
        <div class="crm-client-sticky-anchor">
          <div class="crm-client-sticky-name is-hidden" data-crm-client-sticky-name aria-hidden="true">
            <div class="crm-client-sticky-name__identity">
              <p class="crm-client-sticky-name__title" title="<?php echo esc_attr( $client_title_name ); ?>"><?php echo esc_html( $client_title_name ); ?></p>
              <span class="crm-client-sticky-name__id" aria-label="<?php echo esc_attr( sprintf( __( 'Record ID %d', 'peracrm' ), $client_id ) ); ?>">#<?php echo esc_html( (string) $client_id ); ?></span>
            </div>
            <div class="crm-client-sticky-name__meta" data-crm-sticky-meta title="<?php echo esc_attr( $sticky_meta ); ?>"><?php echo esc_html( $sticky_meta ); ?></div>
          </div>
        </div>

        <section id="crm-client-summary" class="crm-summary-header crm-client-summary" data-crm-panel="crm-client-summary">
          <div class="crm-summary-header__main">
            <div class="crm-summary-header__identity">
              <p class="crm-summary-header__eyebrow"><?php esc_html_e( 'Client summary', 'peracrm' ); ?></p>
              <div class="crm-summary-header__title-row" data-crm-client-name-edit>
                <div class="crm-client-name-edit__display" data-crm-client-name-display>
                  <h2 class="crm-summary-header__title"><?php echo esc_html( $client_title_name ); ?></h2>
                  <span class="crm-chip crm-chip--selected"><?php echo esc_html( $derived_type_label ); ?></span>
                  <span class="crm-chip crm-chip--status" data-crm-summary-status><?php echo esc_html( $status_label ); ?></span>
                  <span class="crm-chip crm-chip--neutral" data-crm-summary-stage><?php echo esc_html( $status_stage_label ); ?></span>
                  <button type="button" class="btn btn--ghost btn--blue crm-client-name-edit__trigger" data-crm-client-name-edit-trigger><?php esc_html_e( 'Edit', 'peracrm' ); ?></button>
                </div>
                <form method="post" action="<?php echo esc_url( home_url( '/wp-admin/admin-post.php' ) ); ?>" class="crm-client-name-edit__form" data-crm-client-name-edit-form hidden>
                  <?php wp_nonce_field( 'peracrm_save_client_profile', 'peracrm_save_client_profile_nonce' ); ?>
                  <input type="hidden" name="action" value="peracrm_save_client_profile" />
                  <input type="hidden" name="peracrm_client_id" value="<?php echo esc_attr( (string) $client_id ); ?>" />
                  <input type="hidden" name="peracrm_redirect" value="<?php echo esc_url( $frontend_url ); ?>" />
                  <input type="hidden" name="form_context" value="profile" />
                  <label class="screen-reader-text" for="peracrm-client-name-<?php echo esc_attr( (string) $client_id ); ?>"><?php esc_html_e( 'Client name', 'peracrm' ); ?></label>
                  <input id="peracrm-client-name-<?php echo esc_attr( (string) $client_id ); ?>" class="crm-client-name-edit__input" type="text" name="peracrm_client_name" value="<?php echo esc_attr( $client_title_name ); ?>" required />
                  <button type="submit" class="btn btn--solid btn--blue"><?php esc_html_e( 'Save', 'peracrm' ); ?></button>
                  <button type="button" class="btn btn--ghost btn--blue" data-crm-client-name-edit-cancel><?php esc_html_e( 'Cancel', 'peracrm' ); ?></button>
                </form>
              </div>
              <div class="crm-summary-header__meta">
                <?php foreach ( $summary_meta_items as $summary_meta_item ) : ?>
                  <span><?php echo esc_html( (string) $summary_meta_item ); ?></span>
                <?php endforeach; ?>
              </div>
              <div class="crm-summary-header__facts">
                <?php foreach ( $summary_fact_items as $summary_fact_item ) : ?>
                <div class="crm-summary-header__fact">
                  <span class="crm-summary-header__fact-label"><?php echo esc_html( (string) $summary_fact_item['label'] ); ?></span>
                  <span class="crm-chip <?php echo esc_attr( (string) $summary_fact_item['variant'] ); ?>"><?php echo esc_html( (string) $summary_fact_item['value'] ); ?></span>
                </div>
                <?php endforeach; ?>
              </div>
            </div>
            <div class="crm-summary-header__aside">
              <dl class="crm-summary-header__context-list">
                <?php foreach ( $summary_context_items as $summary_context_item ) : ?>
                <div class="crm-summary-header__context-item">
                  <dt><?php echo esc_html( (string) $summary_context_item['label'] ); ?></dt>
                  <dd<?php if ( ! empty( $summary_context_item['roles'] ) ) { echo ' data-crm-summary-roles'; } ?>><?php echo esc_html( (string) $summary_context_item['value'] ); ?></dd>
                </div>
                <?php endforeach; ?>
              </dl>
              <div class="crm-summary-header__actions-panel">
                <div class="crm-summary-header__actions crm-summary-header__actions--workflow">
                  <a class="btn btn--solid btn--blue" href="#crm-add-reminder"><?php esc_html_e( 'Add reminder', 'peracrm' ); ?></a>
                  <button type="button" class="btn btn--ghost btn--blue" data-appointment-new="<?php echo (int)$client_id; ?>"><?php esc_html_e('New appointment','peracrm'); ?></button>
                  <a class="btn btn--ghost btn--blue" href="#peracrm_note_body_frontend"><?php esc_html_e( 'Add note', 'peracrm' ); ?></a>
                </div>
                <div class="crm-summary-header__actions crm-summary-header__actions--contact">
                  <?php if ( '' !== $call_link ) : ?><a class="btn btn--ghost btn--blue" href="<?php echo esc_url( $call_link ); ?>"><?php esc_html_e( 'Call', 'peracrm' ); ?></a><?php endif; ?>
                  <?php if ( '' !== $whatsapp_link ) : ?><a class="btn btn--ghost btn--green" href="<?php echo esc_url( $whatsapp_link ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'WhatsApp', 'peracrm' ); ?></a><?php endif; ?>
                  <?php if ( '' !== $email_link ) : ?><a class="btn btn--ghost btn--blue" href="<?php echo esc_url( $email_link ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Email', 'peracrm' ); ?></a><?php endif; ?>
                </div>
              </div>
            </div>
          </div>
          <div class="crm-client-kpis crm-summary-header__kpis">
            <?php foreach ( $summary_stat_items as $summary_stat_item ) : ?>
            <article class="crm-client-kpi-card">
              <span class="crm-client-kpi-card__label"><?php echo esc_html( (string) $summary_stat_item['label'] ); ?></span>
              <strong><?php echo esc_html( (string) $summary_stat_item['value'] ); ?></strong>
            </article>
            <?php endforeach; ?>
          </div>
        </section>

        <div class="crm-client-detail-layout">
          <div class="crm-client-detail-layout__column crm-client-detail-layout__column--primary">

            <article class="crm-panel-surface crm-section crm-client-profile-panel" data-crm-panel="profile">
              <header class="crm-section__header">
                <div class="crm-section__heading-group">
                  <h3 class="crm-section__title"><?php esc_html_e( 'Profile and key facts', 'peracrm' ); ?></h3>
                  <p class="crm-section__description"><?php echo esc_html( $show_buyer_requirements ? __( 'Manage contact details and buyer requirements. Lead status is managed in the CRM status panel.', 'peracrm' ) : __( 'Manage contact details. Client type and lifecycle are managed in the CRM status panel.', 'peracrm' ) ); ?></p>
                </div>
              </header>
              <div class="crm-section__body crm-client-profile-stack">
                <div class="crm-client-profile-grid">
                  <form method="post" action="<?php echo esc_url( home_url( '/wp-admin/admin-post.php' ) ); ?>" class="crm-form-stack" data-crm-ajax-form="profile">
                    <?php wp_nonce_field( 'peracrm_save_client_profile', 'peracrm_save_client_profile_nonce' ); ?>
                    <input type="hidden" name="action" value="peracrm_save_client_profile" />
                    <input type="hidden" name="peracrm_client_id" value="<?php echo esc_attr( (string) $client_id ); ?>" />
                    <input type="hidden" name="peracrm_redirect" value="<?php echo esc_url( $frontend_url ); ?>" />
                    <input type="hidden" name="form_context" value="profile" />
                    <div class="crm-profile-grid crm-form-grid crm-form-grid--profile">

                      <div class="crm-field crm-field--half">
                        <label><?php esc_html_e( 'Source', 'peracrm' ); ?></label>
                        <select name="peracrm_source" id="peracrm-source">
                          <option value=""><?php esc_html_e( 'Not captured', 'peracrm' ); ?></option>
                          <?php foreach ( $source_options as $source_key => $source_text ) : ?>
                            <option value="<?php echo esc_attr( (string) $source_key ); ?>" <?php selected( $source_value, (string) $source_key ); ?>><?php echo esc_html( (string) $source_text ); ?></option>
                          <?php endforeach; ?>
                        </select>
                      </div>
                      <div class="crm-field crm-field--half">
                        <label for="peracrm-profile-email"><?php esc_html_e( 'Email', 'peracrm' ); ?></label>
                        <input id="peracrm-profile-email" type="email" name="peracrm_email" value="<?php echo esc_attr( (string) ( $profile['email'] ?? '' ) ); ?>" />
                        <?php
                        $saved_client_email = sanitize_email( (string) ( $profile['email'] ?? '' ) );
                        if ( is_email( $saved_client_email ) ) :
                          $gmail_query = '{from:' . $saved_client_email . ' to:' . $saved_client_email . '}';
                          $gmail_url   = 'https://mail.google.com/mail/u/0/#search/' . rawurlencode( $gmail_query );
                          $gmail_compose_url = 'https://mail.google.com/mail/?view=cm&fs=1&tf=1&to=' . rawurlencode( $saved_client_email );
                          $compose_is_mobile = wp_is_mobile();
                          if ( $compose_is_mobile ) {
                            $gmail_compose_url = 'mailto:' . $saved_client_email;
                          }
                        ?>
                        <div class="crm-client-email-actions">
                          <a class="pill pill--outline" href="<?php echo esc_url( $gmail_url ); ?>" target="_blank" rel="noopener noreferrer" aria-label="<?php echo esc_attr( sprintf( __( 'Find emails to or from %s in Gmail', 'peracrm' ), $saved_client_email ) ); ?>"><?php esc_html_e( 'View', 'peracrm' ); ?></a>
                          <a class="pill pill--outline" href="<?php echo esc_url( $gmail_compose_url ); ?>"<?php if ( ! $compose_is_mobile ) : ?> target="_blank" rel="noopener noreferrer"<?php endif; ?> aria-label="<?php echo esc_attr( $compose_is_mobile ? __( 'Compose email', 'peracrm' ) : __( 'Compose in Gmail', 'peracrm' ) ); ?>"><?php esc_html_e( 'Compose', 'peracrm' ); ?></a>
                        </div>
                        <?php endif; ?>
                      </div>
                      <div class="crm-phone-field crm-field crm-field--inline">
                        <label class="crm-field__label"><?php esc_html_e( 'Mobile / WhatsApp', 'peracrm' ); ?></label>
                        <div class="crm-phone-row">
                          <select name="peracrm_phone_country" class="crm-phone-country" aria-label="Country code" data-phone-country-select="1">
                            <?php foreach ( $available_phone_countries as $country_row ) :
                              $country_value = isset( $country_row['dial_code'] ) ? (string) $country_row['dial_code'] : '';
                              $country_label = isset( $country_row['label'] ) ? (string) $country_row['label'] : $country_value;
                              $country_iso   = isset( $country_row['iso'] ) ? (string) $country_row['iso'] : '';
                              $country_tokens = isset( $country_row['search_tokens'] ) ? (string) $country_row['search_tokens'] : '';
                              if ( '' === $country_value ) {
                                continue;
                              }
                            ?>
                              <option value="<?php echo esc_attr( $country_value ); ?>" data-country-iso="<?php echo esc_attr( $country_iso ); ?>" data-country-search="<?php echo esc_attr( $country_tokens ); ?>" <?php selected( $crm_phone_country_value, $country_value ); ?>><?php echo esc_html( $country_label ); ?></option>
                            <?php endforeach; ?>
                          </select>
                          <input type="text" name="peracrm_phone_national" value="<?php echo esc_attr( (string) $crm_phone_national_value ); ?>" inputmode="tel" autocomplete="tel-national" placeholder="Phone number" aria-label="Phone number" />
                          <?php if ( '' !== $whatsapp_link ) : ?>
                          <a class="crm-phone-wa-shortcut btn btn--ghost btn--green"
                             href="<?php echo esc_url( $whatsapp_link ); ?>"
                             target="_blank" rel="noopener noreferrer"
                             aria-label="<?php echo esc_attr__( 'WhatsApp saved phone number', 'peracrm' ); ?>"
                             title="<?php echo esc_attr__( 'WhatsApp saved phone number', 'peracrm' ); ?>">
                            <svg class="icon" width="20" height="20" aria-hidden="true" focusable="false"><use href="<?php echo esc_url( '#icon-whatsapp' ); ?>"></use></svg>
                          </a>
                          <?php endif; ?>
                        </div>
                        <input type="hidden" name="peracrm_phone" value="<?php echo esc_attr( $profile_phone_value ); ?>" />
                      </div>
                      
                      <fieldset class="crm-checkbox-group crm-checkbox-group--preferred-contact crm-field crm-field--inline">
                        <legend><?php esc_html_e( 'Preferred contact', 'peracrm' ); ?></legend>
                        <div class="crm-checkbox-group__options crm-checkbox-group__options--preferred-contact">
                          <?php foreach ( $preferred_contact_options as $contact_key => $contact_label ) : ?>
                          <label class="crm-checkbox-option crm-checkbox-option--preferred-contact crm-chip crm-chip--xs">
                            <input type="checkbox" name="peracrm_preferred_contact[]" value="<?php echo esc_attr( (string) $contact_key ); ?>" <?php checked( in_array( (string) $contact_key, $preferred_contact_values, true ) ); ?> />
                            <span><?php echo esc_html( (string) $contact_label ); ?></span>
                          </label>
                          <?php endforeach; ?>
                        </div>
                      </fieldset>
                    </div>
                    <?php if ( $show_buyer_requirements ) : ?>
                    <fieldset class="crm-checkbox-group crm-checkbox-group--preferred-contact crm-field">
                      <legend><?php esc_html_e( 'Property type', 'peracrm' ); ?></legend>
                      <input type="hidden" name="peracrm_property_types_present" value="1" />
                      <div class="crm-checkbox-group__options crm-checkbox-group__options--preferred-contact">
                        <?php foreach ( array( 'apartment' => __( 'Apartment', 'peracrm' ), 'villa' => __( 'Villa', 'peracrm' ), 'land' => __( 'Land', 'peracrm' ) ) as $property_type_key => $property_type_label ) : ?>
                        <label class="crm-checkbox-option crm-checkbox-option--preferred-contact crm-chip crm-chip--xs">
                          <input type="checkbox" name="peracrm_property_types[]" value="<?php echo esc_attr( $property_type_key ); ?>" <?php checked( in_array( $property_type_key, (array) ( $profile['property_types'] ?? array() ), true ) ); ?> />
                          <span><?php echo esc_html( $property_type_label ); ?></span>
                        </label>
                        <?php endforeach; ?>
                      </div>
                    </fieldset>
                    <?php endif; ?>
                    <div class="crm-keyfacts-grid crm-form-grid crm-form-grid--keyfacts">
                      <?php if ( $show_buyer_requirements ) : ?>
                      <div class="crm-field crm-field--half">
                        <label><?php esc_html_e( 'Budget min', 'peracrm' ); ?></label>
                        <input type="number" min="0" name="peracrm_budget_min_usd" value="<?php echo esc_attr( (string) ( $profile['budget_min_usd'] ?? '' ) ); ?>" />
                      </div>
                      <div class="crm-field crm-field--half">
                        <label><?php esc_html_e( 'Budget max', 'peracrm' ); ?></label>
                        <input type="number" min="0" name="peracrm_budget_max_usd" value="<?php echo esc_attr( (string) ( $profile['budget_max_usd'] ?? '' ) ); ?>" />
                      </div>
                      <div class="crm-field crm-field--inline">
                        <label><?php esc_html_e( 'Bedrooms', 'peracrm' ); ?></label>
                        <input type="number" min="0" step="1" name="peracrm_bedrooms" value="<?php echo esc_attr( (string) ( $profile['bedrooms'] ?? '' ) ); ?>" />
                      </div>
                      <?php endif; ?>
                      <div class="crm-field crm-field--inline crm-field--actions">
                        <button type="submit" class="btn btn--solid btn--blue"><?php esc_html_e( 'Save profile', 'peracrm' ); ?></button>
                      </div>
                    </div>
                  </form>

                </div>
              </div>
            </article>

            <div class="crm-client-profile-sidecards">
              <section class="crm-panel-surface crm-section crm-client-status-panel" data-crm-panel="status">
                <header class="crm-section__header">
                  <div class="crm-section__heading-group">
                    <h3 class="crm-section__title"><?php esc_html_e( 'CRM status', 'peracrm' ); ?></h3>
                  </div>
                </header>
                <div class="crm-section__body">
                <form method="post" action="<?php echo esc_url( home_url( '/wp-admin/admin-post.php' ) ); ?>" class="crm-form-stack crm-status-form" id="crm-status-form" data-crm-ajax-form="status">
                  <?php wp_nonce_field( 'peracrm_save_party_status' ); ?>
                  <input type="hidden" name="action" value="peracrm_save_party_status" />
                  <input type="hidden" name="peracrm_client_id" value="<?php echo esc_attr( (string) $client_id ); ?>" />
                  <input type="hidden" name="peracrm_redirect" value="<?php echo esc_url( $frontend_url ); ?>" />
                  <input type="hidden" name="form_context" value="status" />
                  <div class="crm-status-grid crm-form-grid">
                    <div class="crm-field crm-field--half">
                      <label for="crm-status-stage"><?php echo esc_html( $is_agent ? __( 'Partnership stage', 'peracrm' ) : __( 'Lead pipeline stage', 'peracrm' ) ); ?></label>
                      <select id="crm-status-stage" name="<?php echo esc_attr( $stage_field ); ?>">
                        <?php if ( $is_agent && '' === $status_stage ) : ?>
                          <option value=""><?php esc_html_e( 'Select partnership stage', 'peracrm' ); ?></option>
                        <?php endif; ?>
                        <?php foreach ( $status_stage_options as $value => $label ) : ?>
                          <option value="<?php echo esc_attr( $value ); ?>" <?php selected( $status_stage, $value ); ?>><?php echo esc_html( $label ); ?></option>
                        <?php endforeach; ?>
                      </select>
                    </div>
                    <div class="crm-field crm-field--half"><label><?php esc_html_e( 'Lead status', 'peracrm' ); ?></label><select name="engagement_state"><?php foreach ( $engagement_options as $value => $label ) : ?><option value="<?php echo esc_attr( (string) $value ); ?>" <?php selected( (string) ( $party['engagement_state'] ?? '' ), (string) $value ); ?>><?php echo esc_html( (string) $label ); ?></option><?php endforeach; ?></select></div>
                    <div class="crm-field crm-field--half"><label for="crm-primary-role"><?php esc_html_e( 'Primary role / pipeline', 'peracrm' ); ?></label><select id="crm-primary-role" name="peracrm_client_type"><option value=""><?php esc_html_e( 'Select type', 'peracrm' ); ?></option><?php foreach ( $client_type_options as $type_key => $type_label ) : ?><option value="<?php echo esc_attr( (string) $type_key ); ?>" <?php selected( $client_type_value, (string) $type_key ); ?>><?php echo esc_html( (string) $type_label ); ?></option><?php endforeach; ?></select></div>
                    <div class="crm-field crm-field--half"><label><?php esc_html_e( 'Disposition', 'peracrm' ); ?></label><select name="disposition"><?php foreach ( $disposition_opts as $value => $label ) : ?><option value="<?php echo esc_attr( (string) $value ); ?>" <?php selected( (string) ( $party['disposition'] ?? '' ), (string) $value ); ?>><?php echo esc_html( (string) $label ); ?></option><?php endforeach; ?></select></div>
                  </div>
                </form>
                <div class="crm-status-actions crm-status-actions--inline">
                  <button type="submit" form="crm-status-form" class="btn btn--solid btn--blue"><?php esc_html_e( 'Save status', 'peracrm' ); ?></button>
                  <form method="post" action="<?php echo esc_url( home_url( '/wp-admin/admin-post.php' ) ); ?>" class="crm-inline-form">
                    <?php wp_nonce_field( 'peracrm_convert_to_client', 'peracrm_convert_to_client_nonce' ); ?>
                    <input type="hidden" name="action" value="peracrm_convert_to_client" />
                    <input type="hidden" name="peracrm_client_id" value="<?php echo esc_attr( (string) $client_id ); ?>" />
                    <input type="hidden" name="peracrm_redirect" value="<?php echo esc_url( $frontend_url ); ?>" />
                    <input type="hidden" name="relationship" value="<?php echo esc_attr( 'lead' === $derived_type ? 'client' : 'lead' ); ?>" />
                    <button type="submit" class="btn btn--solid btn--blue"><?php echo esc_html( 'lead' === $derived_type ? __( 'Convert to client', 'peracrm' ) : __( 'Convert to lead', 'peracrm' ) ); ?></button>
                  </form>
                </div>
                <form method="post" action="<?php echo esc_url( home_url( '/wp-admin/admin-post.php' ) ); ?>" class="crm-form-stack crm-party-roles">
                  <?php wp_nonce_field( 'peracrm_save_party_roles_' . $client_id ); ?>
                  <input type="hidden" name="action" value="peracrm_save_party_roles" />
                  <input type="hidden" name="peracrm_client_id" value="<?php echo esc_attr( (string) $client_id ); ?>" />
                  <input type="hidden" name="peracrm_redirect" value="<?php echo esc_url( $frontend_url ); ?>" />
                  <fieldset>
                    <legend><?php esc_html_e( 'Business roles', 'peracrm' ); ?></legend>
                    <p class="crm-section__description"><?php esc_html_e( 'The primary role controls the pipeline. Select any additional roles this contact holds.', 'peracrm' ); ?></p>
                    <div class="crm-party-roles__options">
                      <?php foreach ( array( 'buyer' => __( 'Buyer', 'peracrm' ), 'seller' => __( 'Seller', 'peracrm' ), 'landlord' => __( 'Landlord', 'peracrm' ), 'agent' => __( 'Agent', 'peracrm' ) ) as $role_key => $role_label ) : ?>
                        <?php $selected_role = 'buyer' === $role_key ? $show_buyer_requirements : in_array( $role_key, $role_types, true ); ?>
                        <label><input type="checkbox" name="roles[]" value="<?php echo esc_attr( $role_key ); ?>" <?php checked( $selected_role ); ?> <?php disabled( '' !== $client_type_value && $primary_role === $role_key ); ?> /> <?php echo esc_html( $role_label ); ?></label>
                      <?php endforeach; ?>
                    </div>
                    <label for="crm-buyer-subtype"><?php esc_html_e( 'Buyer category', 'peracrm' ); ?></label>
                    <select name="buyer_type" id="crm-buyer-subtype" <?php disabled( '' !== $client_type_value && 'buyer' === $primary_role ); ?>>
                      <?php foreach ( array( 'buyer' => __( 'General buyer', 'peracrm' ), 'citizenship' => __( 'Citizenship', 'peracrm' ), 'investor' => __( 'Investor', 'peracrm' ), 'lifestyle' => __( 'Lifestyle', 'peracrm' ) ) as $buyer_key => $buyer_label ) : ?>
                        <option value="<?php echo esc_attr( $buyer_key ); ?>" <?php selected( $buyer_type, $buyer_key ); ?>><?php echo esc_html( $buyer_label ); ?></option>
                      <?php endforeach; ?>
                    </select>
                    <?php if ( '' !== $client_type_value && 'buyer' === $primary_role ) : ?><p class="crm-section__description"><?php esc_html_e( 'Change the primary buyer category in the pipeline selector above.', 'peracrm' ); ?></p><?php endif; ?>
                  </fieldset>
                  <button type="submit" class="btn btn--solid btn--blue"><?php esc_html_e( 'Save roles', 'peracrm' ); ?></button>
                </form>
                </div>
              </section>

            </div>

          </div>


          <div class="crm-client-detail-layout__column crm-client-detail-layout__column--secondary">
            <?php if ( !function_exists('apply_filters') || apply_filters('pera_staff_action',true,'crm.tasks.view') ) : ?>
            <article id="crm-client-next-actions" class="crm-panel-surface crm-section crm-client-reminders" data-crm-panel="reminders">
              <header class="crm-section__header">
                <div class="crm-section__heading-group">
                  <h3 class="crm-section__title"><?php esc_html_e( 'Next actions and reminders', 'peracrm' ); ?></h3>
                </div>
              </header>
              <div class="crm-section__body">
                <div class="crm-client-next-step">
                  <div class="crm-client-next-step__item"><span class="crm-client-next-step__label"><?php esc_html_e( 'Overdue', 'peracrm' ); ?></span><strong><?php echo esc_html( (string) $overdue_reminders ); ?></strong></div>
                  <div class="crm-client-next-step__item"><span class="crm-client-next-step__label"><?php esc_html_e( 'Upcoming', 'peracrm' ); ?></span><strong><?php echo esc_html( (string) count( $upcoming_rows ) ); ?></strong></div>
                </div>

                <?php if ( empty( $active_reminder_rows ) ) : ?>
                  <p><?php esc_html_e( 'No active reminders for this client.', 'peracrm' ); ?></p>
                <?php else : ?>
                <div class="crm-client-reminders-grid" data-crm-reminders-list>
                  <section class="crm-client-reminders-group crm-client-reminders-group--overdue">
                    <span class="crm-chip crm-chip--urgent"><?php esc_html_e( 'Overdue', 'peracrm' ); ?></span>
                    <?php if ( empty( $overdue_task_rows ) ) : ?>
                      <p class="text-sm"><?php esc_html_e( 'No overdue reminders.', 'peracrm' ); ?></p>
                    <?php else : ?>
                    <ul class="crm-list">
                      <?php foreach ( $overdue_task_rows as $reminder_index => $reminder_row ) : ?>
                        <?php
                        $reminder_id       = (int) ( $reminder_row['id'] ?? 0 );
                        $reminder_note     = trim( (string) ( $reminder_row['note'] ?? '' ) );
                        $reminder_summary  = '' !== $reminder_note ? wp_trim_words( $reminder_note, 16, '…' ) : '';
                        $reminder_due      = (string) ( $reminder_row['due_display'] ?? '' );
                        $reminder_status   = sanitize_key( (string) ( $reminder_row['status'] ?? 'pending' ) );
                        $status_label      = ucfirst( str_replace( '_', ' ', $reminder_status ) );
                        $assignee_id       = (int) ( $reminder_row['advisor_user_id'] ?? 0 );
                        $assignee_user     = $reminder_assignee_lookup[ $assignee_id ] ?? null;
                        $assignee_label    = $assignee_user instanceof WP_User ? (string) $assignee_user->display_name : __( 'Unassigned', 'peracrm' );
                        ?>
                        <li class="<?php echo esc_attr( 0 === (int) $reminder_index ? 'crm-reminder-item crm-reminder-item--next' : 'crm-reminder-item' ); ?>" id="crm-client-reminder-<?php echo esc_attr( (string) $reminder_id ); ?>" data-crm-reminder-row data-reminder-id="<?php echo esc_attr( (string) $reminder_id ); ?>">
                          <div class="crm-reminder-item__type"><span class="crm-chip crm-chip--neutral crm-overview-work-type"><?php
                            echo esc_html( peracrm_reminder_type_short_label( $reminder_row['task_type'] ?? '' ) );
                          ?></span></div>
                          <?php if ( '' !== $reminder_summary ) : ?>
                            <div class="crm-reminder-item__summary"><strong><?php echo esc_html( $reminder_summary ); ?></strong></div>
                          <?php endif; ?>
                          <small><?php echo esc_html( sprintf( __( 'Due: %s', 'peracrm' ), '' !== $reminder_due ? $reminder_due : '—' ) ); ?></small>
                          <small><?php echo esc_html( sprintf( __( 'Status: %s', 'peracrm' ), '' !== $status_label ? $status_label : __( 'Pending', 'peracrm' ) ) ); ?></small>
                          <small><?php echo esc_html( sprintf( __( 'Assigned: %s', 'peracrm' ), $assignee_label ) ); ?></small>
                          <?php if ( $reminder_id > 0 ) : ?>
                          <div class="crm-task-action">
                            <form method="post" action="<?php echo esc_url( home_url( '/wp-admin/admin-post.php' ) ); ?>" data-crm-reminder-action-form="1">
                              <?php wp_nonce_field( 'peracrm_update_reminder_status', 'peracrm_update_reminder_status_nonce' ); ?>
                              <input type="hidden" name="action" value="peracrm_update_reminder_status" />
                              <input type="hidden" name="peracrm_reminder_id" value="<?php echo esc_attr( (string) $reminder_id ); ?>" />
                              <input type="hidden" name="peracrm_status" value="done" />
                              <input type="hidden" name="peracrm_context" value="frontend" />
                              <input type="hidden" name="peracrm_redirect" value="<?php echo esc_url( $frontend_url ); ?>" />
                              <button type="submit" class="btn btn--solid btn--blue"><?php esc_html_e( 'Mark done', 'peracrm' ); ?></button>
                            </form>
                            <?php $render_reminder_date_editor( $reminder_id, $reminder_row ); ?>
                          </div>
                          <?php endif; ?>
                        </li>
                      <?php endforeach; ?>
                    </ul>
                    <?php endif; ?>
                  </section>

                  <section class="crm-client-reminders-group crm-client-reminders-group--upcoming">
                    <span class="crm-chip crm-chip--status"><?php esc_html_e( 'Upcoming', 'peracrm' ); ?></span>
                    <?php if ( empty( $upcoming_rows ) ) : ?>
                      <p class="text-sm"><?php esc_html_e( 'No upcoming reminders.', 'peracrm' ); ?></p>
                    <?php else : ?>
                    <ul class="crm-list">
                      <?php foreach ( $upcoming_rows as $reminder_index => $reminder_row ) : ?>
                        <?php
                        $reminder_id       = (int) ( $reminder_row['id'] ?? 0 );
                        $reminder_note     = trim( (string) ( $reminder_row['note'] ?? '' ) );
                        $reminder_summary  = '' !== $reminder_note ? wp_trim_words( $reminder_note, 16, '…' ) : '';
                        $reminder_due      = (string) ( $reminder_row['due_display'] ?? '' );
                        $reminder_status   = sanitize_key( (string) ( $reminder_row['status'] ?? 'pending' ) );
                        $status_label      = ucfirst( str_replace( '_', ' ', $reminder_status ) );
                        $assignee_id       = (int) ( $reminder_row['advisor_user_id'] ?? 0 );
                        $assignee_user     = $reminder_assignee_lookup[ $assignee_id ] ?? null;
                        $assignee_label    = $assignee_user instanceof WP_User ? (string) $assignee_user->display_name : __( 'Unassigned', 'peracrm' );
                        ?>
                        <li class="<?php echo esc_attr( ( 0 === (int) $reminder_index && empty( $overdue_task_rows ) ) ? 'crm-reminder-item crm-reminder-item--next' : 'crm-reminder-item' ); ?>" id="crm-client-reminder-<?php echo esc_attr( (string) $reminder_id ); ?>" data-crm-reminder-row data-reminder-id="<?php echo esc_attr( (string) $reminder_id ); ?>">
                          <div class="crm-reminder-item__type"><span class="crm-chip crm-chip--neutral crm-overview-work-type"><?php
                            echo esc_html( peracrm_reminder_type_short_label( $reminder_row['task_type'] ?? '' ) );
                          ?></span></div>
                          <?php if ( '' !== $reminder_summary ) : ?>
                            <div class="crm-reminder-item__summary"><strong><?php echo esc_html( $reminder_summary ); ?></strong></div>
                          <?php endif; ?>
                          <small><?php echo esc_html( sprintf( __( 'Due: %s', 'peracrm' ), '' !== $reminder_due ? $reminder_due : '—' ) ); ?></small>
                          <small><?php echo esc_html( sprintf( __( 'Status: %s', 'peracrm' ), '' !== $status_label ? $status_label : __( 'Pending', 'peracrm' ) ) ); ?></small>
                          <small><?php echo esc_html( sprintf( __( 'Assigned: %s', 'peracrm' ), $assignee_label ) ); ?></small>
                          <?php if ( $reminder_id > 0 ) : ?>
                          <div class="crm-task-action">
                            <form method="post" action="<?php echo esc_url( home_url( '/wp-admin/admin-post.php' ) ); ?>" data-crm-reminder-action-form="1">
                              <?php wp_nonce_field( 'peracrm_update_reminder_status', 'peracrm_update_reminder_status_nonce' ); ?>
                              <input type="hidden" name="action" value="peracrm_update_reminder_status" />
                              <input type="hidden" name="peracrm_reminder_id" value="<?php echo esc_attr( (string) $reminder_id ); ?>" />
                              <input type="hidden" name="peracrm_status" value="done" />
                              <input type="hidden" name="peracrm_context" value="frontend" />
                              <input type="hidden" name="peracrm_redirect" value="<?php echo esc_url( $frontend_url ); ?>" />
                              <button type="submit" class="btn btn--solid btn--blue"><?php esc_html_e( 'Mark done', 'peracrm' ); ?></button>
                            </form>
                            <?php $render_reminder_date_editor( $reminder_id, $reminder_row ); ?>
                          </div>
                          <?php endif; ?>
                        </li>
                      <?php endforeach; ?>
                    </ul>
                    <?php endif; ?>
                  </section>
                </div>
                <?php endif; ?>
              </div>
              <div class="crm-section__footer">
                <form id="crm-add-reminder" method="post" action="<?php echo esc_url( home_url( '/wp-admin/admin-post.php' ) ); ?>" class="crm-form-stack" data-crm-ajax-form="reminder">
                  <?php wp_nonce_field( 'peracrm_add_reminder', 'peracrm_add_reminder_nonce' ); ?>
                  <input type="hidden" name="action" value="peracrm_add_reminder" />
                  <input type="hidden" name="peracrm_client_id" value="<?php echo esc_attr( (string) $client_id ); ?>" />
                  <input type="hidden" name="peracrm_redirect" value="<?php echo esc_url( $frontend_url ); ?>" />
                  <div class="crm-form-row-2">
                    <label><?php esc_html_e( 'Task type', 'peracrm' ); ?>
                      <select name="peracrm_task_type">
                        <?php foreach ( peracrm_reminder_type_options() as $task_type_value => $task_type_label ) : ?>
                          <option value="<?php echo esc_attr( $task_type_value ); ?>"><?php echo esc_html( $task_type_label ); ?></option>
                        <?php endforeach; ?>
                      </select>
                    </label>
                    <label><?php esc_html_e( 'Due date & time', 'peracrm' ); ?><input type="datetime-local" name="peracrm_due_at" required /></label>
                  </div>
                  <label class="crm-reminder-note-field"><?php esc_html_e( 'Reminder note', 'peracrm' ); ?><textarea name="peracrm_reminder_note" rows="2" maxlength="5000" placeholder="<?php echo esc_attr__( 'Add a reminder note…', 'peracrm' ); ?>"></textarea></label>
                  <button type="submit" class="btn btn--solid btn--blue"><?php esc_html_e( 'Add reminder', 'peracrm' ); ?></button>
                </form>
              </div>
            </article>
            <?php endif; ?>

            <article class="crm-panel-surface crm-section crm-client-related crm-client-related--enquiries" data-client-id="<?php echo esc_attr( (string) $client_id ); ?>"<?php peracrm_client_panel_attributes('enquiries', $hidden_panels); ?>>
              <header class="crm-section__header">
                <div class="crm-section__heading-group">
                  <h3 class="crm-section__title"><?php esc_html_e( 'Client enquiries', 'peracrm' ); ?></h3>
                  <p class="crm-section__description"><?php esc_html_e( 'Website form submissions and properties the client has enquired about.', 'peracrm' ); ?></p>
                </div>
              <?php peracrm_client_panel_dismiss('enquiries'); ?>
              </header>
              <section class="crm-client-subsection crm-client-subsection--enquiries">
                  <div class="crm-enquiries-submissions">
                    <h4><?php esc_html_e( 'Website enquiries', 'peracrm' ); ?> <span class="crm-enquiries-count"><?php echo esc_html( (string) count( $enquiry_submissions ) ); ?></span></h4>
                    <?php if ( empty( $enquiry_submissions ) ) : ?>
                      <p class="crm-section__description"><?php esc_html_e( 'No website form submissions recorded for this client.', 'peracrm' ); ?></p>
                    <?php else : ?>
                      <div class="crm-enquiries-submissions__list">
                      <?php
                      $visible_enquiries = 2;
                      $enquiry_index = 0;
                      foreach ( $enquiry_submissions as $submission ) :
                        if ( $enquiry_index === $visible_enquiries ) :
                          ?>
                          <details class="crm-enquiries-submissions__more">
                            <summary class="btn btn--solid btn--blue mini-btn">
                              <span class="crm-enquiries-submissions__show"><?php echo esc_html( sprintf( __( 'See more (%d)', 'peracrm' ), count( $enquiry_submissions ) - $visible_enquiries ) ); ?></span>
                              <span class="crm-enquiries-submissions__hide"><?php esc_html_e( 'See less', 'peracrm' ); ?></span>
                            </summary>
                            <div class="crm-enquiries-submissions__list">
                          <?php
                        endif;
                        ++$enquiry_index;
                        $payload = function_exists( 'pera_crm_client_view_decode_payload' ) ? pera_crm_client_view_decode_payload( $submission['event_payload'] ?? array() ) : array();
                        $category = function_exists( 'pera_crm_client_view_enquiry_category' ) ? pera_crm_client_view_enquiry_category( $payload ) : __( 'Website enquiry', 'peracrm' );
                        $submitted_at = (string) ( $payload['submitted_at'] ?? $submission['created_at'] ?? '' );
                        $submitted_at = '' !== $submitted_at ? mysql2date( 'd/m/Y H:i', $submitted_at ) : '';
                        $page_url = esc_url( (string) ( $payload['page_url'] ?? '' ) );
                        $is_citizenship = function_exists( 'pera_crm_client_view_is_citizenship_enquiry' ) && pera_crm_client_view_is_citizenship_enquiry( $payload );
                        if ( $is_citizenship ) {
                          $detail_html = pera_crm_client_view_render_citizenship_summary( $payload );
                        } else {
                          $detail_html = function_exists( 'pera_crm_client_view_render_submission_summary' )
                            ? pera_crm_client_view_render_submission_summary( $payload )
                            : '';
                        }
                      ?>
                        <div class="crm-enquiries-submissions__item">
                          <div class="crm-enquiries-submissions__header">
                            <strong><?php echo esc_html( $category ); ?></strong>
                            <?php if ( '' !== $submitted_at ) : ?><time><?php echo esc_html( $submitted_at ); ?></time><?php endif; ?>
                          </div>
                          <?php if ( '' !== $page_url ) : ?><a href="<?php echo $page_url; ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Source page', 'peracrm' ); ?></a><?php endif; ?>
                          <?php if ( '' !== $detail_html ) : ?>
                            <?php echo $detail_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Existing role-filtered enquiry renderer escapes values. ?>
                          <?php endif; ?>
                        </div>
                      <?php endforeach; ?>
                      <?php if ( $enquiry_index > $visible_enquiries ) : ?>
                            </div>
                          </details>
                      <?php endif; ?>
                      </div>
                    <?php endif; ?>
                  </div>
                  <div class="crm-enquiries-linked-properties">
                    <h4><?php esc_html_e( 'Enquired properties', 'peracrm' ); ?></h4>
                  <?php foreach ( $property_groups as $relation => $items ) : if ( ! in_array( (string) $relation, $enquiry_relations, true ) || empty( $items ) ) { continue; } ?>
                    <div class="crm-inline-form"><h5><?php echo esc_html( ucfirst( (string) $relation ) ); ?></h5></div>
                      <ul class="crm-list peracrm-linked-properties-grid">
                        <?php foreach ( $items as $item ) : $property_id = (int) ( $item['property_id'] ?? 0 ); $property_label = ''; $property_url = ''; if ( $property_id > 0 ) { $property_label = pera_crm_client_view_with_target_blog( static function () use ( $property_id ): string { return function_exists( 'pera_crm_client_view_property_project_name' ) ? (string) pera_crm_client_view_property_project_name( $property_id ) : (string) get_the_title( $property_id ); } ); $property_url = pera_crm_client_view_with_target_blog( static function () use ( $property_id ): string { return (string) get_permalink( $property_id ); } ); } ?>
                        <?php
                        $property_preview = function_exists( 'pera_crm_client_view_property_preview' ) ? pera_crm_client_view_property_preview( $property_id ) : array();
                        $property_thumbnail = (string) ( $property_preview['thumbnail'] ?? '' );
                        $property_thumbnail_alt = (string) ( $property_preview['thumbnail_alt'] ?? $property_label );
                        ?>
                        <li class="peracrm-linked-properties-grid__item">
                          <?php if ( '' !== $property_url ) : ?>
                            <a class="crm-note-property-card" href="<?php echo esc_url( $property_url ); ?>" target="_blank" rel="noopener noreferrer">
                          <?php else : ?>
                            <span class="crm-note-property-card">
                          <?php endif; ?>
                            <?php if ( '' !== $property_thumbnail ) : ?>
                              <img class="crm-note-property-thumb" src="<?php echo esc_url( $property_thumbnail ); ?>" alt="<?php echo esc_attr( $property_thumbnail_alt ); ?>" loading="lazy" decoding="async" />
                            <?php endif; ?>
                            <span class="crm-note-property-name"><?php echo esc_html( $property_label ); ?></span>
                          <?php if ( '' !== $property_url ) : ?></a><?php else : ?></span><?php endif; ?>
                          <form method="post" class="peracrm-linked-property-unlink-form"><?php wp_nonce_field( 'pera_crm_property_action', 'pera_crm_property_nonce' ); ?><input type="hidden" name="pera_crm_property_action" value="unlink" /><input type="hidden" name="peracrm_client_id" value="<?php echo esc_attr( (string) $client_id ); ?>" /><input type="hidden" name="property_id" value="<?php echo esc_attr( (string) $property_id ); ?>" /><input type="hidden" name="relation_type" value="<?php echo esc_attr( (string) $relation ); ?>" /><button type="submit" class="btn btn--ghost btn--blue peracrm-linked-property-unlink-btn" aria-label="<?php esc_attr_e( 'Unlink property', 'peracrm' ); ?>"><svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><use href="#icon-broken-chain"></use></svg></button></form>
                        </li>
                        <?php endforeach; ?>
                      </ul>
                  <?php endforeach; ?>
                  </div>
              </section>
            </article>

            <?php if (!function_exists('apply_filters') || apply_filters('pera_staff_action',true,'crm.appointments.view')) peracrm_frontend_render_partial('appointments-panel', ['client_id'=>$client_id,'hidden_panels'=>$hidden_panels]); ?>

          </div>
        </div>

        <div class="crm-client-full-width-panels">
            <div data-crm-panel-slot="instructions">
            <?php
            $instruction_post_url = home_url('/wp-admin/admin-post.php');
            $instruction_client_url = $frontend_url;
            peracrm_with_target_blog(static function () use ($client_id, $client_type_value, $role_types, $instruction_post_url, $instruction_client_url, $hidden_panels) {
                require PERACRM_INC . '/views/partials/property-instructions.php';
            });
            ?>
            </div>
            <article class="crm-panel-surface crm-section" data-crm-panel="notes">
              <header class="crm-section__header">
                <div class="crm-section__heading-group">
                  <h3 class="crm-section__title"><?php esc_html_e( 'Advisor notes', 'peracrm' ); ?></h3>
                </div>
              </header>
              <div class="crm-section__body">
                <?php if ( empty( $notes ) ) : ?>
                  <p><?php esc_html_e( 'No notes yet.', 'peracrm' ); ?></p>
                <?php else : ?>
                  <div class="archive-hero-desc crm-client-notes-truncate" data-collapsed="true">
                    <div id="crm-client-notes-content" class="archive-hero-desc__content">
                      <ul class="crm-row-list crm-client-notes-list">
                        <?php foreach ( $notes as $note ) : ?>
                          <?php $note_author = isset( $note['advisor_user_id'] ) ? get_userdata( (int) $note['advisor_user_id'] ) : false; $note_author_name = $note_author instanceof WP_User ? $note_author->display_name : __( 'Advisor', 'peracrm' ); $note_created_at = isset( $note['created_at'] ) ? (string) $note['created_at'] : ''; $note_created_at = '' !== $note_created_at ? mysql2date( 'Y-m-d H:i', $note_created_at ) : __( 'Unknown time', 'peracrm' ); ?>
                          <li class="crm-row-list__item">
                            <div class="crm-row-list__content">
                              <div class="crm-row-list__header">
                                <h4 class="crm-row-list__title"><?php echo esc_html( (string) $note_author_name ); ?></h4>
                                <span class="crm-chip crm-chip--neutral"><?php echo esc_html( (string) $note_created_at ); ?></span>
                              </div>
                              <?php
                              $note_type_labels = array( 'phone_call' => __( 'Phone call', 'peracrm' ), 'email_sent' => __( 'Email', 'peracrm' ), 'wa_sent' => __( 'WhatsApp', 'peracrm' ), 'options_sent' => __( 'Options sent', 'peracrm' ), 'general' => __( 'General', 'peracrm' ) );
                              $note_type = (string) ( $note['activity_type'] ?? '' );
                              $note_type_icons = array(
                                'phone_call'   => 'icon-phone-call',
                                'email_sent'   => 'icon-envelope',
                                'wa_sent'      => 'icon-whatsapp',
                                'options_sent' => 'icon-property',
                                'general'      => 'icon-notes',
                              );
                              if ( isset( $note_type_labels[ $note_type ] ) ) :
                                $sprite_url = '#';
                              ?>
                                <span class="crm-chip crm-chip--selected crm-note-activity-chip">
                                  <svg class="crm-note-activity-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                                    <use href="<?php echo esc_url( $sprite_url . $note_type_icons[ $note_type ] ); ?>"></use>
                                  </svg>
                                  <span><?php echo esc_html( $note_type_labels[ $note_type ] ); ?></span>
                                </span>
                              <?php endif; ?>
                              <?php if ( 'options_sent' === $note_type && ! empty( $note['property_ids'] ) ) : ?>
                                <div class="crm-note-properties crm-note-properties--saved">
                                <?php foreach ( (array) $note['property_ids'] as $linked_property_id ) :
                                  $linked_property_id = absint( $linked_property_id );
                                  $linked_preview = function_exists( 'pera_crm_client_view_property_preview' ) ? pera_crm_client_view_property_preview( $linked_property_id ) : array();
                                  if ( empty( $linked_preview['url'] ) ) { continue; }
                                  $linked_name = (string) ( $linked_preview['project_name'] ?? '' );
                                  $linked_url = (string) $linked_preview['url'];
                                  $linked_thumbnail = (string) ( $linked_preview['thumbnail'] ?? '' );
                                  $linked_thumbnail_alt = (string) ( $linked_preview['thumbnail_alt'] ?? $linked_name ); ?>
                                  <a class="crm-note-property-card" href="<?php echo esc_url( $linked_url ); ?>" target="_blank" rel="noopener noreferrer">
                                    <?php if ( '' !== $linked_thumbnail ) : ?>
                                      <img class="crm-note-property-thumb" src="<?php echo esc_url( $linked_thumbnail ); ?>" alt="<?php echo esc_attr( $linked_thumbnail_alt ); ?>" loading="lazy" decoding="async" />
                                    <?php endif; ?>
                                    <span class="crm-note-property-name"><?php echo esc_html( $linked_name ); ?></span>
                                  </a>
                                <?php endforeach; ?>
                                </div>
                              <?php endif; ?>
                              <p class="crm-row-list__summary" data-crm-note-text><?php echo esc_html( (string) ( $note['note_body'] ?? '' ) ); ?></p>
                              <?php if ( ! empty( $note['id'] ) ) : ?>
                                <form method="post" action="<?php echo esc_url( home_url( '/wp-admin/admin-post.php' ) ); ?>" class="crm-note-inline-editor" data-crm-ajax-form="note-edit" hidden>
                                  <?php wp_nonce_field( 'peracrm_edit_note', 'peracrm_edit_note_nonce' ); ?>
                                  <input type="hidden" name="action" value="peracrm_edit_note" />
                                  <input type="hidden" name="peracrm_client_id" value="<?php echo esc_attr( (string) $client_id ); ?>" />
                                  <input type="hidden" name="peracrm_note_id" value="<?php echo esc_attr( (string) absint( $note['id'] ) ); ?>" />
                                  <input type="hidden" name="peracrm_redirect" value="<?php echo esc_url( $frontend_url ); ?>" />
                                  <label class="crm-note-inline-editor__label" for="crm-note-edit-<?php echo esc_attr( (string) absint( $note['id'] ) ); ?>"><?php esc_html_e( 'Edit note', 'peracrm' ); ?></label>
                                  <textarea id="crm-note-edit-<?php echo esc_attr( (string) absint( $note['id'] ) ); ?>" name="peracrm_note_body" rows="4" maxlength="5000" required><?php echo esc_textarea( (string) ( $note['note_body'] ?? '' ) ); ?></textarea>
                                  <div class="crm-note-inline-editor__actions">
                                    <button type="submit" class="btn btn--solid btn--blue mini-btn"><?php esc_html_e( 'Save', 'peracrm' ); ?></button>
                                    <button type="button" class="btn btn--ghost btn--blue mini-btn" data-crm-note-cancel><?php esc_html_e( 'Cancel', 'peracrm' ); ?></button>
                                  </div>
                                </form>
                              <?php endif; ?>
                            </div>
                            <?php if ( ! empty( $note['id'] ) ) : ?>
                            <div class="crm-row-list__aside crm-note-row-actions">
                              <button type="button" class="btn btn--ghost btn--blue mini-btn" data-crm-note-edit aria-expanded="false" aria-controls="crm-note-edit-<?php echo esc_attr( (string) absint( $note['id'] ) ); ?>"><?php esc_html_e( 'Edit', 'peracrm' ); ?></button>
                              <form method="post" action="<?php echo esc_url( home_url( '/wp-admin/admin-post.php' ) ); ?>" class="crm-note-delete-form" data-crm-ajax-form="note-delete">
                                <?php wp_nonce_field( 'peracrm_delete_note', 'peracrm_delete_note_nonce' ); ?>
                                <input type="hidden" name="peracrm_client_id" value="<?php echo esc_attr( (string) $client_id ); ?>" />
                                <input type="hidden" name="peracrm_note_id" value="<?php echo esc_attr( (string) absint( $note['id'] ) ); ?>" />
                                <button type="submit" class="btn btn--ghost btn--red mini-btn" data-crm-confirm-text="<?php echo esc_attr__( 'Delete this note?', 'peracrm' ); ?>"><?php esc_html_e( 'Delete', 'peracrm' ); ?></button>
                              </form>
                            </div>
                            <?php endif; ?>
                          </li>
                        <?php endforeach; ?>
                      </ul>
                    </div>
                    <button type="button" class="btn btn--ghost btn--blue mini-btn archive-hero-desc__toggle archive-hero-desc__toggle--top" aria-expanded="false" aria-controls="crm-client-notes-content" data-label-more="<?php echo esc_attr__( 'See more', 'peracrm' ); ?>" data-label-less="<?php echo esc_attr__( 'See less', 'peracrm' ); ?>" hidden><?php esc_html_e( 'See more', 'peracrm' ); ?></button>
                  </div>
                <?php endif; ?>
              </div>
              <div class="crm-section__footer">
                <form method="post" action="<?php echo esc_url( home_url( '/wp-admin/admin-post.php' ) ); ?>" class="crm-form-stack" data-crm-ajax-form="note">
                  <?php wp_nonce_field( 'peracrm_add_note', 'peracrm_add_note_nonce' ); ?>
                  <input type="hidden" name="action" value="peracrm_add_note" />
                  <input type="hidden" name="peracrm_client_id" value="<?php echo esc_attr( (string) $client_id ); ?>" />
                  <input type="hidden" name="peracrm_redirect" value="<?php echo esc_url( $frontend_url ); ?>" />
                  <div class="crm-note-fields" data-crm-note-fields>
                    <label><?php esc_html_e( 'Note type', 'peracrm' ); ?>
                      <select name="peracrm_note_type" data-crm-note-type required>
                        <option value=""><?php esc_html_e( 'Select note type', 'peracrm' ); ?></option>
                        <option value="phone_call"><?php esc_html_e( 'Phone call', 'peracrm' ); ?></option>
                        <option value="email_sent"><?php esc_html_e( 'Email', 'peracrm' ); ?></option>
                        <option value="wa_sent"><?php esc_html_e( 'WhatsApp', 'peracrm' ); ?></option>
                        <option value="options_sent"><?php esc_html_e( 'Options sent', 'peracrm' ); ?></option>
                        <option value="general"><?php esc_html_e( 'General', 'peracrm' ); ?></option>
                      </select>
                    </label>
                    <div class="crm-note-property-picker" data-crm-note-picker hidden>
                      <label for="crm-note-property-query"><?php esc_html_e( 'Search properties / projects (optional)', 'peracrm' ); ?></label>
                      <input id="crm-note-property-query" type="search" data-crm-note-query autocomplete="off" placeholder="<?php echo esc_attr__( 'Start typing a property name', 'peracrm' ); ?>" />
                      <div class="crm-note-search-results" data-crm-note-results hidden></div>
                    </div>
                  </div>
                  <div class="crm-note-properties" data-crm-note-selected hidden></div>
                  <label for="peracrm_note_body_frontend"><?php esc_html_e( 'Add note', 'peracrm' ); ?></label>
                  <textarea name="peracrm_note_body" id="peracrm_note_body_frontend" rows="4"></textarea>
                  <button type="submit" class="btn btn--solid btn--blue"><?php esc_html_e( 'Add note', 'peracrm' ); ?></button>
                </form>
              </div>
            </article>

        </div>

        <div class="crm-client-profile-stack">
<?php /*
        <article class="crm-panel-surface crm-section crm-client-related crm-client-related--portfolio" data-client-id="<?php echo esc_attr( (string) $client_id ); ?>">
              <header class="crm-section__header">
                <div class="crm-section__heading-group">
                  <h3 class="crm-section__title"><?php esc_html_e( 'Portfolio', 'peracrm' ); ?></h3>
                  <p class="crm-section__description"><?php esc_html_e( 'Link properties, generate portfolio links, and maintain per-property portfolio details.', 'peracrm' ); ?></p>
                </div>
              </header>
              <section class="crm-client-subsection crm-linked-workspace" data-crm-linked-properties data-client-id="<?php echo esc_attr( (string) $client_id ); ?>" data-crm-panel="properties">
                  <div class="crm-linked-workspace__add">
                    <h5><?php esc_html_e( 'Link property', 'peracrm' ); ?></h5>
                    <form method="post" class="crm-form-stack" data-crm-ajax-form="property-link">
                      <?php wp_nonce_field( 'pera_crm_property_action', 'pera_crm_property_nonce' ); ?>
                      <input type="hidden" name="pera_crm_property_action" value="link" />
                      <input type="hidden" name="peracrm_client_id" value="<?php echo esc_attr( (string) $client_id ); ?>" />
                      <div class="crm-property-search" data-crm-property-search>
                        <label><?php esc_html_e( 'Project', 'peracrm' ); ?><input type="text" data-crm-property-query placeholder="<?php echo esc_attr__( 'Search project name', 'peracrm' ); ?>" autocomplete="off" /></label>
                        <input type="hidden" name="property_id" data-crm-property-id required />
                        <div class="crm-property-search-results" data-crm-property-results hidden></div>
                        <p class="text-sm" data-crm-property-feedback><?php esc_html_e( 'Type at least 2 letters and choose a project.', 'peracrm' ); ?></p>
                      </div>
                      <input type="hidden" name="relation_type" value="portfolio" />
                      <div class="crm-linked-workspace__toolbar crm-action-group">
                        <button type="submit" class="btn btn--solid btn--blue"><?php esc_html_e( 'Link property', 'peracrm' ); ?></button>
                      </div>
                    </form>
                  </div>
                  <?php foreach ( $property_groups as $relation => $items ) : if ( in_array( (string) $relation, $enquiry_relations, true ) ) { continue; } ?>
                    <section class="crm-linked-workspace__relation">
                      <div class="crm-inline-form crm-inline-form--between crm-linked-workspace__relation-head">
                        <h5><?php echo esc_html( ucfirst( (string) $relation ) ); ?></h5>
                        <?php if ( 'portfolio' === (string) $relation && ! empty( $portfolio_items ) ) : ?>
                        <div class="crm-action-group" data-crm-portfolio-controls>
                          <button type="button" class="btn btn--solid btn--blue crm-portfolio-create-btn" data-crm-portfolio-open="crm-client-portfolio-dialog"><?php esc_html_e( 'Create portfolio', 'peracrm' ); ?></button>
                        </div>
                        <?php endif; ?>
                      </div>
                      <?php if ( 'portfolio' === (string) $relation && ! empty( $portfolio_items ) ) : ?>
                      <div class="crm-linked-workspace__portfolio-tools" data-crm-portfolio-output <?php echo $portfolio_saved_is_active ? '' : 'hidden'; ?>>
                        <div class="crm-linked-workspace__portfolio-url"><label><?php esc_html_e( 'Portfolio link', 'peracrm' ); ?><input type="text" readonly data-crm-portfolio-url value="<?php echo esc_attr( $portfolio_saved_is_active ? $portfolio_saved_url : '' ); ?>" /></label></div>
                        <div class="crm-linked-workspace__portfolio-actions crm-action-group"><a class="btn btn--ghost btn--blue crm-linked-workspace__portfolio-open-link" data-crm-portfolio-open-link href="<?php echo esc_url( $portfolio_saved_is_active ? $portfolio_saved_url : '#' ); ?>" target="_blank" rel="noopener noreferrer" aria-label="<?php esc_attr_e( 'Open portfolio in new tab', 'peracrm' ); ?>" title="<?php esc_attr_e( 'Open portfolio in new tab', 'peracrm' ); ?>" <?php echo $portfolio_saved_is_active ? '' : 'hidden aria-hidden="true" tabindex="-1"'; ?>><svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path fill="currentColor" d="M14 3h7v7h-2V6.41l-9.29 9.3-1.42-1.42 9.3-9.29H14V3Zm5 16V12h2v9H3V3h9v2H5v14h14Z"></path></svg></a><button type="button" class="btn btn--ghost btn--blue" data-crm-portfolio-copy><?php esc_html_e( 'Copy', 'peracrm' ); ?></button><button type="button" class="btn btn--ghost btn--blue" data-crm-portfolio-update data-client-id="<?php echo esc_attr( (string) $client_id ); ?>" data-portfolio-post-id="<?php echo esc_attr( (string) $portfolio_saved_post_id ); ?>" <?php echo $portfolio_saved_is_active && $portfolio_saved_post_id > 0 ? '' : 'hidden'; ?>><?php esc_html_e( 'Update', 'peracrm' ); ?></button></div>
                        <small class="text-sm crm-linked-workspace__portfolio-meta" data-crm-portfolio-expires><?php echo esc_html( $portfolio_saved_is_active && '' !== $portfolio_saved_expires_txt ? sprintf( __( 'Expires: %s', 'peracrm' ), $portfolio_saved_expires_txt ) : '' ); ?></small>
                      </div>
                      <?php endif; ?>
                      <?php if ( empty( $items ) ) : ?><p><?php esc_html_e( 'No properties.', 'peracrm' ); ?></p><?php else : ?>
                      <ul class="crm-list peracrm-linked-properties-grid">
                        <?php foreach ( $items as $item ) : $property_id = (int) ( $item['property_id'] ?? 0 ); $property_label=''; $property_url=''; $floor_plan_attachment_id=(int)($item['floor_plan_attachment_id']??0); $floor_plan_url=''; if ( $floor_plan_attachment_id > 0 ) { $floor_plan_url = pera_crm_client_view_with_target_blog( static function () use ( $floor_plan_attachment_id ): string { return (string) wp_get_attachment_url( $floor_plan_attachment_id ); } ); } if ( $property_id > 0 ) { $property_label = pera_crm_client_view_with_target_blog( static function () use ( $property_id ): string { return function_exists( 'pera_crm_client_view_property_project_name' ) ? (string) pera_crm_client_view_property_project_name( $property_id ) : (string) get_the_title( $property_id ); } ); $property_url = pera_crm_client_view_with_target_blog( static function () use ( $property_id ): string { return (string) get_permalink( $property_id ); } ); } $portfolio_unit_type = trim( (string) ( $item['unit_type'] ?? '' ) ); $portfolio_floor_number = trim( (string) ( $item['floor_number'] ?? '' ) ); $portfolio_net_size = trim( (string) ( $item['net_size'] ?? '' ) ); $portfolio_gross_size = trim( (string) ( $item['gross_size'] ?? '' ) ); $portfolio_list_price = trim( (string) ( $item['list_price'] ?? '' ) ); $portfolio_cash_price = trim( (string) ( $item['cash_price'] ?? '' ) ); $portfolio_net_size_display = '' !== $portfolio_net_size ? $portfolio_net_size . 'm²' : '—'; $portfolio_gross_size_display = '' !== $portfolio_gross_size ? $portfolio_gross_size . 'm²' : '—'; $portfolio_list_price_display = $format_price_or_dash( $portfolio_list_price ); $portfolio_cash_price_display = $format_price_or_dash( $portfolio_cash_price ); ?>
                        <li class="peracrm-linked-properties-grid__item">
                          <div class="crm-linked-property-row__header">
                            <?php if ( '' !== $property_url ) : ?><a class="crm-linked-property-link" href="<?php echo esc_url( $property_url ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $property_label ); ?></a><?php else : ?><span class="crm-linked-property-link"><?php echo esc_html( $property_label ); ?></span><?php endif; ?>
                            <?php if ( 'portfolio' !== (string) $relation ) : ?>
                            <form method="post" class="peracrm-linked-property-unlink-form"><?php wp_nonce_field( 'pera_crm_property_action', 'pera_crm_property_nonce' ); ?><input type="hidden" name="pera_crm_property_action" value="unlink" /><input type="hidden" name="peracrm_client_id" value="<?php echo esc_attr( (string) $client_id ); ?>" /><input type="hidden" name="property_id" value="<?php echo esc_attr( (string) $property_id ); ?>" /><input type="hidden" name="relation_type" value="<?php echo esc_attr( (string) $relation ); ?>" /><button type="submit" class="btn btn--ghost btn--blue peracrm-linked-property-unlink-btn" aria-label="<?php esc_attr_e( 'Unlink property', 'peracrm' ); ?>"><svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><use href="#icon-broken-chain"></use></svg></button></form>
                            <?php endif; ?>
                          </div>
                          <?php if ( 'portfolio' === (string) $relation ) : ?>
                          <div data-crm-portfolio-row data-client-id="<?php echo esc_attr( (string) $client_id ); ?>" data-property-id="<?php echo esc_attr( (string) $property_id ); ?>">
                            <div class="crm-portfolio-facts-summary" aria-label="<?php esc_attr_e( 'Property facts summary', 'peracrm' ); ?>">
                              <p class="crm-portfolio-facts-summary__line"><span class="crm-portfolio-facts-summary__label"><?php esc_html_e( 'Type', 'peracrm' ); ?></span> <?php echo esc_html( '' !== $portfolio_unit_type ? $portfolio_unit_type : '—' ); ?> <span aria-hidden="true">•</span> <span class="crm-portfolio-facts-summary__label"><?php esc_html_e( 'Floor', 'peracrm' ); ?></span> <?php echo esc_html( '' !== $portfolio_floor_number ? $portfolio_floor_number : '—' ); ?></p>
                              <p class="crm-portfolio-facts-summary__line"><?php echo esc_html( $portfolio_net_size_display ); ?> / <?php echo esc_html( $portfolio_gross_size_display ); ?> <span aria-hidden="true">•</span> <?php echo esc_html( $portfolio_list_price_display ); ?> / <?php echo esc_html( $portfolio_cash_price_display ); ?></p>
                            </div>
                            <div class="crm-form-row-2" data-crm-portfolio-fields><label><?php esc_html_e( 'Type', 'peracrm' ); ?><input type="text" name="unit_type" data-field="unit_type" value="<?php echo esc_attr( (string) ( $item['unit_type'] ?? '' ) ); ?>" /></label><label><?php esc_html_e( 'Floor', 'peracrm' ); ?><input type="text" name="floor_number" data-field="floor_number" value="<?php echo esc_attr( (string) ( $item['floor_number'] ?? '' ) ); ?>" /></label><label><?php esc_html_e( 'Net (m²)', 'peracrm' ); ?><input type="text" name="net_size" data-field="net_size" value="<?php echo esc_attr( (string) ( $item['net_size'] ?? '' ) ); ?>" /></label><label><?php esc_html_e( 'Gross (m²)', 'peracrm' ); ?><input type="text" name="gross_size" data-field="gross_size" value="<?php echo esc_attr( (string) ( $item['gross_size'] ?? '' ) ); ?>" /></label><label><?php esc_html_e( 'List ($)', 'peracrm' ); ?><input type="text" name="list_price" data-field="list_price" value="<?php echo esc_attr( (string) ( $item['list_price'] ?? '' ) ); ?>" /></label><label><?php esc_html_e( 'Cash ($)', 'peracrm' ); ?><input type="text" name="cash_price" data-field="cash_price" value="<?php echo esc_attr( (string) ( $item['cash_price'] ?? '' ) ); ?>" /></label><label class="peracrm-portfolio-notes-field"><?php esc_html_e( 'Notes', 'peracrm' ); ?><textarea name="notes" data-field="notes" rows="2" maxlength="500" placeholder="<?php echo esc_attr__( 'Add advisor note…', 'peracrm' ); ?>"><?php echo esc_textarea( (string) ( $item['notes'] ?? '' ) ); ?></textarea></label><label class="peracrm-portfolio-floor-plan-field"><?php esc_html_e( 'Floor plan (JPG)', 'peracrm' ); ?><input type="file" name="floor_plan" accept="image/jpeg" data-field="floor_plan_file" data-floorplan-input id="crm-floorplan-<?php echo esc_attr( (string) $client_id ); ?>-<?php echo esc_attr( (string) $property_id ); ?>" /><input type="hidden" name="floor_plan_attachment_id" data-field="floor_plan_attachment_id" value="<?php echo esc_attr( (string) $floor_plan_attachment_id ); ?>" /></label></div>
                            <?php if ( '' !== $floor_plan_url ) : ?><a class="peracrm-floor-plan-link" href="<?php echo esc_url( $floor_plan_url ); ?>" target="_blank" rel="noopener noreferrer" data-crm-floor-plan-link><?php esc_html_e( 'View floor plan', 'peracrm' ); ?></a><?php endif; ?>
                            <div class="crm-portfolio-actions peracrm-portfolio-actions"><button type="button" class="btn btn--ghost btn--blue peracrm-portfolio-action-btn crm-icon-btn" data-action="pick-floorplan" aria-label="<?php esc_attr_e( 'Choose floor plan', 'peracrm' ); ?>"><svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><use href="#icon-upload"></use></svg></button><button type="button" class="btn btn--ghost btn--blue peracrm-portfolio-action-btn peracrm-portfolio-save-btn crm-icon-btn" data-action="save-portfolio-fields" aria-label="<?php esc_attr_e( 'Save portfolio fields', 'peracrm' ); ?>"><svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><use href="#icon-floppy"></use></svg></button><span class="crm-inline-status" data-crm-portfolio-status aria-live="polite"></span><form method="post" class="peracrm-linked-property-unlink-form peracrm-portfolio-unlink-form"><?php wp_nonce_field( 'pera_crm_property_action', 'pera_crm_property_nonce' ); ?><input type="hidden" name="pera_crm_property_action" value="unlink" /><input type="hidden" name="peracrm_client_id" value="<?php echo esc_attr( (string) $client_id ); ?>" /><input type="hidden" name="property_id" value="<?php echo esc_attr( (string) $property_id ); ?>" /><input type="hidden" name="relation_type" value="<?php echo esc_attr( (string) $relation ); ?>" /><button type="submit" class="btn btn--ghost btn--blue peracrm-linked-property-unlink-btn peracrm-portfolio-action-btn crm-icon-btn" aria-label="<?php esc_attr_e( 'Unlink property', 'peracrm' ); ?>"><svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><use href="#icon-broken-chain"></use></svg></button></form></div>
                          </div>
                          <?php endif; ?>
                        </li>
                        <?php endforeach; ?>
                      </ul>
                      <?php endif; ?>
                    </section>
                  <?php endforeach; ?>

                  <dialog class="crm-danger-dialog" id="crm-client-portfolio-dialog" aria-labelledby="crm-client-portfolio-dialog-title"><h4 id="crm-client-portfolio-dialog-title"><?php esc_html_e( 'Create portfolio', 'peracrm' ); ?></h4><form class="crm-form-stack" data-crm-portfolio-form><label><?php esc_html_e( 'Expiry', 'peracrm' ); ?><input type="text" name="expiry" value="+30 days" /></label><div class="crm-danger-dialog__actions"><button type="submit" class="btn btn--solid btn--green" data-crm-portfolio-submit><?php esc_html_e( 'Generate link', 'peracrm' ); ?></button><button type="button" class="btn btn--ghost btn--blue" data-crm-portfolio-close="crm-client-portfolio-dialog"><?php esc_html_e( 'Close', 'peracrm' ); ?></button></div><p class="text-sm" data-crm-portfolio-feedback></p></form></dialog>
              </section>

            </article>
*/ ?>

            <article class="crm-panel-surface crm-section crm-client-related crm-client-related--theme-portfolio" data-client-id="<?php echo esc_attr( (string) $client_id ); ?>" data-crm-theme-portfolio<?php peracrm_client_panel_attributes('theme_portfolio', $hidden_panels); ?>>
              <header class="crm-section__header">
                <div class="crm-section__heading-group">
                  <h3 class="crm-section__title"><?php esc_html_e( 'Theme portfolio', 'peracrm' ); ?></h3>
                  <p class="crm-section__description"><?php esc_html_e( 'Manage a second standalone portfolio fed from theme property offers.', 'peracrm' ); ?></p>
                </div>
              <?php peracrm_client_panel_dismiss('theme_portfolio'); ?>
              </header>
              <section class="crm-client-subsection crm-linked-workspace" data-client-id="<?php echo esc_attr( (string) $client_id ); ?>">
                <div class="crm-linked-workspace__add">
                  <h5><?php esc_html_e( 'Select property', 'peracrm' ); ?></h5>
                  <form class="crm-form-stack" data-crm-theme-portfolio-add-form>
                    <div class="crm-property-search" data-crm-property-search>
                      <label><?php esc_html_e( 'Project', 'peracrm' ); ?><input type="text" data-crm-property-query placeholder="<?php echo esc_attr__( 'Search project name', 'peracrm' ); ?>" autocomplete="off" /></label>
                      <input type="hidden" name="property_id" data-crm-property-id required />
                      <div class="crm-property-search-results" data-crm-property-results hidden></div>
                      <p class="text-sm" data-crm-property-feedback><?php esc_html_e( 'Type at least 2 letters and choose a project.', 'peracrm' ); ?></p>
                    </div>
                    <div class="crm-linked-workspace__toolbar crm-action-group">
                      <button type="submit" class="btn btn--solid btn--blue"><?php esc_html_e( 'Add property', 'peracrm' ); ?></button>
                    </div>
                  </form>
                </div>

                <div class="crm-linked-workspace__portfolio-tools" data-crm-theme-portfolio-output>
                  <div class="crm-linked-workspace__portfolio-url"><label><?php esc_html_e( 'Portfolio URL', 'peracrm' ); ?><input type="text" readonly data-crm-theme-portfolio-url data-crm-theme-portfolio-url-full="<?php echo esc_attr( $theme_portfolio_url ); ?>" value="<?php echo esc_attr( $theme_portfolio_url_display ); ?>" title="<?php echo esc_attr( $theme_portfolio_url ); ?>" /></label></div>
                  <div class="crm-linked-workspace__portfolio-actions crm-action-group">
                    <a class="btn btn--ghost btn--blue crm-linked-workspace__portfolio-open-link crm-icon-btn" data-crm-theme-portfolio-open-link href="<?php echo esc_url( '' !== $theme_portfolio_url ? $theme_portfolio_url : '#' ); ?>" target="_blank" rel="noopener noreferrer" aria-label="<?php esc_attr_e( 'Open portfolio URL in new tab', 'peracrm' ); ?>" title="<?php esc_attr_e( 'Open portfolio URL in new tab', 'peracrm' ); ?>" <?php echo '' !== $theme_portfolio_url ? '' : 'hidden aria-hidden="true" tabindex="-1"'; ?>>
                      <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path fill="currentColor" d="M14 3h7v7h-2V6.41l-9.29 9.3-1.42-1.42 9.3-9.29H14V3Zm5 16V12h2v9H3V3h9v2H5v14h14Z"></path></svg>
                    </a>
                    <button type="button" class="btn btn--ghost btn--blue crm-icon-btn" data-crm-theme-portfolio-copy aria-label="<?php esc_attr_e( 'Copy portfolio URL', 'peracrm' ); ?>" title="<?php esc_attr_e( 'Copy portfolio URL', 'peracrm' ); ?>">
                      <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path fill="currentColor" d="M16 1H6a2 2 0 0 0-2 2v12h2V3h10V1Zm3 4H10a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h9a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2Zm0 16H10V7h9v14Z"></path></svg>
                    </button>
                    <button type="button" class="btn btn--solid btn--blue" data-crm-theme-portfolio-create <?php echo '' === $theme_portfolio_url ? '' : 'hidden'; ?>><?php esc_html_e( 'Create portfolio', 'peracrm' ); ?></button>
                    <button type="button" class="btn btn--ghost btn--blue" data-crm-theme-portfolio-refresh <?php echo '' !== $theme_portfolio_url ? '' : 'hidden'; ?>><?php esc_html_e( 'Update URL', 'peracrm' ); ?></button>
                  </div>
                  <small class="text-sm crm-linked-workspace__portfolio-meta" data-crm-theme-portfolio-updated><?php echo esc_html( '' !== $theme_portfolio_updated ? sprintf( __( 'Updated: %s', 'peracrm' ), $theme_portfolio_updated ) : '' ); ?></small>
                  <small class="crm-inline-status" data-crm-theme-portfolio-feedback aria-live="polite"></small>
                </div>

                <section class="crm-linked-workspace__relation" data-crm-view-scope>
                  <div class="crm-inline-form crm-inline-form--between crm-linked-workspace__relation-head">
                    <h5><?php esc_html_e( 'Offers in this portfolio', 'peracrm' ); ?></h5>
                    <?php if ( ! empty( $theme_portfolio_offers ) ) : ?>
                      <div class="crm-view-toggle crm-view-toggle--secondary peracrm-theme-portfolio-offers-toggle" data-crm-view-toggle data-storage-key="<?php echo esc_attr( 'peracrm_theme_portfolio_offers_view_' . (string) $client_id ); ?>" data-default-desktop="cards" data-default-mobile="cards">
                        <button type="button" class="btn btn--solid btn--blue" data-view="cards" aria-pressed="true"><?php esc_html_e( 'Card', 'peracrm' ); ?></button>
                        <button type="button" class="btn btn--ghost" data-view="table" aria-pressed="false"><?php esc_html_e( 'Table', 'peracrm' ); ?></button>
                      </div>
                    <?php endif; ?>
                  </div>
                  <?php if ( empty( $theme_portfolio_offers ) ) : ?>
                    <p><?php esc_html_e( 'No offers found for selected properties.', 'peracrm' ); ?></p>
                  <?php else : ?>
                    <?php
                    $offer_property_labels = array_column( $theme_portfolio_properties, 'label', 'property_id' );
                    $render_offer_property_title = static function ( int $property_id ) use ( $offer_property_labels ): void {
                      $label = (string) ( $offer_property_labels[ $property_id ] ?? '' );
                      $title = '' !== $label ? $label : sprintf( __( 'Property #%d', 'peracrm' ), $property_id );
                      $url = $property_id > 0 ? pera_crm_client_view_with_target_blog( static function () use ( $property_id ): string {
                        return (string) get_permalink( $property_id );
                      } ) : '';
                      ?>
                      <?php if ( '' !== $url ) : ?>
                        <a class="crm-linked-property-link" href="<?php echo esc_url( $url ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $title ); ?></a>
                      <?php else : ?>
                        <span class="crm-linked-property-link"><?php echo esc_html( $title ); ?></span>
                      <?php endif; ?>
                      <?php
                    };
                    ?>
                    <div class="peracrm-theme-portfolio-offers-views">
                      <div data-crm-view="cards">
                        <ul class="crm-list peracrm-linked-properties-grid">
                          <?php foreach ( $theme_portfolio_offers as $offer_row ) :
                            $offer_property_id = (int) ( $offer_row['property_id'] ?? 0 );
                            $offer_preview = pera_crm_client_view_property_preview( $offer_property_id );
                            $offer_thumbnail = (string) ( $offer_preview['thumbnail'] ?? '' );
                          ?>
                          <li class="peracrm-linked-properties-grid__item">
                            <div class="crm-linked-property-row__header"><?php if ( '' !== $offer_thumbnail ) : ?><img class="peracrm-theme-portfolio-offer-thumbnail" src="<?php echo esc_url( $offer_thumbnail ); ?>" width="56" height="56" alt="" loading="lazy" decoding="async"><?php endif; ?><?php $render_offer_property_title( $offer_property_id ); ?><button type="button" class="btn btn--ghost btn--blue peracrm-linked-property-unlink-btn crm-icon-btn" data-crm-theme-portfolio-remove data-property-id="<?php echo esc_attr( (string) $offer_property_id ); ?>" aria-label="<?php esc_attr_e( 'Remove property', 'peracrm' ); ?>"><svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><use href="#icon-broken-chain"></use></svg></button></div>
                            <div class="crm-portfolio-facts-summary" aria-label="<?php esc_attr_e( 'Theme offer facts summary', 'peracrm' ); ?>">
                              <p class="crm-portfolio-facts-summary__line"><span class="crm-portfolio-facts-summary__label"><?php esc_html_e( 'Type', 'peracrm' ); ?></span> <?php echo esc_html( (string) ( $offer_row['offer_type'] ?? '—' ) ); ?> <span aria-hidden="true">•</span> <span class="crm-portfolio-facts-summary__label"><?php esc_html_e( 'Floor', 'peracrm' ); ?></span> <?php echo esc_html( (string) ( $offer_row['floor'] ?? '—' ) ); ?></p>
                              <p class="crm-portfolio-facts-summary__line"><?php echo esc_html( '' !== (string) ( $offer_row['net_size'] ?? '' ) ? (string) $offer_row['net_size'] . 'm²' : '—' ); ?> / <?php echo esc_html( '' !== (string) ( $offer_row['gross_size'] ?? '' ) ? (string) $offer_row['gross_size'] . 'm²' : '—' ); ?> <span aria-hidden="true">•</span> <?php echo esc_html( $format_price_or_dash( (string) ( $offer_row['list_price'] ?? '' ) ) ); ?> / <?php echo esc_html( $format_price_or_dash( (string) ( $offer_row['cash_price'] ?? '' ) ) ); ?></p>
                              <?php if ( '' !== (string) ( $offer_row['notes'] ?? '' ) ) : ?>
                              <p class="crm-portfolio-facts-summary__line"><?php echo esc_html( (string) $offer_row['notes'] ); ?></p>
                              <?php endif; ?>
                            </div>
                          </li>
                          <?php endforeach; ?>
                        </ul>
                      </div>
                      <div class="is-hidden" data-crm-view="table">
                        <div class="crm-table-wrap crm-table-wrap--primitive">
                          <table class="crm-table peracrm-theme-portfolio-offers-table">
                            <thead>
                              <tr>
                                <th><?php esc_html_e( 'Project / Property', 'peracrm' ); ?></th>
                                <th><?php esc_html_e( 'Type', 'peracrm' ); ?></th>
                                <th><?php esc_html_e( 'Floor', 'peracrm' ); ?></th>
                                <th><?php esc_html_e( 'Net', 'peracrm' ); ?></th>
                                <th><?php esc_html_e( 'Gross', 'peracrm' ); ?></th>
                                <th><?php esc_html_e( 'List price', 'peracrm' ); ?></th>
                                <th><?php esc_html_e( 'Cash price', 'peracrm' ); ?></th>
                                <th class="peracrm-theme-portfolio-offers-table__notes-head"><?php esc_html_e( 'Notes', 'peracrm' ); ?></th>
                                <th><?php esc_html_e( 'Action', 'peracrm' ); ?></th>
                              </tr>
                            </thead>
                            <tbody>
                              <?php foreach ( $theme_portfolio_offers as $offer_row ) :
                                $offer_property_id = (int) ( $offer_row['property_id'] ?? 0 );
                              ?>
                              <tr>
                                <td class="crm-table__cell--primary"><?php $render_offer_property_title( $offer_property_id ); ?></td>
                                <td><?php echo esc_html( (string) ( $offer_row['offer_type'] ?? '—' ) ); ?></td>
                                <td><?php echo esc_html( (string) ( $offer_row['floor'] ?? '—' ) ); ?></td>
                                <td><?php echo esc_html( '' !== (string) ( $offer_row['net_size'] ?? '' ) ? (string) $offer_row['net_size'] . 'm²' : '—' ); ?></td>
                                <td><?php echo esc_html( '' !== (string) ( $offer_row['gross_size'] ?? '' ) ? (string) $offer_row['gross_size'] . 'm²' : '—' ); ?></td>
                                <td><?php echo esc_html( $format_price_or_dash( (string) ( $offer_row['list_price'] ?? '' ) ) ); ?></td>
                                <td><?php echo esc_html( $format_price_or_dash( (string) ( $offer_row['cash_price'] ?? '' ) ) ); ?></td>
                                <td class="peracrm-theme-portfolio-offers-table__notes">
                                  <?php if ( '' !== (string) ( $offer_row['notes'] ?? '' ) ) : ?>
                                    <details class="peracrm-theme-portfolio-offers-note">
                                      <summary class="btn btn--ghost btn--blue crm-icon-btn peracrm-theme-portfolio-offers-note__trigger" aria-label="<?php esc_attr_e( 'View offer notes', 'peracrm' ); ?>" title="<?php esc_attr_e( 'View offer notes', 'peracrm' ); ?>">
                                        <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path fill="currentColor" d="M4 4h16v11H7l-3 3V4Zm2 2v7.17L6.17 13H18V6H6Zm2 2h8v2H8V8Zm0 3h5v2H8v-2Z"></path></svg>
                                        <span class="screen-reader-text"><?php esc_html_e( 'Show notes', 'peracrm' ); ?></span>
                                      </summary>
                                      <div class="peracrm-theme-portfolio-offers-note__panel"><?php echo nl2br( esc_html( (string) $offer_row['notes'] ) ); ?></div>
                                    </details>
                                  <?php else : ?>
                                    <span class="peracrm-theme-portfolio-offers-note__empty" aria-hidden="true">—</span>
                                  <?php endif; ?>
                                </td>
                                <td class="crm-table__cell--actions"><button type="button" class="btn btn--ghost btn--blue peracrm-linked-property-unlink-btn crm-icon-btn" data-crm-theme-portfolio-remove data-property-id="<?php echo esc_attr( (string) $offer_property_id ); ?>" aria-label="<?php esc_attr_e( 'Remove property', 'peracrm' ); ?>"><svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><use href="#icon-broken-chain"></use></svg></button></td>
                              </tr>
                              <?php endforeach; ?>
                            </tbody>
                          </table>
                        </div>
                      </div>
                    </div>

                  <?php endif; ?>
                </section>
              </section>
            </article>

            <section class="crm-panel-surface crm-section crm-client-timeline" data-crm-panel="timeline">
              <header class="crm-section__header">
                <div class="crm-section__heading-group">
                  <h3 class="crm-section__title"><?php esc_html_e( 'Activity and timeline', 'peracrm' ); ?></h3>
                </div>
                <div class="crm-section__actions crm-client-timeline__filters">
                  <?php foreach ( array( 'all' => 'All', 'activity' => 'Activity', 'notes' => 'Notes', 'reminders' => 'Reminders', 'appointments' => __( 'Appointments', 'peracrm' ) ) as $key => $label ) : $url = add_query_arg( 'peracrm_timeline', $key, $frontend_url ); ?>
                    <a class="crm-chip <?php echo esc_attr( $timeline_filter === $key ? 'crm-chip--selected' : 'crm-chip--neutral' ); ?>" href="<?php echo esc_url( $url ); ?>" data-crm-timeline-filter="<?php echo esc_attr( $key ); ?>"<?php if ( $timeline_filter === $key ) : ?> aria-current="true"<?php endif; ?>><?php echo esc_html( $label ); ?></a>
                  <?php endforeach; ?>
                </div>
              </header>
              <p class="crm-section__description" data-crm-timeline-status role="status" aria-live="polite" hidden data-loading="<?php echo esc_attr__( 'Loading timeline…', 'peracrm' ); ?>" data-error="<?php echo esc_attr__( 'Unable to load the timeline. Please try again.', 'peracrm' ); ?>"></p>
              <div class="crm-section__body">
                <div class="archive-hero-desc" data-collapsed="true">
                  <div id="crm-client-timeline-content" class="archive-hero-desc__content">
                    <ul class="crm-activity-list crm-client-timeline__list">
                    <?php if ( empty( $timeline_items ) ) : ?>
                      <li class="crm-activity-list__item"><?php esc_html_e( 'No timeline items yet.', 'peracrm' ); ?></li>
                    <?php else : foreach ( $timeline_items as $item ) : $item_type_label = (string) ( $item['type_label'] ?? ( $item['type'] ?? '' ) ); $item_time = is_array( $item['time'] ?? null ) ? (array) $item['time'] : array( 'relative' => '', 'title' => '' ); $item_meta_line = (string) ( $item['meta_line'] ?? '' ); ?>
                      <li class="crm-activity-list__item crm-client-timeline__item">
                        <div class="crm-activity-list__meta">
                          <span class="crm-chip crm-chip--neutral"><?php echo esc_html( $item_type_label ); ?></span>
                          <?php if ( ! empty( $item_time['relative'] ) ) : ?><span class="crm-client-timeline__time" title="<?php echo esc_attr( (string) ( $item_time['title'] ?? '' ) ); ?>"><?php echo esc_html( (string) $item_time['relative'] ); ?></span><?php endif; ?>
                        </div>
                        <p class="crm-activity-list__summary"><strong><?php echo esc_html( (string) ( $item['title'] ?? '' ) ); ?></strong></p>
                        <?php if ( ! empty( $item['detail'] ) ) : ?><span class="crm-client-timeline__detail"><?php echo esc_html( (string) $item['detail'] ); ?></span><?php endif; ?>
                        <?php if ( ! empty( $item['details_html'] ) ) : ?><div class="crm-client-timeline__details peracrm-timeline-detail peracrm-timeline-detail--structured"><?php echo wp_kses_post( (string) $item['details_html'] ); ?></div><?php endif; ?>
                        <?php if ( '' !== $item_meta_line ) : ?><span class="crm-client-timeline__meta"><?php echo esc_html( $item_meta_line ); ?></span><?php endif; ?>
                      </li>
                    <?php endforeach; endif; ?>
                    </ul>
                  </div>
                  <button type="button" class="btn btn--ghost btn--blue mini-btn archive-hero-desc__toggle" aria-expanded="false" aria-controls="crm-client-timeline-content" data-label-more="<?php echo esc_attr__( 'See more', 'peracrm' ); ?>" data-label-less="<?php echo esc_attr__( 'See less', 'peracrm' ); ?>"><?php esc_html_e( 'See more', 'peracrm' ); ?></button>
                </div>
              </div>
            </section>

        <div data-crm-panel-slot="deals">
        <?php if (isset(peracrm_client_panels_eligible($profile, $party)['deals'])) : ?>
            <article class="crm-panel-surface crm-section crm-client-deals" data-crm-panel="deals"<?php peracrm_client_panel_attributes('deals', $hidden_panels); ?>>
              <header class="crm-section__header">
                <div class="crm-section__heading-group">
                  <h3 class="crm-section__title"><?php esc_html_e( 'Deals', 'peracrm' ); ?></h3>
                  <p class="crm-section__description"><?php echo esc_html( 'update' === $deal_form_mode ? __( 'Update the selected deal without losing the surrounding client context.', 'peracrm' ) : __( 'Create and stage a deal from the existing client workflow.', 'peracrm' ) ); ?></p>
                </div>
              <?php peracrm_client_panel_dismiss('deals'); ?>
              </header>
              <div class="crm-section__body">
                <section class="crm-client-subsection crm-client-subsection--deal-workspace">
                  <div class="crm-form-workspace__intro crm-form-workspace__intro--embedded">
                    <h4><?php esc_html_e( 'Deal workspace', 'peracrm' ); ?></h4>
                  </div>
                  <ul class="crm-row-list crm-deals-list">
                    <?php if ( empty( $deals ) ) : ?><li class="crm-row-list__item crm-row-list__item--empty"><p><?php esc_html_e( 'No deals yet.', 'peracrm' ); ?></p></li><?php endif; ?>
                    <?php foreach ( $deals as $deal ) : $deal_id = (int) ( $deal['id'] ?? 0 ); $deal_title = (string) ( $deal['title'] ?? '' ); $deal_stage = (string) ( $deal_stage_options[ $deal['stage'] ?? '' ] ?? ( $deal['stage'] ?? '' ) ); $deal_property_id = (int) ( $deal['primary_property_id'] ?? 0 ); $deal_currency = strtoupper( sanitize_text_field( (string) ( $deal['currency'] ?? 'USD' ) ) ); $deal_value_raw = $deal['deal_value'] ?? ''; $deal_value = is_numeric( $deal_value_raw ) ? number_format_i18n( (float) $deal_value_raw, 0 ) : ''; ?>
                    <li class="crm-row-list__item"><div class="crm-row-list__content"><div class="crm-row-list__header"><h5 class="crm-row-list__title"><?php echo esc_html( $deal_title ); ?></h5><span class="crm-chip crm-chip--status"><?php echo esc_html( $deal_stage ); ?></span></div><div class="crm-row-list__meta"><span class="crm-row-list__meta-line"><?php echo esc_html( sprintf( __( 'Property ID: %d', 'peracrm' ), $deal_property_id ) ); ?></span><span class="crm-row-list__meta-line"><?php echo esc_html( sprintf( __( 'Value: %1$s %2$s', 'peracrm' ), '' !== $deal_value ? $deal_value : '—', $deal_currency ) ); ?></span></div></div><div class="crm-row-list__aside"><a class="btn btn--ghost btn--blue" href="<?php echo esc_url( add_query_arg( 'deal_id', $deal_id, $frontend_url ) ); ?>"><?php esc_html_e( 'Edit', 'peracrm' ); ?></a><?php if ( $can_delete_deals ) : ?><form method="post" action="<?php echo esc_url( home_url( '/wp-admin/admin-post.php' ) ); ?>" onsubmit="return window.confirm('<?php echo esc_js( __( 'Delete this deal?', 'peracrm' ) ); ?>');"><input type="hidden" name="action" value="peracrm_delete_deal" /><input type="hidden" name="peracrm_deal_nonce" value="<?php echo esc_attr( wp_create_nonce( 'peracrm_delete_deal' ) ); ?>" /><input type="hidden" name="peracrm_deal_submit" value="1" /><input type="hidden" name="peracrm_client_id" value="<?php echo esc_attr( (string) $client_id ); ?>" /><input type="hidden" name="deal_id" value="<?php echo esc_attr( (string) $deal_id ); ?>" /><input type="hidden" name="peracrm_redirect" value="<?php echo esc_url( $frontend_url ); ?>" /><button type="submit" class="btn btn--ghost btn--red"><?php esc_html_e( 'Delete', 'peracrm' ); ?></button></form><?php endif; ?></div></li>
                    <?php endforeach; ?>
                  </ul>
                  <form method="post" action="<?php echo esc_url( home_url( '/wp-admin/admin-post.php' ) ); ?>" class="crm-form-stack crm-deals-form crm-form-workspace__form" data-crm-ajax-form="deal"><input type="hidden" name="action" value="<?php echo esc_attr( 'update' === $deal_form_mode ? 'peracrm_update_deal' : 'peracrm_create_deal' ); ?>" /><input type="hidden" name="peracrm_deal_nonce" value="<?php echo esc_attr( wp_create_nonce( 'update' === $deal_form_mode ? 'peracrm_update_deal' : 'peracrm_create_deal' ) ); ?>" /><input type="hidden" name="peracrm_deal_submit" value="1" /><input type="hidden" name="peracrm_client_id" value="<?php echo esc_attr( (string) $client_id ); ?>" /><input type="hidden" name="peracrm_redirect" value="<?php echo esc_url( $frontend_url ); ?>" /><?php if ( 'update' === $deal_form_mode && is_array( $editing_deal ) ) : ?><input type="hidden" name="deal_id" value="<?php echo esc_attr( (string) ( (int) ( $editing_deal['id'] ?? 0 ) ) ); ?>" /><?php endif; ?><div class="crm-form-workspace__meta"><div class="crm-meta-line"><span><strong><?php esc_html_e( 'Mode:', 'peracrm' ); ?></strong> <?php echo esc_html( 'update' === $deal_form_mode ? __( 'Edit existing deal', 'peracrm' ) : __( 'Create new deal', 'peracrm' ) ); ?></span><span><strong><?php esc_html_e( 'Required:', 'peracrm' ); ?></strong> <?php esc_html_e( 'Title', 'peracrm' ); ?></span></div></div><section class="crm-panel-surface crm-section crm-form-section" aria-labelledby="crm-deal-basics-heading"><header class="crm-section__header"><div class="crm-section__heading-group"><h5 id="crm-deal-basics-heading" class="crm-section__title"><?php esc_html_e( 'Deal basics', 'peracrm' ); ?></h5><p class="crm-section__description"><?php esc_html_e( 'Define the deal identity, current stage, and linked primary property.', 'peracrm' ); ?></p></div></header><div class="crm-section__body"><div class="crm-deals-grid"><label><?php esc_html_e( 'Title', 'peracrm' ); ?><input type="text" name="title" value="<?php echo esc_attr( (string) ( $editing_deal['title'] ?? '' ) ); ?>" required /></label><label><?php esc_html_e( 'Stage', 'peracrm' ); ?><select name="stage"><?php foreach ( $deal_stage_options as $value => $label ) : ?><option value="<?php echo esc_attr( (string) $value ); ?>" <?php selected( (string) ( $editing_deal['stage'] ?? 'reservation_taken' ), (string) $value ); ?>><?php echo esc_html( (string) $label ); ?></option><?php endforeach; ?></select></label><label><?php esc_html_e( 'Primary property ID', 'peracrm' ); ?><input type="number" min="0" name="primary_property_id" value="<?php echo esc_attr( (string) ( $editing_deal['primary_property_id'] ?? '' ) ); ?>" /></label></div></div></section><section class="crm-panel-surface crm-section crm-form-section" aria-labelledby="crm-deal-commercial-heading"><header class="crm-section__header"><div class="crm-section__heading-group"><h5 id="crm-deal-commercial-heading" class="crm-section__title"><?php esc_html_e( 'Commercial details', 'peracrm' ); ?></h5><p class="crm-section__description"><?php esc_html_e( 'Capture the current deal value and currency without mixing this with list actions above.', 'peracrm' ); ?></p></div></header><div class="crm-section__body"><label><?php esc_html_e( 'Deal value', 'peracrm' ); ?><div class="crm-deal-value-row"><div class="crm-deal-value-input"><input type="number" step="0.01" min="0" name="deal_value" value="<?php echo esc_attr( (string) ( $editing_deal['deal_value'] ?? '' ) ); ?>" /></div><div class="crm-deal-currency"><select name="currency" aria-label="<?php esc_attr_e( 'Currency', 'peracrm' ); ?>"><?php foreach ( array( 'USD', 'EUR', 'GBP', 'TRY' ) as $currency_option ) : ?><option value="<?php echo esc_attr( $currency_option ); ?>" <?php selected( strtoupper( (string) ( $editing_deal['currency'] ?? 'USD' ) ), $currency_option ); ?>><?php echo esc_html( $currency_option ); ?></option><?php endforeach; ?></select></div></div></label></div></section><div class="crm-form-workspace__footer crm-form-workspace__footer--embedded"><div class="crm-meta-line"><span><?php esc_html_e( 'Existing list actions remain available above the form.', 'peracrm' ); ?></span></div><div class="crm-action-group crm-action-group--form"><button type="submit" class="btn btn--solid btn--blue crm-action-group__item crm-action-group__item--primary"><?php echo esc_html( 'update' === $deal_form_mode ? __( 'Update deal', 'peracrm' ) : __( 'Create deal', 'peracrm' ) ); ?></button></div></div></form>
                </section>
              </div>
            </article>
        <?php endif; ?>
        </div>

        <?php if ( peracrm_campaigns_staff_can('peracrm_manage_subscribers') || $can_delete_client || $can_set_dormant ) : ?>
        <div class="crm-client-bottom-panels">
          <?php peracrm_frontend_render_partial('client-mailing-panel', ['client_id'=>$client_id]); ?>
        <?php if ( $can_delete_client || $can_set_dormant ) : ?>
        <article class="crm-panel-surface crm-section crm-client-assigned-advisor" data-crm-panel="advisor">
          <header class="crm-section__header"><div class="crm-section__heading-group"><h3 class="crm-section__title"><?php esc_html_e( 'Assigned advisor', 'peracrm' ); ?></h3></div></header>
          <div class="crm-section__body">
              <?php if ( function_exists( 'peracrm_render_assigned_advisor_box' ) ) : ?>
                <?php peracrm_render_assigned_advisor_box( $client_id, array( 'context' => 'frontend', 'redirect' => $frontend_url ) ); ?>
              <?php endif; ?>
          </div>
        </article>
        <?php endif; ?>
        </div><!-- /.crm-client-bottom-panels -->
        <?php endif; ?>
        </div><!-- /.crm-client-detail-layout -->

        <?php if ( function_exists( 'peracrm_whatsapp_render_client_conversation' ) ) { peracrm_whatsapp_render_client_conversation( $client_id ); } ?>
        <?php require PERACRM_INC . '/views/partials/manage-panels.php'; ?>
        <?php if ( $can_delete_client || $can_set_dormant ) : ?>
          <div class="crm-client-danger-actions">
            <button type="button" class="btn btn--ghost <?php echo $can_delete_client ? 'btn--red' : 'btn--blue'; ?> crm-danger-zone__trigger" data-crm-danger-open="crm-client-danger-dialog"><?php echo esc_html( $danger_trigger_label ); ?></button>
          <dialog class="crm-danger-dialog" id="crm-client-danger-dialog" aria-labelledby="crm-danger-title-<?php echo esc_attr( (string) $client_id ); ?>"><h4 id="crm-danger-title-<?php echo esc_attr( (string) $client_id ); ?>"><?php echo esc_html( $danger_dialog_title ); ?></h4><p><?php echo esc_html( $danger_dialog_copy ); ?></p><div class="crm-danger-dialog__actions"><?php if ( $can_delete_client ) : ?><form method="post" action="<?php echo esc_url( home_url( '/wp-admin/admin-post.php' ) ); ?>"><?php wp_nonce_field( 'peracrm_delete_client', 'peracrm_delete_client_nonce' ); ?><input type="hidden" name="action" value="peracrm_delete_client" /><input type="hidden" name="peracrm_client_id" value="<?php echo esc_attr( (string) $client_id ); ?>" /><input type="hidden" name="peracrm_redirect" value="<?php echo esc_url( $delete_redirect_url ); ?>" /><button type="submit" class="btn btn--solid btn--red"><?php esc_html_e( 'Yes (Delete)', 'peracrm' ); ?></button></form><?php endif; ?><?php if ( $can_set_dormant ) : ?>
            <form method="post" action="<?php echo esc_url( home_url( '/wp-admin/admin-post.php' ) ); ?>">
              <?php wp_nonce_field( 'peracrm_save_party_status' ); ?>
              <input type="hidden" name="action" value="peracrm_save_party_status" />
              <input type="hidden" name="peracrm_client_id" value="<?php echo esc_attr( (string) $client_id ); ?>" />
              <input type="hidden" name="peracrm_redirect" value="<?php echo esc_url( $frontend_url ); ?>" />
              <input type="hidden" name="form_context" value="status" />
              <input type="hidden" name="lead_pipeline_stage" value="<?php echo esc_attr( $lead_pipeline_stage_key ); ?>" />
              <input type="hidden" name="engagement_state" value="dormant" />
              <input type="hidden" name="disposition" value="<?php echo esc_attr( (string) ( $party['disposition'] ?? 'none' ) ); ?>" />
              <input type="hidden" name="peracrm_client_type" value="<?php echo esc_attr( $client_type_value ); ?>" />
              <button type="submit" class="btn btn--ghost btn--blue"><?php esc_html_e( 'Make it dormant', 'peracrm' ); ?></button>
            </form>
          <?php endif; ?><button type="button" class="btn btn--ghost btn--blue" data-crm-danger-close="crm-client-danger-dialog"><?php esc_html_e( 'No (Close)', 'peracrm' ); ?></button></div></dialog>
          </div>
        <?php endif; ?>
	  <?php endif; ?>
      </div>
      <?php if ( function_exists( 'peracrm_frontend_render_partial' ) ) { peracrm_frontend_render_partial( 'crm-side-nav', array( 'active_view' => 'clients' ) ); } ?>
	    </div>
	  </section>
</main>

<?php
peracrm_frontend_render_shell_footer();
