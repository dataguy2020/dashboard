<?php
require __DIR__ . '/../config.php';

safe_endpoint(function (): array {
    /*
     * NiFi/database inserts do not always give every advisory in one polling
     * cycle the exact same received_at value. Selecting only MAX(received_at)
     * can therefore return a single row and omit a companion delay-program
     * row containing avg_delay and max_delay. Read a small snapshot window,
     * then consolidate matching advisories in PHP.
     */
    $latestReceived = db()->query(
        'SELECT MAX(received_at) FROM faa_airport_advisories'
    )->fetchColumn();

    if (!$latestReceived) {
        return [];
    }

    $sql = "
        SELECT
            airport_code,
            event_type,
            reason,
            NULLIF(TRIM(avg_delay), '') AS avg_delay,
            NULLIF(TRIM(max_delay), '') AS max_delay,
            faa_start_time,
            faa_end_time,
            received_at
        FROM faa_airport_advisories
        WHERE received_at BETWEEN DATE_SUB(:latest_received, INTERVAL 15 MINUTE)
                              AND :latest_received_2
          AND airport_code IN ('BWI','DCA','IAD','PHL','JFK','EWR','LGA','CLT')
          AND (
                faa_start_time IS NULL
                OR faa_start_time = '0000-00-00 00:00:00'
                OR faa_start_time <= DATE_ADD(NOW(), INTERVAL 6 HOUR)
              )
          AND (
                faa_end_time IS NULL
                OR faa_end_time = '0000-00-00 00:00:00'
                OR faa_end_time >= NOW()
              )
        ORDER BY received_at DESC, airport_code ASC
    ";

    $statement = db()->prepare($sql);
    $statement->execute([
        'latest_received' => $latestReceived,
        'latest_received_2' => $latestReceived,
    ]);
    $rows = $statement->fetchAll();

    $advisories = [];

    foreach ($rows as $row) {
        foreach (['faa_start_time', 'faa_end_time'] as $dateField) {
            if (isset($row[$dateField]) && preg_match('/^0{4}-0{2}-0{2}/', (string)$row[$dateField])) {
                $row[$dateField] = null;
            }
        }

        $airport = strtoupper(trim((string)($row['airport_code'] ?? '')));
        $sourceEvent = trim((string)($row['event_type'] ?? ''));
        $reason = trim((string)($row['reason'] ?? ''));

        $row['airport_code'] = $airport;
        $row['event_type'] = $sourceEvent;

        /*
         * FAA/NiFi can emit two rows for the same airport advisory: one row
         * contains the weather reason (for example "thunderstorms") and a
         * companion row contains avg_delay/max_delay. Do not include the
         * synthetic display title in the identity key, otherwise those rows
         * remain separate and the weather card incorrectly shows
         * "Not reported" for both delay values.
         */
        $key = implode('|', [
            $airport,
            strtolower($reason),
            (string)($row['faa_start_time'] ?? ''),
            (string)($row['faa_end_time'] ?? ''),
        ]);

        if (!isset($advisories[$key])) {
            $advisories[$key] = $row;
            continue;
        }

        // Preserve the newest row and fill fields from its companion row.
        foreach (['event_type', 'avg_delay', 'max_delay', 'faa_start_time', 'faa_end_time'] as $field) {
            if (empty($advisories[$key][$field]) && !empty($row[$field])) {
                $advisories[$key][$field] = $row[$field];
            }
        }
    }

    // Assign a display title only after companion rows have been consolidated.
    foreach ($advisories as &$advisory) {
        if (trim((string)($advisory['event_type'] ?? '')) === '') {
            $hasDelay = !empty($advisory['avg_delay']) || !empty($advisory['max_delay']);
            $advisory['event_type'] = $hasDelay ? 'Airport Delay Advisory' : 'FAA Advisory';
        }
    }
    unset($advisory);

    $result = array_values($advisories);

    usort($result, static function (array $a, array $b): int {
        $aStart = !empty($a['faa_start_time']) ? strtotime((string)$a['faa_start_time']) : 0;
        $bStart = !empty($b['faa_start_time']) ? strtotime((string)$b['faa_start_time']) : 0;
        $now = time();
        $aUpcoming = $aStart > $now ? 1 : 0;
        $bUpcoming = $bStart > $now ? 1 : 0;

        return [$aUpcoming, $aStart, $a['airport_code'], $a['event_type']]
            <=> [$bUpcoming, $bStart, $b['airport_code'], $b['event_type']];
    });

    return $result;
});
