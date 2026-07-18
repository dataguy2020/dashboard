<?php

declare(strict_types=1);

require __DIR__ . '/../config.php';

safe_endpoint(function (): array {
    $latestMetar = "
        SELECT m.*
        FROM aviation_metar m
        INNER JOIN (
            SELECT
                station_id,
                MAX(obs_time) AS obs_time
            FROM aviation_metar
            GROUP BY station_id
        ) latest
            ON latest.station_id = m.station_id
           AND latest.obs_time = m.obs_time
    ";

    $sql = "
        SELECT
            m.station_id,
            m.obs_time,
            m.raw_observation,
            m.temp_c,
            m.dewpoint_c,
            m.wind_dir_degrees,
            m.wind_speed_kt,
            m.wind_gust_kt,
            m.visibility_statute_mi,
            m.altim_in_hg,
            m.flight_category,
            m.created_at,

            a.airport_name,
            a.city AS airport_city,
            a.state AS airport_state,
            a.county AS airport_county,
            a.latitude,
            a.longitude,
            a.elevation_ft,
            a.faa_id,
            a.airport_type,
            a.facility_status,
            a.effective_date

        FROM ($latestMetar) m

        LEFT JOIN airport_reference a
            ON (
                UPPER(TRIM(a.station_id)) = UPPER(TRIM(m.station_id))

                OR UPPER(TRIM(a.faa_id)) =
                   UPPER(TRIM(m.station_id))

                OR UPPER(CONCAT('K', TRIM(a.faa_id))) =
                   UPPER(TRIM(m.station_id))
            )

        ORDER BY
            CASE
                WHEN a.latitude IS NULL
                  OR a.longitude IS NULL
                THEN 1
                ELSE 0
            END,
            COALESCE(a.state, ''),
            COALESCE(a.airport_name, m.station_id),
            m.station_id
    ";

    try {
        $statement = db()->query($sql);

        if ($statement === false) {
            throw new RuntimeException(
                'The METAR database query returned false.'
            );
        }

        $rows = $statement->fetchAll(PDO::FETCH_ASSOC);

        foreach ($rows as &$row) {
            $row['latitude'] = normalizeNullableFloat(
                $row['latitude'] ?? null
            );

            $row['longitude'] = normalizeNullableFloat(
                $row['longitude'] ?? null
            );

            $row['elevation_ft'] = normalizeNullableFloat(
                $row['elevation_ft'] ?? null
            );

            $row['temp_c'] = normalizeNullableFloat(
                $row['temp_c'] ?? null
            );

            $row['dewpoint_c'] = normalizeNullableFloat(
                $row['dewpoint_c'] ?? null
            );

            $row['wind_dir_degrees'] = normalizeNullableFloat(
                $row['wind_dir_degrees'] ?? null
            );

            $row['wind_speed_kt'] = normalizeNullableFloat(
                $row['wind_speed_kt'] ?? null
            );

            $row['wind_gust_kt'] = normalizeNullableFloat(
                $row['wind_gust_kt'] ?? null
            );

            $row['altim_in_hg'] = normalizeNullableFloat(
                $row['altim_in_hg'] ?? null
            );

            $row['flight_category'] = strtoupper(
                trim((string) ($row['flight_category'] ?? ''))
            );
        }

        unset($row);

        // Return the rows directly so safe_endpoint() produces the same
        // response shape used by the other dashboard endpoints:
        // { "ok": true, "data": [ ... ] }
        return $rows;
    } catch (Throwable $e) {
        error_log(
            'METAR endpoint database error: ' . $e->getMessage()
        );

        throw new RuntimeException(
            'Unable to load METAR airport data. ' .
            'Database error: ' . $e->getMessage(),
            0,
            $e
        );
    }
});

/**
 * Convert a nullable numeric database value to float.
 */
function normalizeNullableFloat(mixed $value): ?float
{
    if ($value === null || $value === '') {
        return null;
    }

    if (!is_numeric($value)) {
        return null;
    }

    return (float) $value;
}

/**
 * Count airports with valid coordinates.
 *
 * @param array<int, array<string, mixed>> $rows
 */
function countMappedAirports(array $rows): int
{
    $count = 0;

    foreach ($rows as $row) {
        if (
            isset($row['latitude'], $row['longitude']) &&
            is_numeric($row['latitude']) &&
            is_numeric($row['longitude'])
        ) {
            $count++;
        }
    }

    return $count;
}

/**
 * Count airports missing valid coordinates.
 *
 * @param array<int, array<string, mixed>> $rows
 */
function countUnmappedAirports(array $rows): int
{
    return count($rows) - countMappedAirports($rows);
}
