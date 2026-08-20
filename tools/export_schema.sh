#!/usr/bin/env bash

# Export the configured MySQL/MariaDB database definition without table rows.
# The database connection is read from the project's existing PHP config file.

set -euo pipefail

usage() {
    cat <<'USAGE'
Usage: tools/export_schema.sh [--config PATH] [--output PATH] [--no-routines]

Exports tables, views, triggers, routines, and events, but never table data.

Options:
  --config PATH   PHP configuration file to use (default: ./config.php)
  --output PATH   SQL output file (default: ./exports/schema-YYYYmmdd-HHMMSS.sql)
  --no-routines   Do not include stored procedures, functions, or events
  -h, --help      Show this help text
USAGE
}

project_root="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
config_file="$project_root/config.php"
output_file=""
include_routines=1

while [[ $# -gt 0 ]]; do
    case "$1" in
        --config)
            [[ $# -ge 2 ]] || { echo 'Missing value for --config.' >&2; exit 2; }
            config_file="$2"
            shift 2
            ;;
        --output)
            [[ $# -ge 2 ]] || { echo 'Missing value for --output.' >&2; exit 2; }
            output_file="$2"
            shift 2
            ;;
        --no-routines)
            include_routines=0
            shift
            ;;
        -h|--help)
            usage
            exit 0
            ;;
        *)
            echo "Unknown option: $1" >&2
            usage >&2
            exit 2
            ;;
    esac
done

command -v mysqldump >/dev/null 2>&1 || {
    echo 'mysqldump is required. Install the MySQL or MariaDB client tools.' >&2
    exit 3
}

[[ -f "$config_file" ]] || {
    echo "Configuration file not found: $config_file" >&2
    exit 2
}

if [[ -z "$output_file" ]]; then
    output_file="$project_root/exports/schema-$(date -u +%Y%m%d-%H%M%S).sql"
fi

output_dir="$(dirname "$output_file")"
mkdir -p "$output_dir"

client_defaults="$(mktemp "${TMPDIR:-/tmp}/dashboard-mysql.XXXXXX")"
cleanup() {
    rm -f "$client_defaults"
}
trap cleanup EXIT HUP INT TERM
chmod 600 "$client_defaults"

# Build a private MySQL option file rather than passing the password as a
# command-line argument. The PHP config is the source of truth for all values.
php -r '
    require $argv[1];
    foreach (["DB_HOST", "DB_PORT", "DB_NAME", "DB_USER", "DB_PASS"] as $constant) {
        if (!defined($constant)) {
            fwrite(STDERR, "Missing required config constant: {$constant}\n");
            exit(2);
        }
    }
    $quote = static function ($value): string {
        return "\"" . str_replace(["\\", "\""], ["\\\\", "\\\""], (string) $value) . "\"";
    };
    echo "[client]\n";
    echo "host=" . $quote(DB_HOST) . "\n";
    echo "port=" . (int) DB_PORT . "\n";
    echo "user=" . $quote(DB_USER) . "\n";
    echo "password=" . $quote(DB_PASS) . "\n";
' "$config_file" > "$client_defaults"

database_name="$(php -r 'require $argv[1]; echo DB_NAME;' "$config_file")"

# Chesapeake Operations Dashboard schema scope. Keep this list in step with new
# operational migrations. It intentionally excludes Disney, account/role, backup,
# and retired Maryland-only NWPS objects.
schema_objects=(
    aa_county_news airport_reference aviation_metar
    faa_airport_advisories faa_airport_current_status
    federal_roll_call_member_votes federal_roll_call_votes md_firework_permits
    md_power_outages_county md_power_outages_zip_current md_power_outages_zip_history
    md_road_closure_poll_runs md_road_closures_current md_road_closures_history md_road_closures_staging
    md_zip_boundary_metadata md_zip_code_shapes
    nwps_gauges nwps_poll_runs nwps_river_observations nwps_stageflow_current nwps_stageflow_history
    operations_events operations_event_snapshots operations_event_timeline
    operations_event_comments operations_event_media operations_event_snapshot_annotations operations_event_checklist
    usa_state_gas_prices weather_alerts
    vw_md_road_closures_current vw_power_outages_zip_active vw_power_outages_zip_history_latest
)

dump_args=(
    "--defaults-extra-file=$client_defaults"
    --no-data
    --skip-add-drop-table
    --triggers
    --no-tablespaces
    --single-transaction
    --skip-comments
    --default-character-set=utf8mb4
)

if [[ "$include_routines" -eq 1 ]]; then
    dump_args+=(--routines --events)
fi

temporary_output="${output_file}.tmp.$$"
rm -f "$temporary_output"

if ! mysqldump "${dump_args[@]}" "$database_name" "${schema_objects[@]}" > "$temporary_output"; then
    rm -f "$temporary_output"
    echo 'Schema export failed; no output file was created.' >&2
    exit 1
fi

mv "$temporary_output" "$output_file"
printf 'Schema-only export written to %s\n' "$output_file"
