# Chesapeake Operations Dashboard 4.2.1.1

## Database compatibility

This release is aligned with the supplied `dashboard(2).sql` schema. It uses:

- `faa_airport_current_status.active = 1` for the Current FAA view.
- `faa_airport_advisories` and `observed_active` for retained advisory history.
- The expanded FAA fields for ground-stop periods, delay comparisons, facilities, comments, and raw advisory text.
- `md_power_outages_zipcode_current` joined to `md_zip_code_shapes` for the optional ZIP outage map overlay.

## Deployment

Deploy the application files over the existing dashboard release and retain the server-specific `config.php`. The new ZIP endpoint is `api/outages_zip.php`. No schema migration is required when using the supplied database dump.

## Notes

The ZIP layer is disabled by default to keep the statewide county view uncluttered. Enable **ZIP-code outages** in the Layer Manager.
