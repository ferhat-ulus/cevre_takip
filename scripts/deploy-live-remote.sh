#!/usr/bin/env bash
set -Eeuo pipefail

release="${1:?release identifier is required}"
case "$release" in
    (*[!0-9-]*) echo "Invalid release identifier" >&2; exit 2 ;;
esac

app_dir="/var/www/cevre-takip"
archive="/home/ulusdeploy/portal-build-${release}.tar.gz"
stage_dir="/home/ulusdeploy/deploy-${release}"
previous_build="${app_dir}/public/build.previous.${release}"

cd "$app_dir"
test -f "$archive"
test -f public/build/manifest.json
test ! -e "$previous_build"

git fetch origin main
incoming_files="$(git diff --name-only HEAD..origin/main)"
migration_files="$(grep '^database/migrations/' <<< "$incoming_files" || true)"
while IFS= read -r migration; do
    [[ -z "$migration" ]] && continue
    case "$migration" in
        database/migrations/2026_12_30_090000_link_personal_plans_to_visits.php) ;;
        database/migrations/2026_11_27_090000_add_request_reason_to_visit_approval_requests.php|database/migrations/2026_11_30_090000_create_personal_work_plans_table.php|database/migrations/2026_11_30_150000_create_offer_tracking_tables.php|database/migrations/2026_11_30_170000_add_cdhs_pricing_snapshot_to_offers_table.php|database/migrations/2026_11_30_180000_add_note_to_offers_table.php|database/migrations/2026_12_03_100000_create_offer_revision_histories.php|database/migrations/2026_12_03_110000_create_offer_deletion_requests_table.php|database/migrations/2026_12_04_090000_add_visit_completion_and_requester_notifications.php|database/migrations/2026_12_04_120000_create_tmgd_tracking_tables.php|database/migrations/2026_12_04_140000_add_tmgd_lifecycle_and_annual_approval.php|database/migrations/2026_12_07_090000_create_tmgd_training_records_table.php|database/migrations/2026_12_08_090000_create_tmgd_training_record_histories_table.php|database/migrations/2026_12_08_120000_create_accounting_module_tables.php|database/migrations/2026_12_08_180000_add_due_days_to_accounting_receivables.php|database/migrations/2026_12_08_200000_add_accounting_service_sections.php|database/migrations/2026_12_11_090000_create_accounting_engagements.php|database/migrations/2026_12_11_100000_add_cdhs_service_cadence.php|database/migrations/2026_12_11_110000_import_cdhs_scopes_from_cily.php|database/migrations/2026_12_11_120000_apply_explicit_cily_scope_decisions.php|database/migrations/2026_12_11_130000_apply_followup_cily_scope_decisions.php|database/migrations/2026_12_11_140000_apply_approved_cily_matches.php|database/migrations/2026_12_11_150000_apply_final_cily_scope_decisions.php|database/migrations/2026_12_11_160000_reaffirm_approved_cily_scopes.php|database/migrations/2026_12_11_170000_set_empty_permit_profiles_outside_scope.php|database/migrations/2026_12_11_180000_add_offer_contacts_and_note_history.php|database/migrations/2026_12_11_190000_add_contract_renewal_offer_status.php|database/migrations/2026_12_09_090000_allow_unassigned_historical_offer_preparers.php|database/migrations/2026_12_09_100000_recalculate_offer_followups_business_days.php|database/migrations/2026_12_16_120000_add_calendar_query_indexes_to_visits.php|database/migrations/2026_12_16_090000_create_environment_invoice_information_tables.php|database/migrations/2026_12_17_090000_add_tmgd_visit_notifications_contacts_and_change_requests.php|database/migrations/2026_12_17_100000_create_firm_name_change_requests_table.php|database/migrations/2026_12_17_110000_create_tmgd_facility_name_change_requests_table.php|database/migrations/2026_12_18_090000_create_environment_permit_roadmap_tables.php|database/migrations/2026_12_22_090000_add_additional_contacts_to_tmgd_facilities.php) ;;
        *)
            echo "An unreviewed database migration is present. Deployment stopped for manual review:" >&2
            printf '%s\n' "$migration" >&2
            exit 3
            ;;
    esac
done <<< "$migration_files"
if [[ -n "$migration_files" && "$(wc -l <<< "$migration_files" | tr -d ' ')" -gt 2 ]]; then
    echo "An unreviewed database migration is present. Deployment stopped for manual review:" >&2
    printf '%s\n' "$migration_files" >&2
    exit 3
fi
if grep -Fxq 'config/waste_backup.php' <<< "$incoming_files"; then
    echo "The incoming update touches the server-specific backup configuration. Deployment stopped." >&2
    exit 4
fi

tracked_changes="$(git status --porcelain --untracked-files=no | grep -v 'config/waste_backup.php' || true)"
if [[ -n "$tracked_changes" ]]; then
    echo "Other server-side tracked changes were found. Deployment stopped to preserve them:" >&2
    printf '%s\n' "$tracked_changes" >&2
    exit 5
fi

echo "Creating database backup..."
php artisan backup:run --only-db
bash /usr/local/bin/uluscevre-google-drive-backup

echo "Updating application code..."
git merge --ff-only origin/main

if [[ -n "$migration_files" ]]; then
    echo "Applying reviewed database migrations..."
    while IFS= read -r migration; do
        [[ -z "$migration" ]] && continue
        php artisan migrate --force --path="$migration"
    done <<< "$migration_files"
fi

mkdir -p "$stage_dir"
tar -xzf "$archive" -C "$stage_dir"
test -f "$stage_dir/build/manifest.json"
test -d "$stage_dir/build/assets"

echo "Preserving the current frontend at $previous_build"
cp -a public/build "$previous_build"
cp -a "$stage_dir/build/assets/." public/build/assets/
install -m 644 "$stage_dir/build/manifest.json" public/build/manifest.json.new
mv -f public/build/manifest.json.new public/build/manifest.json

php artisan config:clear
php artisan route:clear
php artisan view:clear

http_code="$(curl -sS -L -o /dev/null -w '%{http_code}' https://portal.uluscevre.com.tr)"
printf 'Portal HTTP %s\n' "$http_code"
case "$http_code" in
    2??) ;;
    *) echo "Portal health check failed. Previous frontend remains at $previous_build" >&2; exit 6 ;;
esac

printf 'Live commit: '
git rev-parse --short HEAD
echo "Database backup copied to Google Drive; prior frontend preserved."
