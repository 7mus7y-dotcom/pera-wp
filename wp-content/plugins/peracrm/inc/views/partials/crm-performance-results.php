<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$rows = $summary['metric_rows'] ?? array();
$is_deal_metric = 'deals_created' === $metric;
$page_size = 25;
$total = count( $rows );
$last_page = max( 1, (int) ceil( $total / $page_size ) );
$page = isset( $_GET['result_page'] ) && is_scalar( $_GET['result_page'] ) ? max( 1, absint( $_GET['result_page'] ) ) : 1;
$page = min( $page, $last_page );
$page_rows = array_slice( $rows, ( $page - 1 ) * $page_size, $page_size );
$results_url = add_query_arg( 'metric', $metric_key, $performance_url );
$effective_user = function_exists( 'peracrm_get_effective_crm_user_id' ) ? (int) peracrm_get_effective_crm_user_id() : get_current_user_id();
$show_rate = isset( $progress_rate_defs[ $metric_key ] );
?>
<section class="crm-panel-surface crm-section" aria-labelledby="crm-performance-results-title">
  <header class="crm-section__header">
    <div class="crm-section__heading-group">
      <h2 class="crm-section__title" id="crm-performance-results-title"><?php echo esc_html( $metric_labels[ $metric_key ] ); ?></h2>
      <p class="crm-section__description">
        <?php echo esc_html( (string) ( $summary['range']['label'] ?? '' ) ); ?>
        (<?php echo esc_html( substr( (string) ( $summary['range']['date_from'] ?? '' ), 0, 10 ) ); ?>
        – <?php echo esc_html( substr( (string) ( $summary['range']['date_to'] ?? '' ), 0, 10 ) ); ?>)
      </p>
    </div>
    <a class="btn btn--ghost btn--blue" href="<?php echo esc_url( $performance_url ); ?>"><?php esc_html_e( 'Back to Performance · Clear metric filter', 'peracrm' ); ?></a>
  </header>
  <div class="crm-section__body">
    <p>
      <?php
      $count_label = $is_deal_metric ? _n( '%s deal', '%s deals', $total, 'peracrm' ) : _n( '%s client', '%s clients', $total, 'peracrm' );
      echo esc_html( sprintf( $count_label, number_format_i18n( $total ) ) );
      if ( $show_rate ) {
        $lead_count = (int) ( $progress['leads'] ?? 0 );
        echo esc_html( sprintf( __( ' / %1$s leads (%2$s)', 'peracrm' ), number_format_i18n( $lead_count ), $format_percent( (float) ( $progress[ $metric_key ] ?? 0 ) ) ) );
      }
      ?>
    </p>
    <?php if ( ! $page_rows ) : ?>
      <p><?php esc_html_e( 'No matching records in this period.', 'peracrm' ); ?></p>
    <?php else : ?>
      <div class="crm-table-wrap crm-table-wrap--primitive">
        <table class="crm-table">
          <thead>
            <tr>
              <?php if ( $is_deal_metric ) : ?>
                <th scope="col"><?php esc_html_e( 'Deal', 'peracrm' ); ?></th>
                <th scope="col"><?php esc_html_e( 'Created', 'peracrm' ); ?></th>
              <?php endif; ?>
              <th scope="col"><?php esc_html_e( 'Client', 'peracrm' ); ?></th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ( $page_rows as $row ) : ?>
              <?php
              $client_id = $is_deal_metric ? (int) $row['party_id'] : (int) $row;
              $client_url = function_exists( 'pera_crm_get_client_view_url' ) && function_exists( 'peracrm_user_can_access_client' )
                && peracrm_user_can_access_client( $effective_user, $client_id )
                ? pera_crm_get_client_view_url( $client_id ) : '';
              ?>
              <tr>
                <?php if ( $is_deal_metric ) : ?>
                  <td><?php echo esc_html( sprintf( __( 'Deal #%d', 'peracrm' ), (int) $row['id'] ) ); ?></td>
                  <td><?php echo esc_html( (string) $row['created_at'] ); ?></td>
                <?php endif; ?>
                <td>
                  <?php if ( '' !== $client_url ) : ?>
                    <a href="<?php echo esc_url( $client_url ); ?>"><?php echo esc_html( pera_crm_get_lead_name( $client_id ) ); ?></a>
                  <?php else : ?>
                    <?php esc_html_e( 'Client record unavailable', 'peracrm' ); ?>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
    <?php if ( $last_page > 1 ) : ?>
      <nav aria-label="<?php esc_attr_e( 'Results pages', 'peracrm' ); ?>" class="crm-action-group">
        <?php if ( $page > 1 ) : ?>
          <a class="btn btn--ghost btn--blue" href="<?php echo esc_url( add_query_arg( 'result_page', $page - 1, $results_url ) ); ?>"><?php esc_html_e( 'Previous', 'peracrm' ); ?></a>
        <?php endif; ?>
        <span><?php echo esc_html( sprintf( __( 'Page %1$d of %2$d', 'peracrm' ), $page, $last_page ) ); ?></span>
        <?php if ( $page < $last_page ) : ?>
          <a class="btn btn--ghost btn--blue" href="<?php echo esc_url( add_query_arg( 'result_page', $page + 1, $results_url ) ); ?>"><?php esc_html_e( 'Next', 'peracrm' ); ?></a>
        <?php endif; ?>
      </nav>
    <?php endif; ?>
  </div>
</section>
