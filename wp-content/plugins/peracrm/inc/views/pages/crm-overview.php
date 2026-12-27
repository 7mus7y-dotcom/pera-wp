<?php
/**
 * Front-end CRM template.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$view         = sanitize_key( (string) get_query_var( 'pera_crm_view', 'overview' ) );
$current_page = max( 1, (int) get_query_var( 'paged', 1 ) );
$is_leads     = 'leads' === $view;
$is_tasks     = 'tasks' === $view;
$header_search_term = isset( $_GET['crm_client_search'] ) ? trim( sanitize_text_field( wp_unslash( (string) $_GET['crm_client_search'] ) ) ) : '';
$is_header_search   = $is_leads && '' !== $header_search_term;
$clients_type_view = isset( $_GET['type'] ) ? sanitize_key( wp_unslash( (string) $_GET['type'] ) ) : 'leads'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
$clients_type_view = in_array( $clients_type_view, array( 'leads', 'clients', 'inactive', 'agent' ), true ) ? $clients_type_view : 'leads';
$client_group = isset( $_GET['client_group'] ) ? sanitize_key( wp_unslash( (string) $_GET['client_group'] ) ) : 'buyers'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
$client_group_options = array(
	'buyers'   => __( 'Buyers', 'peracrm' ),
	'seller'   => __( 'Seller', 'peracrm' ),
	'landlord' => __( 'Landlord', 'peracrm' ),
	'agent'    => __( 'Agent', 'peracrm' ),
);
if ( ! isset( $client_group_options[ $client_group ] ) ) {
	$client_group = 'buyers';
}
if ( 'agent' === $clients_type_view && ! isset( $_GET['client_group'] ) ) {
	$client_group = 'agent';
}
$is_new72 = $is_leads && ! $is_header_search && 'leads' === $clients_type_view && isset( $_GET['filter'] ) && 'new72' === sanitize_key( wp_unslash( (string) $_GET['filter'] ) );
$derived_type_filter = 'clients' === $clients_type_view
	? 'client'
	: ( 'agent' === $clients_type_view ? 'agent' : 'lead' );
$requested_clients_view = isset( $_GET['clients_view'] ) ? sanitize_key( wp_unslash( (string) $_GET['clients_view'] ) ) : '';
$requested_clients_view = in_array( $requested_clients_view, array( 'table', 'cards' ), true ) ? $requested_clients_view : 'table';
$clients_is_cards_view  = 'cards' === $requested_clients_view;
$requested_tasks_view   = isset( $_GET['tasks_view'] ) ? sanitize_key( wp_unslash( (string) $_GET['tasks_view'] ) ) : '';
$requested_tasks_view   = in_array( $requested_tasks_view, array( 'table', 'cards' ), true ) ? $requested_tasks_view : 'table';
$tasks_is_cards_view    = 'cards' === $requested_tasks_view;

$crm_dashboard = function_exists( 'pera_crm_get_dashboard_data' )
	? pera_crm_get_dashboard_data()
	: array(
			'kpis'          => array(),
			'pipeline'      => array(),
			'pipeline_health' => array(),
			'activity'      => array(),
			'todays_tasks'  => array(),
			'overdue_tasks' => array(),
		'new_leads'     => array(),
		'notices'       => array( __( 'CRM data unavailable.', 'peracrm' ) ),
	);

$leads_data = $is_leads && function_exists( 'pera_crm_get_leads_view_data' )
	? pera_crm_get_leads_view_data( $current_page, 20, $derived_type_filter, $clients_type_view, $client_group )
	: array();

$tasks_data = $is_tasks && function_exists( 'pera_crm_get_tasks_view_data' )
	? pera_crm_get_tasks_view_data()
	: array();

$pipeline_health = is_array( $crm_dashboard['pipeline_health'] ?? null ) ? $crm_dashboard['pipeline_health'] : array();
$pipeline_health_links = array(
	'overdue_reminders' => home_url( '/crm/tasks/?filter=overdue' ),
	'due_today'         => home_url( '/crm/tasks/?filter=today' ),
	'new_leads_72h'     => home_url( '/crm/clients/?type=leads&filter=new72' ),
	'unassigne_open'    => home_url( '/crm/clients/?type=leads&filter=unassigned' ),
	'unassigned_open'   => home_url( '/crm/clients/?type=leads&filter=unassigned' ),
	'stale_open'        => home_url( '/crm/clients/?type=leads&filter=stale' ),
	'open_pipeline'     => home_url( '/crm/clients/?type=leads&filter=open_scope' ),
);
$activity      = is_array( $crm_dashboard['activity'] ?? null ) ? $crm_dashboard['activity'] : array();
$todays_tasks  = is_array( $crm_dashboard['todays_tasks'] ?? null ) ? $crm_dashboard['todays_tasks'] : array();
$overdue_tasks = is_array( $crm_dashboard['overdue_tasks'] ?? null ) ? $crm_dashboard['overdue_tasks'] : array();

$work_type_options = function_exists( 'peracrm_reminder_type_short_options' ) ? peracrm_reminder_type_short_options() : array();
$work_type_filter  = isset( $_GET['task_type'] ) ? sanitize_key( wp_unslash( (string) $_GET['task_type'] ) ) : '';
if ( ! isset( $work_type_options[ $work_type_filter ] ) ) {
    $work_type_filter = '';
}
if ( ! $is_tasks && ! $is_leads && '' !== $work_type_filter ) {
    $match_task_type = static function ( array $row ) use ( $work_type_filter ): bool {
        return peracrm_reminder_normalize_type( $row['task_type'] ?? '' ) === $work_type_filter;
    };
    $todays_tasks = array_values( array_filter( $todays_tasks, $match_task_type ) );
    $overdue_tasks = array_values( array_filter( $overdue_tasks, $match_task_type ) );
}

// Reuse compact CRM chips for task categories on Overview and the Tasks workspace.
// Query arguments are whitelisted by the caller; switching category must not
// discard the Tasks due-date scope or chosen view.
$render_work_type_filters = static function ( string $base_url, string $selected, array $types, array $preserved_args, string $accessible_label ): void {
    $links = array( '' => __( 'All', 'peracrm' ) ) + $types;
    ?>
    <nav class="crm-work-type-filters" aria-label="<?php echo esc_attr( $accessible_label ); ?>">
      <?php foreach ( $links as $type_key => $label ) :
        $url_args = $preserved_args;
        if ( '' !== $type_key ) {
            $url_args['task_type'] = $type_key;
        }
        $url = empty( $url_args ) ? $base_url : add_query_arg( $url_args, $base_url );
        $active = $selected === $type_key;
      ?>
        <a class="crm-chip crm-chip--xs crm-work-type-filter <?php echo esc_attr( $active ? 'crm-chip--selected' : 'crm-chip--neutral' ); ?>"
           href="<?php echo esc_url( $url ); ?>"<?php echo $active ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $label ); ?></a>
      <?php endforeach; ?>
    </nav>
    <?php
};

$new_leads     = is_array( $crm_dashboard['new_leads'] ?? null ) ? $crm_dashboard['new_leads'] : array();
$notices       = is_array( $crm_dashboard['notices'] ?? null ) ? $crm_dashboard['notices'] : array();

$crm_current_url    = home_url( wp_unslash( (string) ( $_SERVER['REQUEST_URI'] ?? '/crm/' ) ) );
$new_lead_url       = home_url( '/crm/new/' );
$new_leads_count    = ( ! $is_leads && ! $is_tasks && function_exists( 'pera_crm_count_new_leads_for_user' ) ) ? (int) pera_crm_count_new_leads_for_user( 0, 72 ) : 0;
$new_leads_url      = home_url( '/crm/clients/?type=leads&filter=new72' );
$strict_new_leads   = array();
$overview_task_cap  = 8;
$push_notice_key    = isset( $_GET['peracrm_push_notice'] ) ? sanitize_key( wp_unslash( (string) $_GET['peracrm_push_notice'] ) ) : '';
$push_notice_text   = '';

if ( 'test_push_sent' === $push_notice_key ) {
	$push_notice_text = __( 'Test push notification sent.', 'peracrm' );
} elseif ( 'test_push_failed' === $push_notice_key ) {
	$push_notice_text = __( 'Unable to send test push. Make sure push is enabled on this device.', 'peracrm' );
}

$stages = function_exists( 'pera_crm_get_pipeline_stages' ) ? pera_crm_get_pipeline_stages() : array();
$advisors = function_exists( 'pera_crm_get_pipeline_advisor_options' ) ? pera_crm_get_pipeline_advisor_options() : array();
$clients_new_leads_items = array();

if ( ! $is_leads && ! $is_tasks && function_exists( 'pera_crm_get_new_lead_ids_for_user' ) ) {
	$strict_new_lead_ids = array_map( 'intval', pera_crm_get_new_lead_ids_for_user( 0, 72 ) );
	$strict_new_lead_ids = array_values( array_filter( $strict_new_lead_ids ) );
	$strict_new_lead_ids = array_slice( $strict_new_lead_ids, 0, 10 );
	$strict_new_leads    = function_exists( 'pera_crm_hydrate_lead_rows_for_panel' )
		? pera_crm_hydrate_lead_rows_for_panel( $strict_new_lead_ids, 10 )
		: array();
}

if ( $is_leads && ! $is_header_search && ! $is_new72 && 'leads' === $clients_type_view && function_exists( 'pera_crm_get_new_lead_ids_for_user' ) ) {
	$new_lead_ids = array_map( 'intval', pera_crm_get_new_lead_ids_for_user( 0, 72 ) );
	$new_lead_ids = array_values( array_filter( $new_lead_ids ) );
	$new_lead_ids = array_slice( $new_lead_ids, 0, 8 );
	$clients_new_leads_items = function_exists( 'pera_crm_hydrate_lead_rows_for_panel' )
		? pera_crm_hydrate_lead_rows_for_panel( $new_lead_ids, 8 )
		: array();
}

$repeat_enquiries_items = ( ! $is_leads && ! $is_tasks && function_exists( 'peracrm_repeat_enquiries_get_pending' ) )
	? peracrm_repeat_enquiries_get_pending( 10 )
	: array();

$crm_active_view = ! $is_leads && ! $is_tasks ? 'overview' : ( $is_leads ? 'clients' : 'tasks' );

$build_overview_task_cards = static function ( array $tasks, int $cap ) {
	$has_more = count( $tasks ) > $cap;
	if ( $has_more ) {
		$tasks = array_slice( $tasks, 0, $cap - 1 );
	} else {
		$tasks = array_slice( $tasks, 0, $cap );
	}

	return array(
		'tasks'    => $tasks,
		'has_more' => $has_more,
	);
};

$render_overview_task_rows = static function ( array $tasks, string $empty_message, string $crm_current_url, string $variant = 'today' ) use ( $build_overview_task_cards, $overview_task_cap ) {
	$task_set = $build_overview_task_cards( $tasks, $overview_task_cap );
	$is_urgent = 'overdue' === $variant;
	$due_chip_class = $is_urgent ? 'crm-chip crm-chip--urgent' : 'crm-chip crm-chip--due-today';
	$row_class      = $is_urgent ? 'crm-row-list__item crm-row-list__item--urgent' : 'crm-row-list__item';

	if ( empty( $task_set['tasks'] ) ) {
		?>
		<p class="crm-overview-empty"><?php echo esc_html( $empty_message ); ?></p>
		<?php
		return;
	}
	?>
	<ul class="crm-row-list crm-overview-task-list">
		<?php foreach ( $task_set['tasks'] as $task ) : ?>
			<?php $task_status = sanitize_key( (string) ( $task['status'] ?? 'pending' ) ); ?>
			<li class="<?php echo esc_attr( $row_class ); ?>" data-crm-reminder-row data-reminder-id="<?php echo esc_attr( (string) absint( $task['reminder_id'] ?? 0 ) ); ?>">
				<div class="crm-row-list__content">
					<div class="crm-row-list__header">
						<h3 class="crm-row-list__title"><a href="<?php echo esc_url( home_url( '/crm/client/' . (int) $task['lead_id'] . '/' ) ); ?>"><?php echo esc_html( (string) ( $task['lead_name'] ?: __( 'Untitled lead', 'peracrm' ) ) ); ?></a></h3>
						<span class="<?php echo esc_attr( $due_chip_class ); ?>"><?php echo esc_html( (string) ( $task['due_date'] ?? '' ) ); ?></span>
					</div>
					<p class="crm-row-list__summary">
                        <?php
                        $work_type = function_exists( 'peracrm_reminder_normalize_type' ) ? peracrm_reminder_normalize_type( $task['task_type'] ?? '' ) : 'general_follow_up';
                        $work_types = function_exists( 'peracrm_reminder_type_short_options' ) ? peracrm_reminder_type_short_options() : array();
                        ?>
                        <span class="crm-chip crm-chip--neutral crm-overview-work-type"><?php echo esc_html( $work_types[ $work_type ] ?? __( 'Follow up', 'peracrm' ) ); ?></span>
						<?php echo esc_html( (string) ( $task['reminder_note'] ?? '' ) ); ?>
						<?php if ( ! empty( $task['has_note'] ) && ! empty( $task['note_preview'] ) ) : ?>
							<span class="crm-task-note-wrap" data-crm-note-wrap>
								<button
									type="button"
									class="pill crm-task-note-trigger"
									data-crm-note-trigger
									aria-expanded="false"
									aria-label="<?php echo esc_attr__( 'Show latest note', 'peracrm' ); ?>"
								>
									<span class="crm-task-note-trigger__icon" aria-hidden="true">📝</span>
									<span class="crm-task-note-trigger__label"><?php echo esc_html__( 'Has note', 'peracrm' ); ?></span>
								</button>
								<span class="crm-task-note-popover" data-crm-note-popover role="tooltip" hidden>
									<?php echo esc_html( (string) $task['note_preview'] ); ?>
								</span>
							</span>
						<?php endif; ?>
					</p>
				</div>
				<div class="crm-row-list__aside">
					<a class="btn btn--ghost <?php echo esc_attr( $is_urgent ? 'btn--red' : 'btn--blue' ); ?>" href="<?php echo esc_url( home_url( '/crm/client/' . (int) $task['lead_id'] . '/' ) ); ?>"><?php echo esc_html__( 'Open client', 'peracrm' ); ?></a>
					<?php if ( ! empty( $task['reminder_id'] ) && 'pending' === $task_status ) : ?>
						<form class="crm-task-action" method="post" action="<?php echo esc_url( home_url( '/wp-admin/admin-post.php' ) ); ?>" data-crm-reminder-action-form="1">
							<input type="hidden" name="action" value="peracrm_update_reminder_status">
							<input type="hidden" name="peracrm_reminder_id" value="<?php echo esc_attr( (string) absint( $task['reminder_id'] ) ); ?>">
							<input type="hidden" name="peracrm_status" value="done">
							<input type="hidden" name="peracrm_redirect" value="<?php echo esc_url( $crm_current_url ); ?>">
							<input type="hidden" name="peracrm_context" value="frontend">
							<?php wp_nonce_field( 'peracrm_update_reminder_status', 'peracrm_update_reminder_status_nonce' ); ?>
							<button type="submit" class="btn btn--solid btn--blue crm-task-done-btn"><?php echo esc_html__( 'Mark done', 'peracrm' ); ?></button>
						</form>
					<?php endif; ?>
				</div>
			</li>
		<?php endforeach; ?>
		<?php if ( $task_set['has_more'] ) : ?>
			<li class="crm-row-list__item crm-row-list__item--more">
				<div class="crm-row-list__content">
					<h3 class="crm-row-list__title"><?php echo esc_html__( 'More work waiting', 'peracrm' ); ?></h3>
					<p class="crm-row-list__summary"><?php echo esc_html__( 'Open the full task workspace to review the remaining reminders and assignments.', 'peracrm' ); ?></p>
				</div>
				<div class="crm-row-list__aside">
					<a class="btn btn--ghost btn--blue" href="<?php echo esc_url( home_url( '/crm/tasks/' ) ); ?>"><?php echo esc_html__( 'View all tasks', 'peracrm' ); ?></a>
				</div>
			</li>
		<?php endif; ?>
	</ul>
	<?php
};

peracrm_frontend_render_shell_header();
?>

<main id="primary" class="site-main crm-page crm-page--<?php echo esc_attr( $is_leads ? 'leads' : ( $is_tasks ? 'tasks' : 'overview' ) ); ?>">
  <?php
  $header_title = $is_new72 ? __( 'New leads', 'peracrm' ) : ( $is_header_search ? sprintf( __( 'Search results for ‘%s’', 'peracrm' ), $header_search_term ) : ( $is_leads ? ( $clients_type_view === 'clients' ? __( 'Clients', 'peracrm' ) : ( $clients_type_view === 'inactive' ? __( 'Inactive records', 'peracrm' ) : ( $clients_type_view === 'agent' ? __( 'Agents', 'peracrm' ) : __( 'Leads', 'peracrm' ) ) ) ) : ( $is_tasks ? __( 'Tasks', 'peracrm' ) : __( 'CRM overview', 'peracrm' ) ) ) );
  $header_description = $is_new72 ? __( 'Leads created within the last 72 hours.', 'peracrm' ) : ( $is_header_search ? ( ! empty( $leads_data['is_short_search'] ) ? __( 'Enter at least two characters to search CRM records.', 'peracrm' ) : __( 'Matching permitted CRM records by name, email, phone or record ID.', 'peracrm' ) ) : ( $is_leads ? __( 'Manage lead and client records without hero-framed filters.', 'peracrm' ) : ( $is_tasks ? __( 'Track open reminders and due work in a compact workspace shell.', 'peracrm' ) : __( 'Staff workspace for daily pipeline, workload, and account visibility.', 'peracrm' ) ) ) );
  $header_meta = $is_new72 ? sprintf( __( '%d recent leads', 'peracrm' ), (int) ( $leads_data['total'] ?? 0 ) ) : ( $is_header_search ? sprintf( __( '%d matching records', 'peracrm' ), (int) ( $leads_data['total'] ?? 0 ) ) : ( $is_leads ? sprintf( __( '%d total records', 'peracrm' ), (int) ( $leads_data['total'] ?? 0 ) ) : ( $is_tasks ? sprintf( __( '%d open tasks', 'peracrm' ), count( is_array( $tasks_data['all'] ?? null ) ? $tasks_data['all'] : array() ) ) : __( 'Operational workspace', 'peracrm' ) ) ) );
  $header_actions = array();
  if ( $is_header_search ) {
	  $header_actions[] = array(
		  'label' => __( 'Clear search', 'peracrm' ),
		  'url'   => home_url( '/crm/clients/' ),
		  'class' => 'btn btn--ghost btn--blue',
		  'type'  => 'secondary',
	  );
  } elseif ( $is_leads || ! $is_tasks ) {
	  $header_actions[] = array(
		  'label' => __( 'Create lead', 'peracrm' ),
		  'url'   => $new_lead_url,
		  'class' => 'btn btn--solid btn--blue',
		  'type'  => 'primary',
	  );
  }

  $header_args = array(
	  'title'       => $header_title,
	  'description' => $header_description,
	  'meta'        => $header_meta,
	  'date_pill_label' => __( 'Today', 'peracrm' ),
	  'actions'     => $header_actions,
	  'active_view' => $crm_active_view,
	  'show_client_filters' => $is_leads && ! $is_header_search && ! $is_new72,
	  'stages'      => $stages,
	  'advisors'    => $advisors,
	  'clients_type_view' => $clients_type_view,
	  'new_leads_summary'  => ! $is_leads && ! $is_tasks ? array(
		  'count' => $new_leads_count,
		  'url'   => $new_leads_url,
		  'items' => $strict_new_leads,
	  ) : array(),
  );

  if ( function_exists( 'peracrm_frontend_render_partial' ) ) {
	  peracrm_frontend_render_partial( 'crm-header', $header_args );
  }
  ?>

	  <section class="content-panel content-panel--overlap-hero">
	    <div class="content-panel-box crm-layout">
      <div class="crm-layout__main">
			<?php if ( ! $is_leads && ! $is_tasks ) : ?>
      <?php if ( ! empty( $repeat_enquiries_items ) ) : ?>
      <section class="crm-panel-surface crm-section crm-repeat-enquiries" aria-labelledby="crm-repeat-enquiries-heading">
        <header class="crm-section__header">
          <div class="crm-section__heading-group">
            <h2 id="crm-repeat-enquiries-heading" class="crm-section__title"><?php echo esc_html__( 'New enquiries from existing clients', 'peracrm' ); ?></h2>
            <p class="crm-section__description"><?php echo esc_html__( 'These website enquiries need review and stay here until you mark them reviewed.', 'peracrm' ); ?></p>
          </div>
          <span class="crm-chip crm-chip--selected"><?php echo esc_html( (string) count( $repeat_enquiries_items ) ); ?></span>
        </header>
        <div class="crm-section__body">
          <ul class="crm-row-list">
            <?php foreach ( $repeat_enquiries_items as $repeat_enquiry ) : ?>
            <?php
              $repeat_activity_id = absint( $repeat_enquiry['activity_id'] ?? 0 );
              $repeat_client_id   = absint( $repeat_enquiry['client_id'] ?? 0 );
              $repeat_received    = '' !== (string) ( $repeat_enquiry['created_at'] ?? '' ) ? mysql2date( 'd/m/Y H:i', (string) $repeat_enquiry['created_at'] ) : '';
              $repeat_message     = wp_html_excerpt( (string) ( $repeat_enquiry['message'] ?? '' ), 180, '…' );
            ?>
            <li class="crm-row-list__item">
              <div class="crm-row-list__content">
                <div class="crm-row-list__header">
                  <h3 class="crm-row-list__title"><a href="<?php echo esc_url( (string) ( $repeat_enquiry['client_url'] ?? '' ) ); ?>"><?php echo esc_html( (string) ( $repeat_enquiry['title'] ?? __( 'Existing client', 'peracrm' ) ) ); ?></a></h3>
                  <span class="crm-chip crm-chip--selected"><?php echo esc_html__( 'New enquiry', 'peracrm' ); ?></span>
                </div>
                <div class="crm-meta-line">
                  <?php if ( '' !== $repeat_received ) : ?><span><strong><?php esc_html_e( 'Received:', 'peracrm' ); ?></strong> <?php echo esc_html( $repeat_received ); ?></span><?php endif; ?>
                  <?php if ( '' !== (string) ( $repeat_enquiry['source'] ?? '' ) ) : ?><span><strong><?php esc_html_e( 'Source:', 'peracrm' ); ?></strong> <?php echo esc_html( (string) $repeat_enquiry['source'] ); ?></span><?php endif; ?>
                  <?php if ( '' !== (string) ( $repeat_enquiry['property'] ?? '' ) ) : ?><span><strong><?php esc_html_e( 'Property:', 'peracrm' ); ?></strong> <?php echo esc_html( (string) $repeat_enquiry['property'] ); ?></span><?php endif; ?>
                </div>
                <?php if ( '' !== $repeat_message ) : ?><p class="crm-row-list__summary"><?php echo esc_html( $repeat_message ); ?></p><?php endif; ?>
              </div>
              <div class="crm-row-list__aside">
                <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                  <input type="hidden" name="action" value="peracrm_repeat_enquiry_review" />
                  <input type="hidden" name="activity_id" value="<?php echo esc_attr( (string) $repeat_activity_id ); ?>" />
                  <input type="hidden" name="client_id" value="<?php echo esc_attr( (string) $repeat_client_id ); ?>" />
                  <?php wp_nonce_field( 'peracrm_repeat_enquiry_review_' . $repeat_activity_id ); ?>
                  <button type="submit" class="btn btn--solid btn--blue"><?php esc_html_e( 'Mark reviewed', 'peracrm' ); ?></button>
                </form>
              </div>
            </li>
            <?php endforeach; ?>
          </ul>
        </div>
      </section>
      <?php endif; ?>

      <section class="crm-overview-band crm-overview-band--primary" aria-labelledby="crm-priority-work-heading">
        <article class="crm-panel-surface crm-panel-surface--gradient crm-panel-surface--gradient-warm crm-section crm-overview-priority">
          <header class="crm-section__header">
            <div class="crm-section__heading-group">
              <h2 id="crm-priority-work-heading" class="crm-section__title"><?php echo esc_html__( 'Priority work', 'peracrm' ); ?></h2>
              <p class="crm-section__description"><?php echo esc_html__( 'Follow up on overdue tasks first.', 'peracrm' ); ?></p>
            </div>
            <div class="crm-section__actions">
              <a class="btn btn--ghost btn--blue" href="<?php echo esc_url( home_url( '/crm/tasks/' ) ); ?>"><?php echo esc_html__( 'View all tasks', 'peracrm' ); ?></a>
            </div>
          </header>
          <?php $render_work_type_filters( home_url( '/crm/' ), $work_type_filter, $work_type_options, array(), __( 'Filter priority work by task type', 'peracrm' ) ); ?>
          <div class="crm-section__body crm-overview-priority__body">
            <section class="crm-overview-priority-card crm-overview-priority-card--urgent" aria-labelledby="crm-overdue-tasks-heading">
              <header class="crm-overview-priority-card__header">
                <div>
                  <p class="crm-overview-eyebrow"><?php echo esc_html__( 'Urgent', 'peracrm' ); ?></p>
                  <h3 id="crm-overdue-tasks-heading" class="crm-section__title"><?php echo esc_html__( 'Overdue tasks', 'peracrm' ); ?></h3>
                </div>
                <span class="crm-chip crm-chip--urgent"><?php echo esc_html( sprintf( _n( '%d overdue', '%d overdue', count( $overdue_tasks ), 'peracrm' ), count( $overdue_tasks ) ) ); ?></span>
              </header>
              <?php $render_overview_task_rows( $overdue_tasks, __( 'No overdue tasks.', 'peracrm' ), $crm_current_url, 'overdue' ); ?>
            </section>
            <section class="crm-overview-priority-card" aria-labelledby="crm-today-tasks-heading">
              <header class="crm-overview-priority-card__header">
                <div>
                  <p class="crm-overview-eyebrow"><?php echo esc_html__( 'Due now', 'peracrm' ); ?></p>
                  <h3 id="crm-today-tasks-heading" class="crm-section__title"><?php echo esc_html__( "Today's tasks", 'peracrm' ); ?></h3>
                </div>
                <span class="crm-chip crm-chip--status"><?php echo esc_html( sprintf( _n( '%d due today', '%d due today', count( $todays_tasks ), 'peracrm' ), count( $todays_tasks ) ) ); ?></span>
              </header>
              <?php $render_overview_task_rows( $todays_tasks, __( 'No tasks due today.', 'peracrm' ), $crm_current_url ); ?>
            </section>
          </div>
        </article>
      </section>

      <section class="crm-panel-surface crm-section" aria-labelledby="crm-upcoming-appointments-title">
        <header class="crm-section__header"><h2 id="crm-upcoming-appointments-title" class="crm-section__title">Upcoming appointments</h2><div class="crm-section__actions"><a class="btn btn--ghost btn--blue" href="<?php echo esc_url(home_url('/crm/appointments/')); ?>">View calendar</a></div></header>
        <div data-appointment-upcoming="<?php echo (int)(function_exists('peracrm_get_effective_crm_user_id') ? peracrm_get_effective_crm_user_id() : get_current_user_id()); ?>" aria-live="polite">Loading appointments…</div>
      </section>

      <section class="crm-overview-band crm-overview-band--queue" aria-labelledby="crm-strict-new-leads-heading">
        <article class="crm-panel-surface crm-panel-surface--gradient crm-panel-surface--gradient-cool crm-section crm-overview-queue crm-panel">
          <header class="crm-section__header">
            <div class="crm-section__heading-group">
              <h2 id="crm-strict-new-leads-heading" class="crm-section__title"><?php echo esc_html__( 'New leads', 'peracrm' ); ?></h2>
              <p class="crm-section__description"><?php echo esc_html__( 'Assigned leads created in the last 72 hours.', 'peracrm' ); ?></p>
            </div>
            <div class="crm-section__actions">
              <a class="btn btn--ghost btn--blue" href="<?php echo esc_url( home_url( '/crm/clients/?type=leads&filter=new72' ) ); ?>"><?php echo esc_html__( 'Open new leads', 'peracrm' ); ?></a>
            </div>
          </header>
          <div class="crm-section__body">
          <?php if ( empty( $strict_new_leads ) ) : ?>
            <p><?php echo esc_html__( 'No newly assigned leads in the last 72 hours.', 'peracrm' ); ?></p>
          <?php else : ?>
            <ul class="crm-row-list">
            <?php foreach ( $strict_new_leads as $lead ) : ?>
              <li class="crm-row-list__item">
                <div class="crm-row-list__content">
                  <div class="crm-row-list__header">
                    <h3 class="crm-row-list__title"><a href="<?php echo esc_url( (string) ( $lead['url'] ?? '' ) ); ?>"><?php echo esc_html( (string) ( $lead['name'] ?? '' ) ); ?></a></h3>
                    <?php if ( ! empty( $lead['source'] ) ) : ?>
                      <span class="crm-chip crm-chip--status"><?php echo esc_html( (string) $lead['source'] ); ?></span>
                    <?php endif; ?>
                  </div>
                  <div class="crm-row-list__meta">
                    <span><strong><?php esc_html_e( 'Phone:', 'peracrm' ); ?></strong> <?php echo esc_html( (string) ( $lead['phone'] ?? '—' ) ); ?></span>
                    <span><strong><?php esc_html_e( 'Enquiry:', 'peracrm' ); ?></strong> <?php echo esc_html( (string) ( $lead['enquiry_at'] ?? '—' ) ); ?></span>
                  </div>
                </div>
                <div class="crm-row-list__aside">
                  <a class="btn btn--ghost btn--blue" href="<?php echo esc_url( (string) ( $lead['url'] ?? '' ) ); ?>"><?php echo esc_html__( 'Open lead', 'peracrm' ); ?></a>
                </div>
              </li>
            <?php endforeach; ?>
            </ul>
          <?php endif; ?>
          </div>
        </article>
      </section>

      <section class="crm-overview-band crm-overview-band--queue" aria-labelledby="crm-new-leads-heading">
        <article class="crm-panel-surface crm-panel-surface--gradient crm-panel-surface--gradient-cool crm-section crm-overview-queue crm-panel">
          <header class="crm-section__header">
            <div class="crm-section__heading-group">
              <h2 id="crm-new-leads-heading" class="crm-section__title"><?php echo esc_html__( 'Recent leads', 'peracrm' ); ?></h2>
              <p class="crm-section__description"><?php echo esc_html__( 'Most recently created lead records.', 'peracrm' ); ?></p>
            </div>
            <div class="crm-section__actions">
              <a class="btn btn--ghost btn--blue" href="<?php echo esc_url( home_url( '/crm/clients/?type=leads' ) ); ?>"><?php echo esc_html__( 'Open leads workspace', 'peracrm' ); ?></a>
            </div>
          </header>
          <div class="crm-section__body">
          <?php if ( empty( $new_leads ) ) : ?>
            <p><?php echo esc_html__( 'No new leads found.', 'peracrm' ); ?></p>
          <?php else : ?>
            <ul class="crm-row-list">
            <?php foreach ( $new_leads as $lead ) : ?>
              <li class="crm-row-list__item">
                <div class="crm-row-list__content">
                  <div class="crm-row-list__header">
                    <h3 class="crm-row-list__title"><a href="<?php echo esc_url( (string) ( $lead['url'] ?? '' ) ); ?>"><?php echo esc_html( (string) ( $lead['name'] ?? '' ) ); ?></a></h3>
                    <?php if ( ! empty( $lead['source'] ) ) : ?>
                      <span class="crm-chip crm-chip--neutral"><?php echo esc_html( (string) $lead['source'] ); ?></span>
                    <?php endif; ?>
                  </div>
                  <div class="crm-row-list__meta">
                    <span><strong><?php esc_html_e( 'Phone:', 'peracrm' ); ?></strong> <?php echo esc_html( (string) ( $lead['phone'] ?? '—' ) ); ?></span>
                    <span><strong><?php esc_html_e( 'Enquiry:', 'peracrm' ); ?></strong> <?php echo esc_html( (string) ( $lead['enquiry_at'] ?? '—' ) ); ?></span>
                  </div>
                </div>
                <div class="crm-row-list__aside">
                  <a class="btn btn--ghost btn--blue" href="<?php echo esc_url( (string) ( $lead['url'] ?? '' ) ); ?>"><?php echo esc_html__( 'Open lead', 'peracrm' ); ?></a>
                </div>
              </li>
            <?php endforeach; ?>
            </ul>
          <?php endif; ?>
          </div>
        </article>
      </section>

      <section class="crm-overview-band" aria-labelledby="crm-task-focus-heading">
        <article class="crm-panel-surface crm-section">
          <header class="crm-section__header">
            <div class="crm-section__heading-group">
              <h2 id="crm-task-focus-heading" class="crm-section__title"><?php echo esc_html__( 'Task focus', 'peracrm' ); ?></h2>
              <p class="crm-section__description"><?php echo esc_html__( 'Use the task workspace for the full queue, sorting, and table view.', 'peracrm' ); ?></p>
            </div>
            <div class="crm-section__actions">
              <a class="btn btn--ghost btn--blue" href="<?php echo esc_url( home_url( '/crm/tasks/' ) ); ?>"><?php echo esc_html__( 'View all tasks', 'peracrm' ); ?></a>
            </div>
          </header>
          <div class="crm-section__body crm-overview-task-summary">
            <div class="crm-overview-task-summary__item">
              <span class="crm-chip crm-chip--urgent"><?php echo esc_html( sprintf( _n( '%d overdue', '%d overdue', count( $overdue_tasks ), 'peracrm' ), count( $overdue_tasks ) ) ); ?></span>
              <p><?php echo esc_html__( 'Overdue follow-up remains the first priority every time the dashboard loads.', 'peracrm' ); ?></p>
            </div>
            <div class="crm-overview-task-summary__item">
              <span class="crm-chip crm-chip--status"><?php echo esc_html( sprintf( _n( '%d due today', '%d due today', count( $todays_tasks ), 'peracrm' ), count( $todays_tasks ) ) ); ?></span>
              <p><?php echo esc_html__( 'Today’s reminders stay close to the urgent queue so the next click is obvious.', 'peracrm' ); ?></p>
            </div>
          </div>
        </article>
      </section>

      <section class="crm-overview-band crm-overview-band--secondary" aria-labelledby="crm-activity-heading">
        <article class="crm-panel-surface crm-section crm-overview-activity crm-panel">
          <header class="crm-section__header">
            <div class="crm-section__heading-group">
              <h2 id="crm-activity-heading" class="crm-section__title"><?php echo esc_html__( 'Latest Activity', 'peracrm' ); ?></h2>
              <p class="crm-section__description"><?php echo esc_html__( 'Recent history and context, kept quieter than the live queues above.', 'peracrm' ); ?></p>
            </div>
          </header>
          <div class="crm-section__body">
          <?php if ( empty( $activity ) ) : ?>
            <p><?php echo esc_html__( 'No activity available.', 'peracrm' ); ?></p>
          <?php else : ?>
          <ul class="crm-activity-list">
            <?php foreach ( $activity as $item ) : ?>
              <li class="crm-activity-list__item">
                <div class="crm-activity-list__meta">
                  <?php if ( ! empty( $item['type'] ) ) : ?><span class="crm-chip crm-chip--neutral"><?php echo esc_html( (string) $item['type'] ); ?></span><?php endif; ?>
                  <strong><?php echo esc_html( (string) ( $item['time'] ?? '' ) ); ?></strong>
                </div>
                <p class="crm-activity-list__summary"><?php echo esc_html( (string) ( $item['summary'] ?? '' ) ); ?></p>
              </li>
            <?php endforeach; ?>
          </ul>
          <?php endif; ?>
          </div>
        </article>
      </section>

      <section class="crm-overview-band crm-overview-band--tertiary" aria-labelledby="crm-pipeline-health-heading">
        <article class="crm-panel-surface crm-panel-surface--gradient crm-panel-surface--gradient-brand crm-section crm-overview-metrics crm-overview-health crm-panel">
          <header class="crm-section__header">
            <div class="crm-section__heading-group">
              <h2 id="crm-pipeline-health-heading" class="crm-section__title"><?php echo esc_html__( 'Pipeline Health', 'peracrm' ); ?></h2>
              <p class="crm-section__description"><?php echo esc_html__( 'Action-focused indicators for ownership, urgency, and lead momentum.', 'peracrm' ); ?></p>
            </div>
          </header>
          <div class="crm-section__body">
            <div class="crm-health-grid" aria-label="<?php echo esc_attr__( 'CRM Pipeline Health', 'peracrm' ); ?>">
              <?php foreach ( $pipeline_health as $metric ) : ?>
              <?php
              $metric_key = sanitize_key( (string) ( $metric['key'] ?? '' ) );
              $metric_url = (string) ( $pipeline_health_links[ $metric_key ] ?? '' );
              ?>
              <?php if ( '' !== $metric_url ) : ?>
              <a class="card-shell crm-health-card" href="<?php echo esc_url( $metric_url ); ?>" aria-label="<?php echo esc_attr( sprintf( __( '%1$s: %2$d', 'peracrm' ), (string) ( $metric['label'] ?? '' ), (int) ( $metric['value'] ?? 0 ) ) ); ?>">
              <?php else : ?>
              <article class="card-shell crm-health-card">
              <?php endif; ?>
                <p class="crm-health-card__label"><?php echo esc_html( (string) ( $metric['label'] ?? '' ) ); ?></p>
                <h3><?php echo esc_html( (string) ( (int) ( $metric['value'] ?? 0 ) ) ); ?></h3>
                <?php if ( ! empty( $metric['context'] ) ) : ?>
                <p class="crm-health-card__meta"><?php echo esc_html( (string) $metric['context'] ); ?></p>
                <?php endif; ?>
              <?php if ( '' !== $metric_url ) : ?>
              </a>
              <?php else : ?>
              </article>
              <?php endif; ?>
              <?php endforeach; ?>
            </div>
          </div>
        </article>
      </section>

      <?php if ( ! empty( $notices ) ) : ?>
      <section class="crm-overview-band crm-overview-band--secondary" aria-label="<?php echo esc_attr__( 'CRM notices', 'peracrm' ); ?>">
        <article class="crm-panel-surface crm-section crm-panel">
          <header class="crm-section__header">
            <div class="crm-section__heading-group">
              <h2 class="crm-section__title"><?php echo esc_html__( 'Workspace notices', 'peracrm' ); ?></h2>
            </div>
          </header>
          <div class="crm-section__body">
				<?php foreach ( $notices as $notice ) : ?>
            <article class="crm-overview-note">
              <span class="crm-chip crm-chip--neutral"><?php echo esc_html__( 'Notice', 'peracrm' ); ?></span>
              <p><?php echo esc_html( (string) $notice ); ?></p>
            </article>
				<?php endforeach; ?>
          </div>
        </article>
      </section>
      <?php endif; ?>

			<?php if ( is_user_logged_in() ) : ?>
	      <section class="crm-overview-band crm-overview-band--secondary crm-overview-band--push" aria-labelledby="crm-push-notifications-heading">
	        <article class="crm-panel-surface crm-section crm-push-panel crm-list-workspace__group crm-notifications-panel" data-crm-push-card>
	          <header class="crm-section__header">
            <div class="crm-section__heading-group">
              <span class="crm-chip crm-chip--neutral crm-notifications-panel__eyebrow"><?php echo esc_html__( 'Notifications', 'peracrm' ); ?></span>
              <h2 id="crm-push-notifications-heading" class="crm-section__title crm-notifications-panel__title"><?php echo esc_html__( 'Reminder Push Notifications', 'peracrm' ); ?></h2>
            </div>
          </header>
          <div class="crm-section__body crm-notifications-panel__body">
	          <?php if ( '' !== $push_notice_text ) : ?>
	            <span class="crm-chip crm-chip--neutral crm-notifications-panel__notice"><?php echo esc_html( $push_notice_text ); ?></span>
	          <?php endif; ?>
	          <p class="crm-notifications-panel__status" data-crm-push-status><?php echo esc_html__( 'Checking push notification status…', 'peracrm' ); ?></p>
	          <div class="crm-notifications-panel__diagnostics">
	            <p class="text-sm" data-crm-push-sw-status><?php echo esc_html__( 'Service worker status: checking…', 'peracrm' ); ?></p>
	            <p class="text-sm" data-crm-push-cron-health><?php echo esc_html__( 'Digest cron health: checking…', 'peracrm' ); ?></p>
	            <p class="text-sm" data-crm-push-diagnostics hidden></p>
	            <p class="text-sm" data-crm-push-digest-result hidden></p>
	          </div>
	          <div class="crm-task-action crm-push-panel__actions crm-notifications-panel__actions">
	            <button type="button" class="btn btn--solid btn--blue crm-notifications-panel__button" data-crm-push-enable><?php echo esc_html__( 'Enable Push Notifications', 'peracrm' ); ?></button>
	            <button type="button" class="btn btn--ghost btn--blue crm-notifications-panel__button" data-crm-push-disable disabled><?php echo esc_html__( 'Disable on this device', 'peracrm' ); ?></button>
	            <button type="button" class="btn btn--ghost btn--blue crm-notifications-panel__button" data-crm-push-run-digest hidden><?php echo esc_html__( 'Run digest now', 'peracrm' ); ?></button>
	            <button type="button" class="btn btn--ghost btn--blue crm-notifications-panel__button" data-crm-push-refresh-diagnostics hidden><?php echo esc_html__( 'Refresh diagnostics', 'peracrm' ); ?></button>
	            <?php if ( function_exists( 'peracrm_push_is_configured' ) && peracrm_push_is_configured() ) : ?>
	            <form class="crm-push-panel__form crm-notifications-panel__form" method="post" action="<?php echo esc_url( home_url( '/wp-admin/admin-post.php' ) ); ?>">
	              <input type="hidden" name="action" value="peracrm_send_test_push">
	              <input type="hidden" name="peracrm_redirect" value="<?php echo esc_url( home_url( '/crm/' ) ); ?>">
	              <?php wp_nonce_field( 'peracrm_send_test_push', 'peracrm_send_test_push_nonce' ); ?>
	              <button type="submit" class="btn btn--ghost btn--blue crm-notifications-panel__button"><?php echo esc_html__( 'Send test notification', 'peracrm' ); ?></button>
	            </form>
	            <?php endif; ?>
	          </div>
          </div>
        </article>
	      </section>
	      <?php endif; ?>


			<?php elseif ( $is_tasks ) : ?>
			<?php
			$task_rows_all  = is_array( $tasks_data['all'] ?? null ) ? $tasks_data['all'] : array();
			$today_rows     = is_array( $tasks_data['today'] ?? null ) ? $tasks_data['today'] : array();
			$outstanding    = is_array( $tasks_data['outstanding'] ?? null ) ? $tasks_data['outstanding'] : array();
			$upcoming       = is_array( $tasks_data['upcoming'] ?? null ) ? $tasks_data['upcoming'] : array();
			$active_rows    = is_array( $tasks_data['active_rows'] ?? null ) ? $tasks_data['active_rows'] : array();
			$tasks_active_filter = sanitize_key( (string) ( $tasks_data['active_filter'] ?? '' ) );
			// Apply the same work-type filter to all task layouts and counts.
            // Due-date scope is evaluated separately and retained in filter links.
            if ( '' !== $work_type_filter ) {
                $by_work_type = static function ( array $task ) use ( $work_type_filter ): bool {
                    return peracrm_reminder_normalize_type( $task['task_type'] ?? '' ) === $work_type_filter;
                };
                $task_rows_all = array_values( array_filter( $task_rows_all, $by_work_type ) );
                $today_rows    = array_values( array_filter( $today_rows, $by_work_type ) );
                $outstanding   = array_values( array_filter( $outstanding, $by_work_type ) );
                $upcoming      = array_values( array_filter( $upcoming, $by_work_type ) );
                $active_rows   = array_values( array_filter( $active_rows, $by_work_type ) );
            }
            $task_rows      = '' !== $tasks_active_filter ? $active_rows : $task_rows_all;
            $show_assigned  = ! empty( $task_rows ) && empty( $tasks_data['is_employee'] );
			$task_filter_labels  = array(
				'overdue' => __( 'Overdue reminders', 'peracrm' ),
				'today'   => __( 'Due today', 'peracrm' ),
				'open'    => __( 'Open reminders', 'peracrm' ),
			);
			$tasks_active_filter_label = isset( $task_filter_labels[ $tasks_active_filter ] ) ? (string) $task_filter_labels[ $tasks_active_filter ] : '';
			$tasks_page_url = home_url( wp_unslash( (string) ( $_SERVER['REQUEST_URI'] ?? '/crm/tasks/' ) ) );
			$render_task_rows = static function ( array $rows, string $empty_message, string $heading_id, string $heading, string $description, string $tasks_page_url, bool $show_assigned, string $tone = 'default' ) {
				$section_class = 'urgent' === $tone ? ' crm-list-workspace__group--urgent' : '';
				?>
      <section class="crm-panel-surface crm-section crm-list-workspace__group<?php echo esc_attr( $section_class ); ?>" aria-labelledby="<?php echo esc_attr( $heading_id ); ?>">
        <header class="crm-section__header">
          <div class="crm-section__heading-group">
            <h3 id="<?php echo esc_attr( $heading_id ); ?>" class="crm-section__title"><?php echo esc_html( $heading ); ?></h3>
            <p class="crm-section__description"><?php echo esc_html( $description ); ?></p>
          </div>
          <div class="crm-section__actions">
            <span class="crm-chip <?php echo esc_attr( 'urgent' === $tone ? 'crm-chip--urgent' : 'crm-chip--neutral' ); ?>"><?php echo esc_html( sprintf( _n( '%d task', '%d tasks', count( $rows ), 'peracrm' ), count( $rows ) ) ); ?></span>
          </div>
        </header>
        <div class="crm-section__body">
          <?php if ( empty( $rows ) ) : ?>
            <p class="crm-overview-empty"><?php echo esc_html( $empty_message ); ?></p>
          <?php else : ?>
            <ul class="crm-row-list crm-list-workspace__rows">
              <?php foreach ( $rows as $task ) : ?>
                <?php
                  $task_is_overdue = ! empty( $task['is_overdue'] ) || 'urgent' === $tone;
                  $task_due_is_today = ! $task_is_overdue && ! empty( $task['due_ts'] )
                    && wp_date( 'Y-m-d', (int) $task['due_ts'] ) === wp_date( 'Y-m-d' );
                  $task_due_class = $task_is_overdue ? 'crm-chip--urgent' : ( $task_due_is_today ? 'crm-chip--due-today' : 'crm-chip--status' );
                ?>
                <li class="crm-row-list__item<?php echo esc_attr( $task_is_overdue ? ' crm-row-list__item--urgent' : '' ); ?>" data-crm-reminder-row data-reminder-id="<?php echo esc_attr( (string) absint( $task['reminder_id'] ?? 0 ) ); ?>">
                  <div class="crm-row-list__content">
                    <div class="crm-row-list__header">
                      <h4 class="crm-row-list__title"><a href="<?php echo esc_url( (string) $task['client_url'] ); ?>"><?php echo esc_html( (string) $task['client_name'] ); ?></a></h4>
                      <span class="crm-chip <?php echo esc_attr( $task_due_class ); ?>"><?php echo esc_html( (string) $task['due_display'] ); ?></span>
                    </div>
                    <p class="crm-row-list__summary">
                      <?php
                        $task_category = peracrm_reminder_normalize_type( $task['task_type'] ?? '' );
                        $task_categories = peracrm_reminder_type_short_options();
                      ?>
                      <span class="crm-chip crm-chip--neutral crm-overview-work-type"><?php echo esc_html( $task_categories[ $task_category ] ?? __( 'Follow up', 'peracrm' ) ); ?></span>
                      <?php echo esc_html( '' !== (string) ( $task['note'] ?? '' ) ? (string) $task['note'] : __( 'No task note yet.', 'peracrm' ) ); ?>
                    </p>
                    <div class="crm-meta-line">
                      <span><strong><?php esc_html_e( 'Status:', 'peracrm' ); ?></strong> <?php echo esc_html( (string) $task['status_label'] ); ?></span>
                      <?php if ( $show_assigned ) : ?>
                        <span><strong><?php esc_html_e( 'Assigned:', 'peracrm' ); ?></strong> <?php echo esc_html( '' !== (string) $task['assigned_to'] ? (string) $task['assigned_to'] : '—' ); ?></span>
                      <?php endif; ?>
                    </div>
                  </div>
                  <div class="crm-row-list__aside">
                    <div class="crm-action-group crm-action-group--toolbar">
                      <a class="btn btn--ghost <?php echo esc_attr( $task_is_overdue ? 'btn--red' : 'btn--blue' ); ?> crm-action-group__item crm-action-group__item--secondary" href="<?php echo esc_url( (string) $task['client_url'] ); ?>"><?php echo esc_html__( 'Open client', 'peracrm' ); ?></a>
                      <?php if ( ! empty( $task['reminder_id'] ) && 'done' !== sanitize_key( (string) ( $task['status'] ?? 'pending' ) ) ) : ?>
                      <form method="post" action="<?php echo esc_url( home_url( '/wp-admin/admin-post.php' ) ); ?>" data-crm-reminder-action-form="1">
                        <input type="hidden" name="action" value="peracrm_update_reminder_status">
                        <input type="hidden" name="peracrm_reminder_id" value="<?php echo esc_attr( (string) absint( $task['reminder_id'] ) ); ?>">
                        <input type="hidden" name="peracrm_status" value="done">
                        <input type="hidden" name="peracrm_redirect" value="<?php echo esc_url( $tasks_page_url ); ?>">
                        <input type="hidden" name="peracrm_context" value="frontend">
                        <?php wp_nonce_field( 'peracrm_update_reminder_status', 'peracrm_update_reminder_status_nonce' ); ?>
                        <button type="submit" class="btn btn--solid btn--blue crm-task-done-btn crm-action-group__item crm-action-group__item--secondary"><?php echo esc_html__( 'Mark done', 'peracrm' ); ?></button>
                      </form>
                      <?php endif; ?>
                    </div>
                  </div>
                </li>
              <?php endforeach; ?>
            </ul>
          <?php endif; ?>
        </div>
      </section>
				<?php
			};
			?>
      <section class="crm-toolbar crm-toolbar--content crm-list-workspace-toolbar crm-list-workspace-toolbar--tasks" aria-label="<?php echo esc_attr__( 'Tasks workspace controls', 'peracrm' ); ?>">
        <div class="crm-toolbar__row crm-list-workspace-toolbar__row">
          <div class="crm-list-workspace-toolbar__summary">
            <h2><?php echo esc_html__( 'Task workspace', 'peracrm' ); ?></h2>
            <p><?php echo esc_html__( 'Work from the table first on desktop, with grouped row lists available as a secondary responsive view.', 'peracrm' ); ?></p>
            <?php if ( '' !== $tasks_active_filter_label ) : ?>
              <div class="crm-list-workspace-toolbar__active-filter" aria-live="polite">
                <span class="crm-chip crm-chip--status"><?php echo esc_html( sprintf( __( 'Showing: %s', 'peracrm' ), $tasks_active_filter_label ) ); ?></span>
                <a class="btn btn--ghost btn--blue crm-list-workspace-toolbar__clear-filter" href="<?php echo esc_url( '' !== $work_type_filter ? add_query_arg( 'task_type', $work_type_filter, home_url( '/crm/tasks/' ) ) : home_url( '/crm/tasks/' ) ); ?>"><?php esc_html_e( 'Clear', 'peracrm' ); ?></a>
              </div>
            <?php endif; ?>
            <div class="crm-meta-line crm-list-workspace-toolbar__meta">
              <span><strong><?php esc_html_e( 'Open:', 'peracrm' ); ?></strong> <?php echo esc_html( (string) count( $task_rows_all ) ); ?></span>
              <span><strong><?php esc_html_e( 'Overdue:', 'peracrm' ); ?></strong> <?php echo esc_html( (string) count( $outstanding ) ); ?></span>
              <span><strong><?php esc_html_e( 'Due today:', 'peracrm' ); ?></strong> <?php echo esc_html( (string) count( $today_rows ) ); ?></span>
              <?php if ( '' !== $tasks_active_filter_label ) : ?>
                <span><strong><?php esc_html_e( 'Filter:', 'peracrm' ); ?></strong> <?php echo esc_html( $tasks_active_filter_label ); ?></span>
              <?php endif; ?>
            </div>
          </div>
          <div class="crm-toolbar-actions crm-list-workspace-toolbar__actions">
            <div class="crm-action-group crm-action-group--toolbar crm-list-workspace-toolbar__scope" aria-label="<?php echo esc_attr__( 'Task scope summary', 'peracrm' ); ?>">
              <span class="crm-chip crm-chip--urgent crm-action-group__item"><?php echo esc_html( sprintf( _n( '%d overdue', '%d overdue', count( $outstanding ), 'peracrm' ), count( $outstanding ) ) ); ?></span>
              <span class="crm-chip crm-chip--status crm-action-group__item"><?php echo esc_html( sprintf( _n( '%d due today', '%d due today', count( $today_rows ), 'peracrm' ), count( $today_rows ) ) ); ?></span>
            </div>
            <div class="crm-view-toggle crm-view-toggle--secondary" role="group" aria-label="<?php esc_attr_e( 'Display mode', 'peracrm' ); ?>" data-crm-view-toggle data-storage-key="peracrm_tasks_view" data-default-desktop="table" data-default-mobile="cards">
              <button type="button" class="btn <?php echo esc_attr( $tasks_is_cards_view ? 'btn--solid btn--blue' : 'btn--ghost' ); ?>" data-view="cards" aria-pressed="<?php echo esc_attr( $tasks_is_cards_view ? 'true' : 'false' ); ?>"><?php echo esc_html__( 'List view', 'peracrm' ); ?></button>
              <button type="button" class="btn <?php echo esc_attr( $tasks_is_cards_view ? 'btn--ghost' : 'btn--solid btn--blue' ); ?>" data-view="table" aria-pressed="<?php echo esc_attr( $tasks_is_cards_view ? 'false' : 'true' ); ?>"><?php echo esc_html__( 'Table view', 'peracrm' ); ?></button>
            </div>
          </div>
        </div>
      </section>

      <?php
      $work_filter_args = array();
      if ( '' !== $tasks_active_filter ) {
          $work_filter_args['filter'] = $tasks_active_filter;
      }
      if ( in_array( $requested_tasks_view, array( 'cards', 'table' ), true ) ) {
          $work_filter_args['tasks_view'] = $requested_tasks_view;
      }
      $render_work_type_filters( home_url( '/crm/tasks/' ), $work_type_filter, $work_type_options, $work_filter_args, __( 'Filter tasks by work type', 'peracrm' ) );
      ?>

      <section class="crm-panel-surface crm-section crm-list-workspace crm-list-workspace--table-first" data-crm-view="table" aria-labelledby="crm-tasks-table-heading">
        <header class="crm-section__header">
          <div class="crm-section__heading-group">
            <h2 id="crm-tasks-table-heading" class="crm-section__title"><?php echo esc_html__( 'Open task queue', 'peracrm' ); ?></h2>
            <p class="crm-section__description"><?php echo esc_html__( 'Scan due dates, clients, task types, ownership, and completion status in one table-first workspace.', 'peracrm' ); ?></p>
          </div>
        </header>
        <div class="crm-section__body">
          <div class="crm-leads-table-wrap crm-table-wrap crm-table-wrap--primitive crm-list-workspace__table-wrap" role="region" tabindex="0" aria-label="<?php esc_attr_e( 'Tasks', 'peracrm' ); ?>">
            <table class="crm-leads-table crm-table crm-list-workspace__table" data-crm-sort-table>
              <thead>
                <tr>
                  <th aria-sort="none"><button type="button" class="crm-table-sort" data-sort="due"><?php echo esc_html__( 'Due', 'peracrm' ); ?> <span class="peracrm-sort-indicator" aria-hidden="true"></span></button></th>
                  <th aria-sort="none"><button type="button" class="crm-table-sort" data-sort="client"><?php echo esc_html__( 'Client', 'peracrm' ); ?> <span class="peracrm-sort-indicator" aria-hidden="true"></span></button></th>
                  <th aria-sort="none"><button type="button" class="crm-table-sort" data-sort="task-type" data-sort-type="text"><?php echo esc_html__( 'Task type', 'peracrm' ); ?> <span class="peracrm-sort-indicator" aria-hidden="true"></span></button></th>
                  <th aria-sort="none"><button type="button" class="crm-table-sort" data-sort="assigned"><?php echo esc_html__( 'Advisor', 'peracrm' ); ?> <span class="peracrm-sort-indicator" aria-hidden="true"></span></button></th>
                  <th aria-sort="none"><button type="button" class="crm-table-sort" data-sort="status"><?php echo esc_html__( 'Status', 'peracrm' ); ?> <span class="peracrm-sort-indicator" aria-hidden="true"></span></button></th>
                  <th><?php echo esc_html__( 'Action', 'peracrm' ); ?></th>
                </tr>
              </thead>
              <tbody>
                <?php if ( empty( $task_rows ) ) : ?>
                <tr class="crm-table__empty"><td colspan="6"><?php echo esc_html__( 'No open tasks found.', 'peracrm' ); ?></td></tr>
                <?php else : ?>
                  <?php $task_categories = peracrm_reminder_type_short_options(); ?>
                  <?php foreach ( $task_rows as $task ) : ?>
                  <?php
                  $task_category = peracrm_reminder_normalize_type( $task['task_type'] ?? '' );
                  $task_label = $task_categories[ $task_category ] ?? __( 'Follow up', 'peracrm' );
                  $task_is_overdue = ! empty( $task['is_overdue'] );
                  $task_due_is_today = ! $task_is_overdue && ! empty( $task['due_ts'] )
                    && wp_date( 'Y-m-d', (int) $task['due_ts'] ) === wp_date( 'Y-m-d' );
                  $task_due_class = $task_is_overdue ? 'crm-chip--urgent' : ( $task_due_is_today ? 'crm-chip--due-today' : 'crm-chip--status' );
                  ?>
                  <tr data-sort-row data-crm-reminder-row data-reminder-id="<?php echo esc_attr( (string) absint( $task['reminder_id'] ?? 0 ) ); ?>" data-row-url="<?php echo esc_url( (string) $task['client_url'] ); ?>" data-due="<?php echo esc_attr( (string) ( $task['due_ts'] ?? 0 ) ); ?>" data-client="<?php echo esc_attr( strtolower( (string) $task['client_name'] ) ); ?>" data-task-type="<?php echo esc_attr( strtolower( $task_label ) ); ?>" data-assigned="<?php echo esc_attr( strtolower( (string) $task['assigned_to'] ) ); ?>" data-status="<?php echo esc_attr( strtolower( (string) $task['status_label'] ) ); ?>">
                    <td>
                      <div class="crm-table__primary"><span class="crm-chip <?php echo esc_attr( $task_due_class ); ?>"><?php echo esc_html( (string) $task['due_display'] ); ?></span></div>
                      <?php if ( $task_is_overdue ) : ?><span class="crm-table__subtext"><?php echo esc_html__( 'Overdue', 'peracrm' ); ?></span><?php endif; ?>
                    </td>
                    <td class="crm-table__cell--primary"><div class="crm-table__primary"><a href="<?php echo esc_url( (string) $task['client_url'] ); ?>"><?php echo esc_html( (string) $task['client_name'] ); ?></a></div></td>
                    <td><span class="crm-chip crm-chip--neutral crm-overview-work-type"><?php echo esc_html( $task_label ); ?></span></td>
                    <td><?php echo esc_html( '' !== (string) $task['assigned_to'] ? (string) $task['assigned_to'] : '—' ); ?></td>
                    <td><span class="crm-chip <?php echo esc_attr( $task_is_overdue ? 'crm-chip--urgent' : 'crm-chip--status' ); ?>"><?php echo esc_html( (string) $task['status_label'] ); ?></span></td>
                    <td>
                      <?php if ( ! empty( $task['reminder_id'] ) && 'done' !== sanitize_key( (string) ( $task['status'] ?? 'pending' ) ) ) : ?>
                      <form method="post" action="<?php echo esc_url( home_url( '/wp-admin/admin-post.php' ) ); ?>" onclick="event.stopPropagation();" data-crm-reminder-action-form="1">
                        <input type="hidden" name="action" value="peracrm_update_reminder_status">
                        <input type="hidden" name="peracrm_reminder_id" value="<?php echo esc_attr( (string) absint( $task['reminder_id'] ) ); ?>">
                        <input type="hidden" name="peracrm_status" value="done">
                        <input type="hidden" name="peracrm_redirect" value="<?php echo esc_url( $tasks_page_url ); ?>">
                        <input type="hidden" name="peracrm_context" value="frontend">
                        <?php wp_nonce_field( 'peracrm_update_reminder_status', 'peracrm_update_reminder_status_nonce' ); ?>
                        <button type="submit" class="btn btn--solid btn--blue crm-task-done-btn"><?php echo esc_html__( 'Mark done', 'peracrm' ); ?></button>
                      </form>
                      <?php else : ?>
                      <a class="btn btn--ghost btn--blue" href="<?php echo esc_url( (string) $task['client_url'] ); ?>"><?php echo esc_html__( 'Open client', 'peracrm' ); ?></a>
                      <?php endif; ?>
                    </td>
                  </tr>
                  <?php endforeach; ?>
                <?php endif; ?>
              </tbody>
            </table>
          </div>
        </div>
      </section>

      <div class="crm-list-workspace crm-list-workspace--grouped is-hidden" data-crm-view="cards">
        <?php if ( 'overdue' === $tasks_active_filter ) : ?>
          <?php $render_task_rows( $task_rows, __( 'No overdue tasks.', 'peracrm' ), 'crm-tasks-outstanding-heading', __( 'Overdue tasks', 'peracrm' ), __( 'Resolve past-due follow-up before moving into the rest of the queue.', 'peracrm' ), $tasks_page_url, $show_assigned, 'urgent' ); ?>
        <?php elseif ( 'today' === $tasks_active_filter ) : ?>
          <?php $render_task_rows( $task_rows, __( 'No tasks due today.', 'peracrm' ), 'crm-tasks-today-heading', __( "Today's tasks", 'peracrm' ), __( 'Today’s due work stays grouped separately so quick processing is easier on smaller screens.', 'peracrm' ), $tasks_page_url, $show_assigned ); ?>
        <?php elseif ( 'open' === $tasks_active_filter ) : ?>
          <?php $render_task_rows( $task_rows, __( 'No open tasks found.', 'peracrm' ), 'crm-tasks-open-heading', __( 'Open tasks', 'peracrm' ), __( 'Showing the full open queue for this scope in a single list view section.', 'peracrm' ), $tasks_page_url, $show_assigned ); ?>
        <?php else : ?>
          <?php $render_task_rows( $outstanding, __( 'No outstanding tasks.', 'peracrm' ), 'crm-tasks-outstanding-heading', __( 'Overdue tasks', 'peracrm' ), __( 'Resolve past-due follow-up before moving into the rest of the queue.', 'peracrm' ), $tasks_page_url, $show_assigned, 'urgent' ); ?>
          <?php $render_task_rows( $today_rows, __( 'No tasks due today.', 'peracrm' ), 'crm-tasks-today-heading', __( "Today's tasks", 'peracrm' ), __( 'Today’s due work stays grouped separately so quick processing is easier on smaller screens.', 'peracrm' ), $tasks_page_url, $show_assigned ); ?>
          <?php $render_task_rows( $upcoming, __( 'No upcoming tasks.', 'peracrm' ), 'crm-tasks-upcoming-heading', __( 'Upcoming tasks', 'peracrm' ), __( 'Future reminders remain available as a calmer secondary queue.', 'peracrm' ), $tasks_page_url, $show_assigned ); ?>
        <?php endif; ?>
      </div>
		<?php else : ?>
			<?php
			$items         = is_array( $leads_data['items'] ?? null ) ? $leads_data['items'] : array();
			$total         = (int) ( $leads_data['total'] ?? 0 );
			$per_page      = (int) ( $leads_data['per_page'] ?? 20 );
			$total_pages   = max( 1, (int) ( $leads_data['total_pages'] ?? 1 ) );
			$current_page  = max( 1, (int) ( $leads_data['current_page'] ?? 1 ) );
			$from          = $total > 0 ? ( ( $current_page - 1 ) * $per_page ) + 1 : 0;
			$to            = min( $current_page * $per_page, $total );
			$is_inactive   = 'inactive' === $clients_type_view;
			$is_agent      = 'agent' === $clients_type_view;
			$filter_q      = isset( $_GET['q'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['q'] ) ) : '';
			$filter_stage  = isset( $_GET['stage'] ) ? sanitize_key( wp_unslash( (string) $_GET['stage'] ) ) : '';
			$filter_advisor = isset( $_GET['advisor'] ) ? absint( wp_unslash( (string) $_GET['advisor'] ) ) : 0;
			$status_labels = array(
				'enquiry' => __( 'Enquiry', 'peracrm' ),
				'active'  => __( 'Active', 'peracrm' ),
				'dormant' => __( 'Dormant', 'peracrm' ),
				'closed'  => __( 'Closed', 'peracrm' ),
			);
			$scope_label = $is_inactive ? __( 'Inactive records', 'peracrm' ) : ( $is_agent ? __( 'Agents', 'peracrm' ) : ( 'clients' === $clients_type_view ? __( 'Clients', 'peracrm' ) : __( 'Leads', 'peracrm' ) ) );
			$active_filter_bits = array();
			$client_type_options = function_exists( 'peracrm_client_type_options' ) ? (array) peracrm_client_type_options() : array();
			$filter_client_type = isset( $_GET['client_type'] ) ? sanitize_key( wp_unslash( (string) $_GET['client_type'] ) ) : '';
			$filter_client_type = isset( $client_type_options[ $filter_client_type ] ) ? $filter_client_type : '';
			$clients_active_filter = sanitize_key( (string) ( $leads_data['active_filter'] ?? '' ) );
			$clients_filter_labels = array(
				'unassigned' => __( 'Unassigned leads', 'peracrm' ),
				'stale'      => __( 'Stale leads', 'peracrm' ),
				'new72'      => __( 'New leads (72h)', 'peracrm' ),
				'open_scope' => __( 'Open leads in scope', 'peracrm' ),
			);
			$clients_active_filter_label = isset( $clients_filter_labels[ $clients_active_filter ] ) ? (string) $clients_filter_labels[ $clients_active_filter ] : '';
			if ( '' !== $filter_q ) {
				$active_filter_bits[] = sprintf( __( 'Search: %s', 'peracrm' ), $filter_q );
			}
			if ( '' !== $filter_stage ) {
				$active_filter_bits[] = sprintf( __( 'Stage: %s', 'peracrm' ), (string) ( $stages[ $filter_stage ] ?? $filter_stage ) );
			}
			if ( '' !== $filter_client_type ) {
				$active_filter_bits[] = sprintf( __( 'Client type: %s', 'peracrm' ), (string) $client_type_options[ $filter_client_type ] );
			}
			if ( $filter_advisor > 0 ) {
				foreach ( $advisors as $advisor ) {
					if ( (int) ( $advisor['id'] ?? 0 ) === $filter_advisor ) {
						$active_filter_bits[] = sprintf( __( 'Advisor: %s', 'peracrm' ), (string) ( $advisor['label'] ?? '' ) );
						break;
					}
				}
			}
			if ( '' !== $clients_active_filter_label ) {
				$active_filter_bits[] = sprintf( __( 'Filter: %s', 'peracrm' ), $clients_active_filter_label );
			}
			?>
      <div data-crm-clients-workspace<?php echo $is_new72 ? ' class="crm-new72-workspace"' : ( $is_header_search ? ' class="crm-search-results-workspace"' : '' ); ?>>
      <?php if ( ! $is_header_search && ! empty( $clients_new_leads_items ) ) : ?>
      <section class="crm-panel-surface crm-section crm-list-workspace crm-list-workspace--rows crm-list-workspace--new-leads" aria-labelledby="crm-clients-new-leads-heading">
        <header class="crm-section__header">
          <div class="crm-section__heading-group">
            <h2 id="crm-clients-new-leads-heading" class="crm-section__title"><?php echo esc_html__( 'New leads', 'peracrm' ); ?></h2>
            <p class="crm-section__description"><?php echo esc_html__( 'Recently assigned leads that still need first-touch review.', 'peracrm' ); ?></p>
          </div>
        </header>
        <div class="crm-section__body">
          <ul class="crm-row-list crm-list-workspace__rows">
				<?php foreach ( $clients_new_leads_items as $lead ) : ?>
              <li class="crm-row-list__item">
                <div class="crm-row-list__content">
                  <div class="crm-row-list__header">
                    <h3 class="crm-row-list__title"><a href="<?php echo esc_url( (string) $lead['url'] ); ?>"><?php echo esc_html( (string) $lead['name'] ); ?></a></h3>
                    <span class="crm-chip crm-chip--status"><?php echo esc_html__( 'New lead', 'peracrm' ); ?></span>
                  </div>
                  <div class="crm-meta-line">
                    <span><strong><?php esc_html_e( 'Source:', 'peracrm' ); ?></strong> <?php echo esc_html( (string) ( $lead['source'] ?? '—' ) ); ?></span>
                    <span><strong><?php esc_html_e( 'Received:', 'peracrm' ); ?></strong> <?php echo esc_html( (string) ( $lead['enquiry_at'] ?? '—' ) ); ?></span>
                  </div>
                </div>
                <div class="crm-row-list__aside">
                  <a class="btn btn--ghost btn--blue" href="<?php echo esc_url( (string) $lead['url'] ); ?>"><?php echo esc_html__( 'Open lead', 'peracrm' ); ?></a>
                </div>
              </li>
				<?php endforeach; ?>
          </ul>
        </div>
      </section>
      <?php endif; ?>

      <?php if ( $is_new72 ) : ?>
      <section class="crm-toolbar crm-toolbar--content crm-list-workspace-toolbar crm-new72-toolbar" aria-labelledby="crm-new72-workspace-heading">
        <div class="crm-new72-toolbar__heading">
          <div>
            <h2 id="crm-new72-workspace-heading"><?php esc_html_e( 'Recent leads', 'peracrm' ); ?></h2>
            <p><?php esc_html_e( 'Review leads created in the last 72 hours and open a record to follow up.', 'peracrm' ); ?></p>
          </div>
          <a class="btn btn--ghost btn--blue" href="<?php echo esc_url( home_url( '/crm/clients/?type=leads' ) ); ?>"><?php esc_html_e( 'All leads', 'peracrm' ); ?></a>
        </div>
        <p class="crm-new72-toolbar__count">
          <?php echo esc_html( sprintf( __( 'Showing %1$d–%2$d of %3$d recent leads', 'peracrm' ), $from, $to, $total ) ); ?>
        </p>
        <form method="get" action="<?php echo esc_url( home_url( '/crm/clients/' ) ); ?>" class="crm-new72-toolbar__form" aria-label="<?php esc_attr_e( 'Filter recent leads', 'peracrm' ); ?>">
          <input type="hidden" name="type" value="leads">
          <input type="hidden" name="filter" value="new72">
          <label class="crm-new72-toolbar__search">
            <span class="screen-reader-text"><?php esc_html_e( 'Search name, email or ID', 'peracrm' ); ?></span>
            <input class="crm-search-control" type="search" name="q" value="<?php echo esc_attr( $filter_q ); ?>" placeholder="<?php esc_attr_e( 'Search name, email or ID', 'peracrm' ); ?>">
          </label>
          <details class="crm-new72-toolbar__filters">
            <summary class="btn btn--ghost btn--blue"><?php esc_html_e( 'More filters', 'peracrm' ); ?></summary>
            <div class="crm-new72-toolbar__filter-fields">
              <label>
                <span><?php esc_html_e( 'Stage', 'peracrm' ); ?></span>
                <select class="crm-search-control" name="stage">
                  <option value=""><?php esc_html_e( 'All stages', 'peracrm' ); ?></option>
                  <?php foreach ( $stages as $stage_key => $stage_label ) : ?>
                  <option value="<?php echo esc_attr( (string) $stage_key ); ?>" <?php selected( $filter_stage, $stage_key ); ?>><?php echo esc_html( (string) $stage_label ); ?></option>
                  <?php endforeach; ?>
                </select>
              </label>
              <label>
                <span><?php esc_html_e( 'Client type', 'peracrm' ); ?></span>
                <select class="crm-search-control" name="client_type">
                  <option value=""><?php esc_html_e( 'All client types', 'peracrm' ); ?></option>
                  <?php foreach ( $client_type_options as $type_key => $type_label ) : ?>
                  <option value="<?php echo esc_attr( (string) $type_key ); ?>" <?php selected( $filter_client_type, $type_key ); ?>><?php echo esc_html( (string) $type_label ); ?></option>
                  <?php endforeach; ?>
                </select>
              </label>
              <?php if ( ! function_exists( 'peracrm_get_impersonation_ui_state' ) || empty( peracrm_get_impersonation_ui_state()['is_impersonating'] ) ) : ?>
              <label>
                <span><?php esc_html_e( 'Advisor', 'peracrm' ); ?></span>
                <select class="crm-search-control" name="advisor">
                  <option value="0"><?php esc_html_e( 'All advisors', 'peracrm' ); ?></option>
                  <?php foreach ( $advisors as $advisor ) : ?>
                  <option value="<?php echo esc_attr( (string) ( $advisor['id'] ?? 0 ) ); ?>" <?php selected( $filter_advisor, (int) ( $advisor['id'] ?? 0 ) ); ?>><?php echo esc_html( (string) ( $advisor['label'] ?? '' ) ); ?></option>
                  <?php endforeach; ?>
                </select>
              </label>
              <?php endif; ?>
            </div>
          </details>
          <button type="submit" class="btn btn--solid btn--blue"><?php esc_html_e( 'Apply', 'peracrm' ); ?></button>
          <?php if ( '' !== $filter_q || '' !== $filter_stage || '' !== $filter_client_type || $filter_advisor > 0 ) : ?>
            <a class="btn btn--ghost btn--blue" href="<?php echo esc_url( $new_leads_url ); ?>"><?php esc_html_e( 'Reset', 'peracrm' ); ?></a>
          <?php endif; ?>
        </form>
      </section>
      <?php elseif ( ! $is_header_search ) : ?>
      <section class="crm-toolbar crm-toolbar--content crm-list-workspace-toolbar crm-list-workspace-toolbar--leads" aria-label="<?php echo esc_attr__( 'Lead and client workspace controls', 'peracrm' ); ?>">
        <div class="crm-toolbar__row crm-list-workspace-toolbar__row">
          <div class="crm-list-workspace-toolbar__summary">
            <h2><?php echo esc_html( $scope_label ); ?></h2>
            <p><?php echo esc_html__( 'Use the workspace table to scan status, source, advisor ownership, and recent activity before opening individual records.', 'peracrm' ); ?></p>
            <?php if ( '' !== $clients_active_filter_label ) : ?>
              <div class="crm-list-workspace-toolbar__active-filter" aria-live="polite">
                <span class="crm-chip crm-chip--status"><?php echo esc_html( sprintf( __( 'Showing: %s', 'peracrm' ), $clients_active_filter_label ) ); ?></span>
                <a class="btn btn--ghost btn--blue crm-list-workspace-toolbar__clear-filter" href="<?php echo esc_url( add_query_arg( array( 'type' => $clients_type_view, 'client_group' => $client_group ), home_url( '/crm/clients/' ) ) ); ?>"><?php esc_html_e( 'Clear', 'peracrm' ); ?></a>
              </div>
            <?php endif; ?>
            <div class="crm-meta-line crm-list-workspace-toolbar__meta">
              <span><strong><?php esc_html_e( 'Showing:', 'peracrm' ); ?></strong> <?php echo esc_html( sprintf( __( '%1$d–%2$d of %3$d', 'peracrm' ), $from, $to, $total ) ); ?></span>
              <span><strong><?php esc_html_e( 'Scope:', 'peracrm' ); ?></strong> <?php echo esc_html( $scope_label ); ?></span>
              <?php if ( ! empty( $active_filter_bits ) ) : ?>
                <span><strong><?php esc_html_e( 'Filters:', 'peracrm' ); ?></strong> <?php echo esc_html( implode( ' • ', $active_filter_bits ) ); ?></span>
              <?php endif; ?>
            </div>
          </div>
          <div class="crm-toolbar-actions crm-list-workspace-toolbar__actions">
            <div class="crm-type-toggle crm-action-group crm-action-group--toolbar" data-crm-clients-type-toggle role="group" aria-label="<?php echo esc_attr__( 'Lead or client listing', 'peracrm' ); ?>">
              <a <?php echo 'leads' === $clients_type_view ? 'aria-current="page"' : ''; ?> class="btn <?php echo esc_attr( 'leads' === $clients_type_view ? 'btn--solid' : 'btn--ghost' ); ?> btn--blue crm-action-group__item" href="<?php echo esc_url( add_query_arg( array_filter( array( 'type' => 'leads', 'client_group' => $client_group, 'q' => $filter_q, 'stage' => $filter_stage, 'advisor' => $filter_advisor, 'filter' => $clients_active_filter, 'clients_view' => $requested_clients_view ), static function ( $value ) { return '' !== $value && 0 !== $value; } ), home_url( '/crm/clients/' ) ) ); ?>"><?php esc_html_e( 'Leads', 'peracrm' ); ?></a>
              <a <?php echo 'clients' === $clients_type_view ? 'aria-current="page"' : ''; ?> class="btn <?php echo esc_attr( 'clients' === $clients_type_view ? 'btn--solid' : 'btn--ghost' ); ?> btn--blue crm-action-group__item" href="<?php echo esc_url( add_query_arg( array_filter( array( 'type' => 'clients', 'client_group' => $client_group, 'q' => $filter_q, 'stage' => $filter_stage, 'advisor' => $filter_advisor, 'filter' => $clients_active_filter, 'clients_view' => $requested_clients_view ), static function ( $value ) { return '' !== $value && 0 !== $value; } ), home_url( '/crm/clients/' ) ) ); ?>"><?php esc_html_e( 'Clients', 'peracrm' ); ?></a>
              <a <?php echo $is_inactive ? 'aria-current="page"' : ''; ?> class="btn <?php echo esc_attr( $is_inactive ? 'btn--solid' : 'btn--ghost' ); ?> btn--blue crm-action-group__item" href="<?php echo esc_url( add_query_arg( array_filter( array( 'type' => 'inactive', 'client_group' => $client_group, 'q' => $filter_q, 'stage' => $filter_stage, 'advisor' => $filter_advisor, 'filter' => $clients_active_filter, 'clients_view' => $requested_clients_view ), static function ( $value ) { return '' !== $value && 0 !== $value; } ), home_url( '/crm/clients/' ) ) ); ?>"><?php esc_html_e( 'Inactive', 'peracrm' ); ?></a>
            </div>
            <nav class="crm-type-toggle crm-client-category-toggle" aria-label="<?php esc_attr_e( 'Client category', 'peracrm' ); ?>">
              <?php foreach ( $client_group_options as $group_key => $group_label ) : ?>
                <?php $category_args = array_filter( array( 'type' => $is_agent ? 'leads' : $clients_type_view, 'client_group' => $group_key, 'q' => $filter_q, 'stage' => $filter_stage, 'advisor' => $filter_advisor, 'filter' => $clients_active_filter, 'clients_view' => $requested_clients_view ), static function ( $value ) { return '' !== $value && 0 !== $value; } ); ?>
                <a class="btn <?php echo esc_attr( $client_group === $group_key ? 'btn--solid' : 'btn--ghost' ); ?> btn--blue" href="<?php echo esc_url( add_query_arg( $category_args, home_url( '/crm/clients/' ) ) ); ?>" <?php echo $client_group === $group_key ? 'aria-current="page"' : ''; ?>><?php echo esc_html( (string) $group_label ); ?></a>
              <?php endforeach; ?>
            </nav>
            <div class="crm-view-toggle crm-view-toggle--secondary" role="group" aria-label="<?php esc_attr_e( 'Display mode', 'peracrm' ); ?>" data-crm-view-toggle data-storage-key="peracrm_clients_view" data-default-desktop="table" data-default-mobile="cards">
              <button type="button" class="btn <?php echo esc_attr( $clients_is_cards_view ? 'btn--solid btn--blue' : 'btn--ghost' ); ?>" data-view="cards" aria-pressed="<?php echo esc_attr( $clients_is_cards_view ? 'true' : 'false' ); ?>"><?php echo esc_html__( 'List view', 'peracrm' ); ?></button>
              <button type="button" class="btn <?php echo esc_attr( $clients_is_cards_view ? 'btn--ghost' : 'btn--solid btn--blue' ); ?>" data-view="table" aria-pressed="<?php echo esc_attr( $clients_is_cards_view ? 'false' : 'true' ); ?>"><?php echo esc_html__( 'Table view', 'peracrm' ); ?></button>
            </div>
          </div>
        </div>
      </section>
      <?php endif; ?>

      <section class="crm-panel-surface crm-section crm-list-workspace crm-list-workspace--table-first" data-crm-view="table" <?php echo $is_header_search ? 'aria-label="' . esc_attr__( 'Search results', 'peracrm' ) . '"' : 'aria-labelledby="crm-leads-table-heading"'; ?>>
        <?php if ( ! $is_header_search ) : ?>
        <header class="crm-section__header">
          <div class="crm-section__heading-group">
            <h2 id="crm-leads-table-heading" class="crm-section__title"><?php echo esc_html( $is_new72 ? __( 'Recent leads', 'peracrm' ) : __( 'Record list', 'peracrm' ) ); ?></h2>
            <p class="crm-section__description"><?php echo esc_html( $is_new72 ? __( 'Scan recent records and open the lead you want to follow up.', 'peracrm' ) : __( 'Desktop defaults to a table-first list so names, status, source, owner, and recency remain visible in a single scan path.', 'peracrm' ) ); ?></p>
          </div>
        </header>
        <?php endif; ?>
        <div class="crm-section__body">
          <div class="crm-leads-table-wrap crm-table-wrap crm-table-wrap--primitive crm-list-workspace__table-wrap" role="region" tabindex="0" aria-label="<?php esc_attr_e( 'Clients', 'peracrm' ); ?>">
            <table class="crm-leads-table crm-table crm-list-workspace__table" data-crm-sort-table>
              <thead>
                <tr>
                  <th aria-sort="none"><button type="button" class="crm-table-sort" data-sort="name" data-sort-type="text"><?php echo esc_html__( 'Name', 'peracrm' ); ?> <span class="peracrm-sort-indicator" aria-hidden="true"></span></button></th>
                  <th aria-sort="none"><button type="button" class="crm-table-sort" data-sort="status" data-sort-type="text"><?php echo esc_html__( 'Status / stage', 'peracrm' ); ?> <span class="peracrm-sort-indicator" aria-hidden="true"></span></button></th>
                  <th aria-sort="none"><button type="button" class="crm-table-sort" data-sort="source" data-sort-type="text" data-sort-empty-last="true"><?php echo esc_html__( 'Source', 'peracrm' ); ?> <span class="peracrm-sort-indicator" aria-hidden="true"></span></button></th>
                  <th aria-sort="none"><button type="button" class="crm-table-sort" data-sort="assigned" data-sort-type="text" data-sort-empty-last="true"><?php echo esc_html__( 'Assigned advisor', 'peracrm' ); ?> <span class="peracrm-sort-indicator" aria-hidden="true"></span></button></th>
                  <th aria-sort="none"><button type="button" class="crm-table-sort" data-sort="health" data-sort-type="text" data-sort-empty-last="true"><?php echo esc_html__( 'Record health', 'peracrm' ); ?> <span class="peracrm-sort-indicator" aria-hidden="true"></span></button></th>
                  <th aria-sort="none"><button type="button" class="crm-table-sort" data-sort="budget" data-sort-type="number" data-sort-empty-last="true"><?php echo esc_html__( 'Budget', 'peracrm' ); ?> <span class="peracrm-sort-indicator" aria-hidden="true"></span></button></th>
                  <th aria-sort="none"><button type="button" class="crm-table-sort" data-sort="next-task" data-sort-type="date" data-sort-empty-last="true"><?php echo esc_html__( 'Next task due', 'peracrm' ); ?> <span class="peracrm-sort-indicator" aria-hidden="true"></span></button></th>
                  <th aria-sort="none"><button type="button" class="crm-table-sort" data-sort="updated" data-sort-type="date"><?php echo esc_html__( 'Last activity', 'peracrm' ); ?> <span class="peracrm-sort-indicator" aria-hidden="true"></span></button></th>
                  <th aria-sort="none"><button type="button" class="crm-table-sort" data-sort="created" data-sort-type="date"><?php echo esc_html__( 'Created', 'peracrm' ); ?> <span class="peracrm-sort-indicator" aria-hidden="true"></span></button></th>
                </tr>
              </thead>
              <tbody>
					<?php if ( empty( $items ) ) : ?>
                <tr>
                  <td class="crm-table__empty" colspan="9"><?php echo esc_html( $is_header_search ? ( ! empty( $leads_data['is_short_search'] ) ? __( 'Enter at least two characters to search.', 'peracrm' ) : __( 'No matching records', 'peracrm' ) ) : __( 'No records found for this scope.', 'peracrm' ) ); ?></td>
                </tr>
					<?php else : ?>
					<?php foreach ( $items as $lead ) : ?>
						<?php
						$engagement_key = sanitize_key( (string) ( $lead['engagement_state'] ?? '' ) );
						$status_label   = isset( $status_labels[ $engagement_key ] ) ? $status_labels[ $engagement_key ] : (string) ( $stages[ $lead['stage'] ] ?? $lead['stage'] );
						?>
                <tr data-sort-row data-row-url="<?php echo esc_url( (string) $lead['crm_url'] ); ?>" data-name="<?php echo esc_attr( strtolower( (string) $lead['title'] ) ); ?>" data-status="<?php echo esc_attr( strtolower( (string) $status_label ) ); ?>" data-source="<?php echo esc_attr( strtolower( (string) ( $lead['source'] ?? '' ) ) ); ?>" data-assigned="<?php echo esc_attr( strtolower( (string) ( $lead['assigned_to'] ?? '' ) ) ); ?>" data-health="<?php echo esc_attr( strtolower( (string) ( $lead['record_health'] ?? '' ) ) ); ?>" data-budget="<?php echo esc_attr( (string) ( $lead['budget_value'] ?? 0 ) ); ?>" data-next-task="<?php echo esc_attr( (string) ( $lead['next_task_due_ts'] ?? 0 ) ); ?>" data-updated="<?php echo esc_attr( (string) ( $lead['updated_ts'] ?? 0 ) ); ?>" data-created="<?php echo esc_attr( (string) ( $lead['created_ts'] ?? 0 ) ); ?>">
                  <td class="crm-table__cell--primary">
                    <div class="crm-table__primary">
                      <span class="crm-record-name-actions">
                        <a href="<?php echo esc_url( (string) $lead['crm_url'] ); ?>"><?php echo esc_html( (string) $lead['title'] ); ?></a>
                        <?php if ( '' !== (string) ( $lead['whatsapp_url'] ?? '' ) ) : ?>
                        <a class="crm-record-whatsapp-link" href="<?php echo esc_url( (string) $lead['whatsapp_url'] ); ?>" target="_blank" rel="noopener noreferrer" aria-label="<?php echo esc_attr( sprintf( __( 'Message %s on WhatsApp', 'peracrm' ), (string) $lead['title'] ) ); ?>" title="<?php esc_attr_e( 'Open WhatsApp', 'peracrm' ); ?>" data-crm-record-action>
                          <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path fill="currentColor" d="M20.5 3.5A11.8 11.8 0 0 0 12.1 0 11.9 11.9 0 0 0 1.9 18L0 24l6.2-1.6A12 12 0 1 0 20.5 3.5ZM12 21.8a9.8 9.8 0 0 1-5-1.4l-.4-.2-3.7 1 1-3.6-.3-.4A9.9 9.9 0 1 1 12 21.8Zm5.5-7.4c-.3-.1-1.7-.9-2-.9-.3-.1-.5-.1-.7.2s-.8.9-1 1.1c-.2.2-.4.2-.7.1-.3-.2-1.3-.5-2.4-1.5-.9-.8-1.5-1.8-1.7-2.1-.2-.3 0-.5.1-.6l.5-.6.3-.5c.1-.2 0-.4 0-.6l-.9-2c-.2-.5-.5-.5-.7-.5H7.7c-.3 0-.6.1-.8.4-.3.3-1 1-1 2.5 0 1.5 1.1 3 1.3 3.2.2.2 2.2 3.4 5.3 4.7.7.3 1.3.5 1.7.6.7.2 1.4.2 1.9.1.6-.1 1.7-.7 1.9-1.4.2-.7.2-1.3.1-1.4-.1-.2-.3-.2-.6-.4Z"/></svg>
                        </a>
                        <?php endif; ?>
                      </span>
                      <span class="crm-table__subtext"><?php echo esc_html( (string) $status_label ); ?></span>
                    </div>
                  </td>
                  <td><span class="crm-chip crm-chip--selected"><?php echo esc_html( 'client' === ( $lead['derived_type'] ?? 'lead' ) ? __( 'Client', 'peracrm' ) : __( 'Lead', 'peracrm' ) ); ?></span>
                        <?php if ( '' !== (string) ( $lead['client_type_label'] ?? '' ) ) : ?><span class="crm-chip"><?php echo esc_html( (string) $lead['client_type_label'] ); ?></span><?php endif; ?>
                        <span class="crm-chip crm-chip--status"><?php echo esc_html( (string) $status_label ); ?></span></td>
                  <td><?php echo esc_html( '' !== (string) ( $lead['source'] ?? '' ) ? (string) $lead['source'] : '—' ); ?></td>
                  <td><?php echo esc_html( '' !== (string) ( $lead['assigned_to'] ?? '' ) ? (string) $lead['assigned_to'] : '—' ); ?></td>
                  <td>
						<?php if ( ! empty( $lead['record_health_badge_html'] ) ) : ?>
							<?php echo wp_kses_post( (string) $lead['record_health_badge_html'] ); ?>
						<?php else : ?>
                    <?php echo esc_html( '' !== (string) ( $lead['record_health'] ?? '' ) ? (string) $lead['record_health'] : '—' ); ?>
						<?php endif; ?>
                  </td>
                  <td><?php echo esc_html( '' !== (string) ( $lead['budget_display'] ?? '' ) ? (string) $lead['budget_display'] : '—' ); ?></td>
                  <td>
						<?php $next_task_due_text = trim( (string) ( $lead['next_task_due'] ?? '' ) ); ?>
						<?php if ( '' !== $next_task_due_text || ! empty( $lead['next_task_due_ts'] ) ) : ?>
                      <span class="<?php echo esc_attr( ! empty( $lead['next_task_overdue'] ) ? 'crm-chip crm-chip--urgent' : ( ! empty( $lead['next_task_today'] ) ? 'crm-chip crm-chip--selected' : 'pill pill--green' ) ); ?>" title="<?php echo esc_attr( (string) ( $lead['next_task_detail'] ?? '' ) ); ?>" aria-label="<?php echo esc_attr( (string) ( $lead['next_task_detail'] ?? '' ) ); ?>"><?php echo esc_html( $next_task_due_text ); ?></span>
							<?php if ( '' !== (string) ( $lead['next_task_detail'] ?? '' ) ) : ?>
                        <span class="crm-table__subtext crm-next-task-detail"><?php echo esc_html( (string) $lead['next_task_detail'] ); ?></span>
							<?php endif; ?>
						<?php else : ?>
                      <a class="btn btn--ghost btn--blue crm-table__add-task-btn" href="<?php echo esc_url( (string) ( $lead['next_task_url'] ?? ( (string) $lead['crm_url'] . '#crm-client-next-actions' ) ) ); ?>"><?php echo esc_html__( 'Add task', 'peracrm' ); ?></a>
						<?php endif; ?>
                  </td>
                  <td><?php echo esc_html( '' !== $lead['last_activity'] ? (string) $lead['last_activity'] : ( '' !== (string) ( $lead['updated'] ?? '' ) ? (string) $lead['updated'] : '—' ) ); ?></td>
                  <td><?php echo esc_html( '' !== (string) ( $lead['created'] ?? '' ) ? (string) $lead['created'] : '—' ); ?></td>
                </tr>
						<?php endforeach; ?>
					<?php endif; ?>
              </tbody>
            </table>
          </div>
        </div>
      </section>

	      <section class="crm-panel-surface crm-section crm-list-workspace crm-list-workspace--rows is-hidden" data-crm-view="cards" aria-labelledby="crm-leads-row-list-heading">
          <header class="crm-section__header">
            <div class="crm-section__heading-group">
              <h2 id="crm-leads-row-list-heading" class="crm-section__title"><?php echo esc_html( $is_new72 ? __( 'Recent leads', 'peracrm' ) : __( 'Structured list view', 'peracrm' ) ); ?></h2>
              <p class="crm-section__description"><?php echo esc_html( $is_new72 ? __( 'Recent leads in your CRM scope.', 'peracrm' ) : __( 'This compact row-list fallback is kept for narrower screens and secondary browsing, not as the main desktop workspace.', 'peracrm' ) ); ?></p>
            </div>
          </header>
          <div class="crm-section__body">
            <?php if ( empty( $items ) ) : ?>
              <p class="crm-overview-empty"><?php echo esc_html( $is_header_search ? ( ! empty( $leads_data['is_short_search'] ) ? __( 'Enter at least two characters to search.', 'peracrm' ) : __( 'No matching records', 'peracrm' ) ) : __( 'No leads found for this scope.', 'peracrm' ) ); ?></p>
            <?php else : ?>
              <ul class="crm-row-list crm-list-workspace__rows">
					<?php foreach ( $items as $lead ) : ?>
						<?php
						$engagement_key = sanitize_key( (string) ( $lead['engagement_state'] ?? '' ) );
						$status_label   = isset( $status_labels[ $engagement_key ] ) ? $status_labels[ $engagement_key ] : (string) ( $stages[ $lead['stage'] ] ?? $lead['stage'] );
						$view_label     = 'client' === ( $lead['derived_type'] ?? 'lead' ) ? __( 'View Client', 'peracrm' ) : __( 'View Lead', 'peracrm' );
						?>
                  <li class="crm-row-list__item">
                    <div class="crm-row-list__content">
                      <div class="crm-row-list__header">
                        <h3 class="crm-row-list__title"><span class="crm-record-name-actions">
                          <a href="<?php echo esc_url( (string) $lead['crm_url'] ); ?>"><?php echo esc_html( (string) $lead['title'] ); ?></a>
                          <?php if ( '' !== (string) ( $lead['whatsapp_url'] ?? '' ) ) : ?>
                          <a class="crm-record-whatsapp-link" href="<?php echo esc_url( (string) $lead['whatsapp_url'] ); ?>" target="_blank" rel="noopener noreferrer" aria-label="<?php echo esc_attr( sprintf( __( 'Message %s on WhatsApp', 'peracrm' ), (string) $lead['title'] ) ); ?>" title="<?php esc_attr_e( 'Open WhatsApp', 'peracrm' ); ?>" data-crm-record-action>
                          <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path fill="currentColor" d="M20.5 3.5A11.8 11.8 0 0 0 12.1 0 11.9 11.9 0 0 0 1.9 18L0 24l6.2-1.6A12 12 0 1 0 20.5 3.5ZM12 21.8a9.8 9.8 0 0 1-5-1.4l-.4-.2-3.7 1 1-3.6-.3-.4A9.9 9.9 0 1 1 12 21.8Zm5.5-7.4c-.3-.1-1.7-.9-2-.9-.3-.1-.5-.1-.7.2s-.8.9-1 1.1c-.2.2-.4.2-.7.1-.3-.2-1.3-.5-2.4-1.5-.9-.8-1.5-1.8-1.7-2.1-.2-.3 0-.5.1-.6l.5-.6.3-.5c.1-.2 0-.4 0-.6l-.9-2c-.2-.5-.5-.5-.7-.5H7.7c-.3 0-.6.1-.8.4-.3.3-1 1-1 2.5 0 1.5 1.1 3 1.3 3.2.2.2 2.2 3.4 5.3 4.7.7.3 1.3.5 1.7.6.7.2 1.4.2 1.9.1.6-.1 1.7-.7 1.9-1.4.2-.7.2-1.3.1-1.4-.1-.2-.3-.2-.6-.4Z"/></svg>
                        </a>
                          <?php endif; ?>
                        </span></h3>
                        <span class="crm-chip crm-chip--selected"><?php echo esc_html( 'client' === ( $lead['derived_type'] ?? 'lead' ) ? __( 'Client', 'peracrm' ) : __( 'Lead', 'peracrm' ) ); ?></span>
                        <?php if ( '' !== (string) ( $lead['client_type_label'] ?? '' ) ) : ?><span class="crm-chip"><?php echo esc_html( (string) $lead['client_type_label'] ); ?></span><?php endif; ?>
                        <span class="crm-chip crm-chip--status"><?php echo esc_html( (string) $status_label ); ?></span>
                      </div>
                      <div class="crm-meta-line">
                        <span><strong><?php esc_html_e( 'Source:', 'peracrm' ); ?></strong> <?php echo esc_html( '' !== (string) ( $lead['source'] ?? '' ) ? (string) $lead['source'] : '—' ); ?></span>
                        <span><strong><?php esc_html_e( 'Advisor:', 'peracrm' ); ?></strong> <?php echo esc_html( '' !== (string) ( $lead['assigned_to'] ?? '' ) ? (string) $lead['assigned_to'] : '—' ); ?></span>
                        <span><strong><?php echo esc_html( $is_new72 ? __( 'Received:', 'peracrm' ) : __( 'Last activity:', 'peracrm' ) ); ?></strong> <?php echo esc_html( $is_new72 ? (string) ( $lead['created'] ?? '—' ) : ( '' !== $lead['last_activity'] ? (string) $lead['last_activity'] : '—' ) ); ?></span>
                      </div>
                      <p class="crm-row-list__summary"><strong><?php esc_html_e( 'Lead status:', 'peracrm' ); ?></strong> <?php echo esc_html( (string) $status_label ); ?><?php echo '' !== (string) ( $lead['disposition'] ?? '' ) ? esc_html( ' • ' . (string) $lead['disposition'] ) : ''; ?></p>
                    </div>
                    <div class="crm-row-list__aside">
                      <a class="btn btn--ghost btn--blue" href="<?php echo esc_url( (string) $lead['crm_url'] ); ?>"><?php echo esc_html( $view_label ); ?></a>
                    </div>
                  </li>
					<?php endforeach; ?>
              </ul>
            <?php endif; ?>
          </div>
        </section>

			<?php
			$request_uri      = isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( (string) $_SERVER['REQUEST_URI'] ) : '/crm/clients/';
			$request_path     = (string) wp_parse_url( $request_uri, PHP_URL_PATH );
			$pagination_root  = 0 === strpos( trailingslashit( $request_path ), '/crm/leads/' ) ? '/crm/leads/' : '/crm/clients/';

			$pagination = paginate_links(
				array(
					'base'      => trailingslashit( home_url( $pagination_root . '%_%' ) ),
					'format'    => 'page/%#%/',
					'current'   => $current_page,
					'total'     => $total_pages,
					'type'      => 'list',
					'prev_text' => __( 'Previous', 'peracrm' ),
					'next_text' => __( 'Next', 'peracrm' ),
					'add_args'  => $is_header_search ? array( 'crm_client_search' => $header_search_term ) : array_filter( array( 'type' => $clients_type_view, 'client_group' => $client_group, 'q' => $filter_q, 'stage' => $filter_stage, 'advisor' => $filter_advisor, 'client_type' => $filter_client_type, 'filter' => $clients_active_filter ), static function ( $value ) { return '' !== $value && 0 !== $value; } ),
				)
			);
			if ( is_string( $pagination ) ) {
				$pagination = str_replace( trailingslashit( $pagination_root ) . 'page/1/', trailingslashit( $pagination_root ), $pagination );
				?>
				<nav class="crm-clients-pagination" aria-label="<?php esc_attr_e( 'Clients pagination', 'peracrm' ); ?>">
					<?php echo wp_kses_post( $pagination ); ?>
				</nav>
				<?php
			}
			?>
      </div>
		<?php endif; ?>
      </div>
      <?php if ( function_exists( 'peracrm_frontend_render_partial' ) ) { peracrm_frontend_render_partial( 'crm-side-nav', array( 'active_view' => $crm_active_view ) ); } ?>
    </div>
  </section>
</main>

<?php
peracrm_frontend_render_shell_footer();
