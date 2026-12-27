#!/bin/sh
set -eu
cd /var/www/html
fixture_mode="${1:?single or multi required}"
case "$fixture_mode" in single|multi) ;; *) exit 2 ;; esac
fixture_profile="${2:-full}"
case "$fixture_profile" in full|crm) ;; *) exit 2 ;; esac
for attempt in $(seq 1 60); do
    [ -f wp-config.php ] && break
    sleep 1
done
[ -f wp-config.php ]
if [ "$fixture_mode" = multi ]; then
    wp core multisite-install --url=http://fixture.test --title=Fixture --admin_user=fixture-admin --admin_password=fixture-admin-only --admin_email=admin@example.test --skip-email
    wp site create --slug=crm --title=CRM --email=admin@example.test
    wp config set PERACRM_TARGET_BLOG_ID 2 --raw
    wp rewrite structure '/%postname%/' --hard
    wp --url=http://fixture.test/crm rewrite structure '/%postname%/' --hard
    wp plugin activate peracrm --network
else
    wp core install --url=http://fixture.test --title=Fixture --admin_user=fixture-admin --admin_password=fixture-admin-only --admin_email=admin@example.test --skip-email
    wp rewrite structure '/%postname%/' --hard
    wp plugin activate peracrm
fi
# The full suite and focused suite use the same real CRM fixtures.
run_crm_workspace_fixtures() {
    wp eval-file /tests/client-panels.php
    wp eval-file /tests/client-mailing.php
    wp --user=fixture-admin peracrm campaigns client-mailing-audit --format=json > /var/www/html/client-mailing-audit.json
    wp eval-file /tests/appointments.php

    wp eval-file /tests/appointments-upgrade.php
    wp eval-file /tests/appointments-race.php prepare-create
    wp eval-file /tests/appointments-race.php create-a &
    appointment_a=$!
    wp eval-file /tests/appointments-race.php create-b &
    appointment_b=$!
    wait "$appointment_a"
    wait "$appointment_b"
    wp eval-file /tests/appointments-race.php verify-create
    wp eval-file /tests/appointments-race.php prepare-edit
    wp eval-file /tests/appointments-race.php edit-a &
    appointment_a=$!
    wp eval-file /tests/appointments-race.php edit-b &
    appointment_b=$!
    wait "$appointment_a"
    wait "$appointment_b"
    wp eval-file /tests/appointments-race.php verify-edit
}

# The routine CRM profile uses the same pinned WordPress/MySQL containers and
# fixture guard, but does not run unrelated campaign/provider/race scenarios.
if [ "$fixture_profile" = crm ]; then
    # The live search UI requires at least two characters. Preallocate only
    # disposable private pages so synthetic CRM IDs are representative.
    wp eval 'if (!defined("PERACRM_DISPOSABLE_CAMPAIGN_FIXTURE") || !PERACRM_DISPOSABLE_CAMPAIGN_FIXTURE) { throw new RuntimeException("Fixture guard missing"); } peracrm_with_target_blog(static function () { for ($i = 0; $i < 12; $i++) { $seed = wp_insert_post(["post_type"=>"page","post_status"=>"private","post_title"=>"Synthetic ID search seed"], true); if (is_wp_error($seed) || !$seed) { throw new RuntimeException("Synthetic ID seed failed"); } } });'
    if [ "$fixture_mode" = multi ]; then
        wp plugin activate pera-multilingual --network
    else
        wp plugin activate pera-multilingual
    fi
    wp eval-file /tests/property-instructions.php
    run_crm_workspace_fixtures
    printf 'PASS focused %s WordPress/MySQL CRM fixtures\n' "$fixture_mode"
    exit 0
fi

wp eval-file /tests/assertions.php migrations
wp eval-file /tests/property-instructions.php
rm -f /tmp/peracrm-campaign-holder-ready /tmp/peracrm-campaign-duration-*
wp eval-file /tests/worker.php hold &
holder_pid=$!
for attempt in $(seq 1 100); do
    [ -f /tmp/peracrm-campaign-holder-ready ] && break
    sleep 0.1
done
[ -f /tmp/peracrm-campaign-holder-ready ]
worker_pids=''
for reason in unsubscribe hard_bounce complaint administrative; do
    wp eval-file /tests/worker.php "$reason" &
    worker_pids="$worker_pids $!"
done
wait "$holder_pid"
for worker_pid in $worker_pids; do wait "$worker_pid"; done
wp eval-file /tests/assertions.php concurrency
# Race before acquisition, during DDL, and after a newer successful publication.
wait_for_migration_marker() {
    for attempt in $(seq 1 600); do
        [ -f "$1" ] && return 0
        sleep 0.05
    done
    echo "Missing migration barrier: $1" >&2
    return 1
}
rm -f /tmp/peracrm-migration-*
wp eval-file /tests/migration-worker.php prepare
PERACRM_MIGRATION_WORKER_MODE=race-loser wp eval-file /tests/migration-worker.php race-loser &
migration_loser_pid=$!
wait_for_migration_marker /tmp/peracrm-migration-loser-paused
PERACRM_MIGRATION_WORKER_MODE=race-owner wp eval-file /tests/migration-worker.php race-owner &
migration_owner_pid=$!
wait_for_migration_marker /tmp/peracrm-migration-owner-ready
wait_for_migration_marker /tmp/peracrm-migration-loser-returned
touch /tmp/peracrm-migration-owner-release
wait "$migration_owner_pid"
wait "$migration_loser_pid"
PERACRM_MIGRATION_WORKER_MODE=stale-owner wp eval-file /tests/migration-worker.php stale-owner &
migration_stale_pid=$!
wait_for_migration_marker /tmp/peracrm-migration-stale-released
PERACRM_MIGRATION_WORKER_MODE=successor wp eval-file /tests/migration-worker.php successor &
migration_successor_pid=$!
wait "$migration_stale_pid"
wait "$migration_successor_pid"
wp eval-file /tests/migration-worker.php verify
wp eval-file /tests/management.php

# Isolated control-plane journals do not create campaign/source/recipient rows.
wp eval-file /tests/sns-provisioning.php
wp eval-file /tests/sns-provisioning-http.php
wp eval-file /tests/sns-provisioning-cli.php prepare
provision_url=http://fixture.test
if [ "$fixture_mode" = multi ]; then provision_url=http://fixture.test/crm; fi
wp --url="$provision_url" --user=fixture-admin peracrm campaigns sns-subscription arm --confirm=provision-exact-sns-subscription
wp --url="$provision_url" --user=fixture-admin peracrm campaigns sns-subscription status --confirm=provision-exact-sns-subscription > /tmp/peracrm-sns-provision-cli-status
if wp --url="$provision_url" peracrm campaigns sns-subscription arm --confirm=provision-exact-sns-subscription; then exit 1; fi
if wp --url="$provision_url" --user=fixture-admin peracrm campaigns sns-subscription subscribe --confirm=provision-exact-sns-subscription; then exit 1; fi
wp eval-file /tests/sns-provisioning-cli.php verify
for provision_scenario in receive confirm; do
    rm -f /tmp/peracrm-sns-provision-held /tmp/peracrm-sns-provision-winner /tmp/peracrm-sns-provision-loser /tmp/peracrm-sns-provision-calls
    wp eval-file /tests/sns-provisioning-race.php prepare "$provision_scenario"
    wp eval-file /tests/sns-provisioning-race.php winner "$provision_scenario" &
    provision_winner_pid=$!
    wait_for_migration_marker /tmp/peracrm-sns-provision-held
    wp eval-file /tests/sns-provisioning-race.php loser "$provision_scenario"
    wait "$provision_winner_pid"
    wp eval-file /tests/sns-provisioning-race.php verify "$provision_scenario"
done

wp eval-file /tests/sending-budget.php
wp eval-file /tests/submission-latch.php
for latch_scenario in concurrent crash-before crash-after signal-outage; do
    rm -f /tmp/peracrm-latch-held /tmp/peracrm-latch-winner /tmp/peracrm-latch-loser
    wp eval-file /tests/submission-latch-race.php prepare "$latch_scenario"
    wp eval-file /tests/submission-latch-race.php winner "$latch_scenario" &
    latch_winner_pid=$!
    wait_for_migration_marker /tmp/peracrm-latch-held
    if [ "$latch_scenario" = concurrent ]; then
        wp eval-file /tests/submission-latch-race.php loser "$latch_scenario"
        wait "$latch_winner_pid"
    else
        latch_exit=0
        wait "$latch_winner_pid" || latch_exit=$?
        [ "$latch_exit" -eq 79 ]
        wp eval-file /tests/submission-latch-race.php loser "$latch_scenario"
    fi
    wp eval-file /tests/submission-latch-race.php verify "$latch_scenario"
done
for budget_scenario in overlap daily crash; do
    rm -f /tmp/peracrm-budget-held /tmp/peracrm-budget-winner /tmp/peracrm-budget-loser
    wp eval-file /tests/sending-budget-race.php prepare "$budget_scenario"
    wp eval-file /tests/sending-budget-race.php winner "$budget_scenario" &
    budget_winner_pid=$!
    wait_for_migration_marker /tmp/peracrm-budget-held
    if [ "$budget_scenario" = crash ]; then
        budget_exit=0
        wait "$budget_winner_pid" || budget_exit=$?
        [ "$budget_exit" -eq 78 ]
        wp eval-file /tests/sending-budget-race.php loser "$budget_scenario"
    else
        wp eval-file /tests/sending-budget-race.php loser "$budget_scenario" &
        budget_loser_pid=$!
        wait "$budget_winner_pid"
        wait "$budget_loser_pid"
    fi
    wp eval-file /tests/sending-budget-race.php verify "$budget_scenario"
done

rm -f /tmp/peracrm-phase2-held
wp eval-file /tests/import-worker.php withdraw &
phase2_withdraw_pid=$!
wait_for_migration_marker /tmp/peracrm-phase2-held
wp eval-file /tests/import-worker.php import &
phase2_import_pid=$!
wait "$phase2_withdraw_pid"
wait "$phase2_import_pid"
wp eval-file /tests/import-worker.php setup-public-race
rm -f /tmp/peracrm-phase2-import-held
PERACRM_PHASE2_IMPORT_PAUSE=1 wp eval-file /tests/import-worker.php import-first &
phase2_import_pid=$!
wait_for_migration_marker /tmp/peracrm-phase2-import-held
wp eval-file /tests/import-worker.php public-withdraw &
phase2_public_pid=$!
wait "$phase2_import_pid"
wait "$phase2_public_pid"
wp eval-file /tests/import-worker.php verify
wp eval-file /tests/drafts.php
rm -f /tmp/peracrm-draft-held /tmp/peracrm-draft-result-*
wp eval-file /tests/draft-worker.php first &
draft_first_pid=$!
wait_for_migration_marker /tmp/peracrm-draft-held
wp eval-file /tests/draft-worker.php second &
draft_second_pid=$!
wait "$draft_first_pid"
wait "$draft_second_pid"
wp eval-file /tests/draft-worker.php verify
if [ "$fixture_mode" = multi ]; then
    wp plugin activate pera-multilingual --network
else
    wp plugin activate pera-multilingual
fi
wp eval-file /tests/previews.php
wp eval-file /tests/snapshots.php
for persistence_race in identity identical conflict token-identical token-conflict revoke; do
    rm -f /tmp/peracrm-persistence-held /tmp/peracrm-persistence-winner /tmp/peracrm-persistence-loser
    wp eval-file /tests/recipient-persistence-race.php prepare "$persistence_race"
    wp eval-file /tests/recipient-persistence-race.php winner "$persistence_race" &
    persistence_winner_pid=$!
    wait_for_migration_marker /tmp/peracrm-persistence-held
    wp eval-file /tests/recipient-persistence-race.php loser "$persistence_race" &
    persistence_loser_pid=$!
    wait "$persistence_winner_pid"
    wait "$persistence_loser_pid"
    wp eval-file /tests/recipient-persistence-race.php verify "$persistence_race"
done
# Distinct PHP invocations prove recovery after process memory is gone.
for atomic_race in identical conflict identity-first preparation-first; do
    rm -f /tmp/peracrm-atomic-held /tmp/peracrm-atomic-winner /tmp/peracrm-atomic-loser
    wp eval-file /tests/atomic-preparation-race.php prepare "$atomic_race"
    wp eval-file /tests/atomic-preparation-race.php winner "$atomic_race" &
    atomic_winner_pid=$!
    wait_for_migration_marker /tmp/peracrm-atomic-held
    wp eval-file /tests/atomic-preparation-race.php loser "$atomic_race" &
    atomic_loser_pid=$!
    wait "$atomic_winner_pid"
    wait "$atomic_loser_pid"
    wp eval-file /tests/atomic-preparation-race.php verify "$atomic_race"
done
wp eval-file /tests/output-recovery.php prepare restart
wp eval-file /tests/output-recovery.php recover restart
wp eval-file /tests/output-recovery.php size-create
wp eval-file /tests/output-recovery.php size-recover
for output_race in identical conflict; do
    rm -f /tmp/peracrm-output-held /tmp/peracrm-output-winner /tmp/peracrm-output-loser
    wp eval-file /tests/output-recovery.php prepare "$output_race"
    wp eval-file /tests/output-recovery.php winner "$output_race" &
    output_winner_pid=$!
    wait_for_migration_marker /tmp/peracrm-output-held
    wp eval-file /tests/output-recovery.php loser "$output_race" &
    output_loser_pid=$!
    wait "$output_winner_pid"
    wait "$output_loser_pid"
    wp eval-file /tests/output-recovery.php verify "$output_race"
done
wp eval-file /tests/subscriber-lifecycle.php
for lifecycle_race in delete-register register-delete edit-register register-edit delete-create scope-delete; do
    rm -f /tmp/peracrm-lifecycle-held /tmp/peracrm-lifecycle-winner /tmp/peracrm-lifecycle-loser
    wp eval-file /tests/subscriber-lifecycle-race.php prepare "$lifecycle_race"
    wp eval-file /tests/subscriber-lifecycle-race.php winner "$lifecycle_race" &
    lifecycle_winner_pid=$!
    wait_for_migration_marker /tmp/peracrm-lifecycle-held
    wp eval-file /tests/subscriber-lifecycle-race.php loser "$lifecycle_race" &
    lifecycle_loser_pid=$!
    wait "$lifecycle_winner_pid"
    wait "$lifecycle_loser_pid"
    wp eval-file /tests/subscriber-lifecycle-race.php verify "$lifecycle_race"
done
wp eval-file /tests/freeze.php
wp eval-file /tests/queue.php
for queue_race in prepare-prepare batch-batch batch-cancel cancel-batch pause-schedule cancel-resume; do
    rm -f /tmp/peracrm-queue-held /tmp/peracrm-queue-winner /tmp/peracrm-queue-loser
    wp eval-file /tests/queue-race.php prepare "$queue_race"
    wp eval-file /tests/queue-race.php winner "$queue_race" &
    queue_winner_pid=$!
    wait_for_migration_marker /tmp/peracrm-queue-held
    wp eval-file /tests/queue-race.php loser "$queue_race" &
    queue_loser_pid=$!
    wait "$queue_winner_pid"
    wait "$queue_loser_pid"
    wp eval-file /tests/queue-race.php verify "$queue_race"
done
# Dedicated prepared synthetic source; fake outcomes are confined to separate fixture ledgers.
wp eval-file /tests/queue-race.php prepare pause-schedule
wp eval-file /tests/queue-worker.php
wp eval-file /tests/prepared-worker.php
wp eval-file /tests/worker-preflight.php
wp eval-file /tests/readiness.php
wp eval-file /tests/readiness-ui.php
for integrated_scenario in concurrent crash-before crash-after signal-outage; do
    rm -f /tmp/peracrm-integrated-held /tmp/peracrm-integrated-winner /tmp/peracrm-integrated-loser
    wp eval-file /tests/worker-preflight-race.php prepare "$integrated_scenario"
    wp eval-file /tests/worker-preflight-race.php winner "$integrated_scenario" &
    integrated_winner_pid=$!
    wait_for_migration_marker /tmp/peracrm-integrated-held
    wp eval-file /tests/worker-preflight-race.php loser "$integrated_scenario"
    integrated_exit=0
    wait "$integrated_winner_pid" || integrated_exit=$?
    if [ "$integrated_scenario" = concurrent ]; then [ "$integrated_exit" -eq 0 ]; else [ "$integrated_exit" -eq 79 ]; fi
    wp eval-file /tests/worker-preflight-race.php verify "$integrated_scenario"
done
wp eval-file /tests/sns-receipts.php
wp eval-file /tests/ses-normalization.php
for ses_scenario in duplicate logical conflict withdraw; do
    rm -f /tmp/peracrm-ses-held /tmp/peracrm-ses-winner /tmp/peracrm-ses-loser
    wp eval-file /tests/ses-normalization-race.php prepare "$ses_scenario"
    wp eval-file /tests/ses-normalization-race.php winner "$ses_scenario" &
    ses_winner_pid=$!
    wait_for_migration_marker /tmp/peracrm-ses-held
    wp eval-file /tests/ses-normalization-race.php loser "$ses_scenario" &
    ses_loser_pid=$!
    wait "$ses_winner_pid"
    wait "$ses_loser_pid"
    wp eval-file /tests/ses-normalization-race.php verify "$ses_scenario"
done
wp eval-file /tests/ses-matching.php
wp eval-file /tests/acceptance.php
wp eval-file /tests/worker-acceptance.php
wp eval-file /tests/ses-suppression.php
for suppress_scenario in duplicate logical bounce-complaint complaint-bounce bounce-withdraw withdraw-bounce complaint-withdraw withdraw-complaint triple bounce-delete delete-bounce bounce-identity identity-bounce; do
    rm -f /tmp/peracrm-suppress-held /tmp/peracrm-suppress-winner /tmp/peracrm-suppress-loser /tmp/peracrm-suppress-third
    wp eval-file /tests/ses-suppression-race.php prepare "$suppress_scenario"
    wp eval-file /tests/ses-suppression-race.php winner "$suppress_scenario" &
    suppress_winner_pid=$!
    wait_for_migration_marker /tmp/peracrm-suppress-held
    wp eval-file /tests/ses-suppression-race.php loser "$suppress_scenario" &
    suppress_loser_pid=$!
    if [ "$suppress_scenario" = triple ]; then
        wp eval-file /tests/ses-suppression-race.php third "$suppress_scenario" &
        suppress_third_pid=$!
    fi
    wait "$suppress_winner_pid"
    wait "$suppress_loser_pid"
    if [ "$suppress_scenario" = triple ]; then wait "$suppress_third_pid"; fi
    wp eval-file /tests/ses-suppression-race.php verify "$suppress_scenario"
done
for accept_scenario in event-response response-event duplicate conflict retry-fence; do
    rm -f /tmp/peracrm-accept-held /tmp/peracrm-accept-winner /tmp/peracrm-accept-loser
    wp eval-file /tests/acceptance-race.php prepare "$accept_scenario"
    wp eval-file /tests/acceptance-race.php winner "$accept_scenario" &
    accept_winner_pid=$!
    wait_for_migration_marker /tmp/peracrm-accept-held
    wp eval-file /tests/acceptance-race.php loser "$accept_scenario" &
    accept_loser_pid=$!
    wait "$accept_winner_pid"
    wait "$accept_loser_pid"
    wp eval-file /tests/acceptance-race.php verify "$accept_scenario"
done
for match_scenario in duplicate logical message attempt; do
    rm -f /tmp/peracrm-match-held /tmp/peracrm-match-winner /tmp/peracrm-match-loser
    wp eval-file /tests/ses-matching-race.php prepare "$match_scenario"
    wp eval-file /tests/ses-matching-race.php winner "$match_scenario" &
    match_winner_pid=$!
    wait_for_migration_marker /tmp/peracrm-match-held
    wp eval-file /tests/ses-matching-race.php loser "$match_scenario" &
    match_loser_pid=$!
    wait "$match_winner_pid"
    wait "$match_loser_pid"
    wp eval-file /tests/ses-matching-race.php verify "$match_scenario"
done
for sns_scenario in duplicate conflict; do
    rm -f /tmp/peracrm-sns-held /tmp/peracrm-sns-winner /tmp/peracrm-sns-loser
    wp eval-file /tests/sns-race.php prepare "$sns_scenario"
    wp eval-file /tests/sns-race.php winner "$sns_scenario" &
    sns_winner_pid=$!
    wait_for_migration_marker /tmp/peracrm-sns-held
    wp eval-file /tests/sns-race.php loser "$sns_scenario" &
    sns_loser_pid=$!
    wait "$sns_winner_pid"
    wait "$sns_loser_pid"
    wp eval-file /tests/sns-race.php verify "$sns_scenario"
done

for prepared_race in concurrent withdraw cancel interrupted; do
    rm -f /tmp/peracrm-prepared-held /tmp/peracrm-prepared-winner /tmp/peracrm-prepared-loser
    wp eval-file /tests/prepared-worker-race.php prepare "$prepared_race"
    wp eval-file /tests/prepared-worker-race.php winner "$prepared_race" &
    prepared_winner_pid=$!
    wait_for_migration_marker /tmp/peracrm-prepared-held
    if [ "$prepared_race" = interrupted ]; then
        prepared_exit=0
        wait "$prepared_winner_pid" || prepared_exit=$?
        [ "$prepared_exit" -eq 77 ]
        wp eval-file /tests/prepared-worker-race.php loser "$prepared_race"
    else
        wp eval-file /tests/prepared-worker-race.php loser "$prepared_race" &
        prepared_loser_pid=$!
        wait "$prepared_winner_pid"
        wait "$prepared_loser_pid"
    fi
    wp eval-file /tests/prepared-worker-race.php verify "$prepared_race"
done
wp eval-file /tests/scheduler.php
sh /tests/scheduler-cli.sh
sh /tests/scheduler-race.sh
for worker_race in claim-claim lease-stale crash-before crash-after claim-pause claim-cancel authorize-pause authorize-unsubscribe; do
    rm -f /tmp/peracrm-worker-held /tmp/peracrm-worker-winner /tmp/peracrm-worker-loser
    wp eval-file /tests/worker-race.php prepare "$worker_race"
    if [ "$worker_race" = crash-before ] || [ "$worker_race" = crash-after ]; then
        expected_crash=72
        [ "$worker_race" != crash-after ] || expected_crash=73
        actual_crash=0
        wp eval-file /tests/worker-race.php winner "$worker_race" || actual_crash=$?
        [ "$actual_crash" -eq "$expected_crash" ]
        printf '{}' > /tmp/peracrm-worker-winner
        printf '{}' > /tmp/peracrm-worker-loser
    else
        wp eval-file /tests/worker-race.php winner "$worker_race" &
        worker_winner_pid=$!
        wait_for_migration_marker /tmp/peracrm-worker-held
        wp eval-file /tests/worker-race.php loser "$worker_race" &
        worker_loser_pid=$!
        wait "$worker_winner_pid"
        wait "$worker_loser_pid"
    fi
    wp eval-file /tests/worker-race.php verify "$worker_race"
done
for freeze_race in start-start start-save continue-cancel cancel-continue continue-continue publish-cancel cancel-publish cleanup-start cleanup-resume; do
    rm -f /tmp/peracrm-freeze-held /tmp/peracrm-freeze-winner /tmp/peracrm-freeze-loser
    wp eval-file /tests/freeze-worker.php prepare "$freeze_race"
    wp eval-file /tests/freeze-worker.php winner "$freeze_race" &
    freeze_winner_pid=$!
    wait_for_migration_marker /tmp/peracrm-freeze-held
    wp eval-file /tests/freeze-worker.php loser "$freeze_race" &
    freeze_loser_pid=$!
    wait "$freeze_winner_pid"
    wait "$freeze_loser_pid"
    wp eval-file /tests/freeze-worker.php verify "$freeze_race"
done
wp eval-file /tests/freeze-worker.php restore
wp eval-file /tests/queue-ui-fixture.php
wp eval-file /tests/withdrawal.php
wp eval-file /tests/recipient-preferences.php
for withdrawal_race in withdraw-withdraw revoke-withdraw withdraw-revoke identity-withdraw withdraw-identity delete-withdraw withdraw-delete; do
    rm -f /tmp/peracrm-withdrawal-held /tmp/peracrm-withdrawal-winner /tmp/peracrm-withdrawal-loser
    wp eval-file /tests/withdrawal-race.php prepare "$withdrawal_race"
    wp eval-file /tests/withdrawal-race.php winner "$withdrawal_race" &
    withdrawal_winner_pid=$!
    wait_for_migration_marker /tmp/peracrm-withdrawal-held
    wp eval-file /tests/withdrawal-race.php loser "$withdrawal_race" &
    withdrawal_loser_pid=$!
    wait "$withdrawal_winner_pid"
    wait "$withdrawal_loser_pid"
    wp eval-file /tests/withdrawal-race.php verify "$withdrawal_race"
done
for preference_race in edit-edit revoke-edit edit-revoke identity-edit edit-identity delete-edit edit-delete withdraw-edit edit-withdraw; do
    rm -f /tmp/peracrm-preferences-held /tmp/peracrm-preferences-winner /tmp/peracrm-preferences-loser
    wp eval-file /tests/recipient-preferences-race.php prepare "$preference_race"
    wp eval-file /tests/recipient-preferences-race.php winner "$preference_race" &
    preference_winner_pid=$!
    wait_for_migration_marker /tmp/peracrm-preferences-held
    wp eval-file /tests/recipient-preferences-race.php loser "$preference_race" &
    preference_loser_pid=$!
    wait "$preference_winner_pid"
    wait "$preference_loser_pid"
    wp eval-file /tests/recipient-preferences-race.php verify "$preference_race"
done
wp eval-file /tests/sns-http.php
rm -f /tmp/peracrm-http-held /tmp/peracrm-http-winner /tmp/peracrm-http-loser
wp eval-file /tests/sns-http-race.php prepare
wp eval-file /tests/sns-http-race.php winner &
http_winner_pid=$!
wait_for_migration_marker /tmp/peracrm-http-held
wp eval-file /tests/sns-http-race.php loser &
http_loser_pid=$!
wait "$http_winner_pid"
wait "$http_loser_pid"
wp eval-file /tests/sns-http-race.php verify
wp eval-file /tests/ses-suppression-late.php
printf 'PASS disposable %s WordPress/MySQL fixtures\n' "$fixture_mode"
wp eval-file /tests/event-processing.php
wp eval-file /tests/retention.php
for processing_scenario in duplicate interrupted; do
    rm -f /tmp/peracrm-processing-held /tmp/peracrm-processing-winner /tmp/peracrm-processing-loser
    wp eval-file /tests/event-processing-race.php prepare "$processing_scenario"
    wp eval-file /tests/event-processing-race.php winner "$processing_scenario" &
    processing_winner_pid=$!
    wait_for_migration_marker /tmp/peracrm-processing-held
    if [ "$processing_scenario" = interrupted ]; then
        processing_exit=0
        wait "$processing_winner_pid" || processing_exit=$?
        [ "$processing_exit" -eq 77 ]
        wp eval-file /tests/event-processing-race.php loser "$processing_scenario"
    else
        wp eval-file /tests/event-processing-race.php loser "$processing_scenario" &
        processing_loser_pid=$!
        wait "$processing_winner_pid"
        wait "$processing_loser_pid"
    fi
    wp eval-file /tests/event-processing-race.php verify "$processing_scenario"
done
wp eval-file /tests/suppression-sync.php
for sync_scenario in duplicate interrupted; do
    rm -f /tmp/peracrm-sync-held /tmp/peracrm-sync-winner /tmp/peracrm-sync-loser
    wp eval-file /tests/suppression-sync-race.php prepare "$sync_scenario"
    wp eval-file /tests/suppression-sync-race.php winner "$sync_scenario" &
    sync_winner_pid=$!
    wait_for_migration_marker /tmp/peracrm-sync-held
    if [ "$sync_scenario" = interrupted ]; then
        sync_exit=0
        wait "$sync_winner_pid" || sync_exit=$?
        [ "$sync_exit" -eq 77 ]
        wp eval-file /tests/suppression-sync-race.php loser "$sync_scenario"
    else
        wp eval-file /tests/suppression-sync-race.php loser "$sync_scenario" &
        sync_loser_pid=$!
        wait "$sync_winner_pid"
        wait "$sync_loser_pid"
    fi
    wp eval-file /tests/suppression-sync-race.php verify "$sync_scenario"
done
# Run fixed-mailbox orchestration after existing suites: their source selectors
# intentionally include latest complete jobs regardless of cancellation state.
wp eval-file /tests/internal-test.php
for internal_scenario in concurrent crash-claim crash-before crash-after; do
    rm -f /tmp/peracrm-internal-held /tmp/peracrm-internal-loser /tmp/peracrm-internal-calls
    wp eval-file /tests/internal-test-race.php prepare "$internal_scenario"
    wp eval-file /tests/internal-test-race.php winner "$internal_scenario" &
    internal_winner_pid=$!
    wait_for_migration_marker /tmp/peracrm-internal-held
    wp eval-file /tests/internal-test-race.php loser "$internal_scenario"
    internal_exit=0
    wait "$internal_winner_pid" || internal_exit=$?
    if [ "$internal_scenario" = concurrent ]; then [ "$internal_exit" -eq 0 ]; else [ "$internal_exit" -eq 79 ]; fi
    wp eval-file /tests/internal-test-race.php verify "$internal_scenario"
done
wp eval-file /tests/internal-test-race.php restore
wp eval-file /tests/deployment.php
wp eval-file /tests/ses-operator.php
wp eval-file /tests/ses-internal-probe.php
wp eval-file /tests/internal-campaign-runtime.php
wp eval-file /tests/production-runtime.php
wp eval-file /tests/readiness-ui-fixture.php
readiness_exit=0
wp --user=fixture-admin peracrm campaigns readiness --format=json > /var/www/html/readiness-cli.json || readiness_exit=$?
[ "$readiness_exit" -eq 4 ]
echo 'PASS actual administrator readiness CLI snapshot for browser agreement'
run_crm_workspace_fixtures

# Leave review browser fixtures after suites that intentionally select global source rows.
wp eval-file /tests/delivery-review.php
