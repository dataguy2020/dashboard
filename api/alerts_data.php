<?php
declare(strict_types=1);

/**
 * Return the current/future NWS alerts as operator-facing groups.
 *
 * Processing order:
 * 1. Select only non-cancelled alerts whose actual hazard end (`ends`) or
 *    fallback message expiration (`expires`) has not passed.
 * 2. Exclude cancellation messages and keep only the newest CAP revision for
 *    each event/area/end-time segment.
 * 3. Combine matching geographic segments into one dashboard card.
 */
function current_weather_alert_groups(PDO $pdo): array
{
    $columns = $pdo->query('SHOW COLUMNS FROM weather_alerts')->fetchAll();
    $lookup = [];
    foreach ($columns as $column) {
        $lookup[strtolower((string)$column['Field'])] = (string)$column['Field'];
    }

    $pick = static function (array $choices) use ($lookup): ?string {
        foreach ($choices as $choice) {
            $key = strtolower($choice);
            if (isset($lookup[$key])) {
                return $lookup[$key];
            }
        }
        return null;
    };

    $fields = [
        'id'           => $pick(['alert_id', 'id', 'identifier']),
        'event'        => $pick(['event', 'event_type']),
        'headline'     => $pick(['headline']),
        'description'  => $pick(['description', 'details']),
        'instruction'  => $pick(['instruction', 'instructions']),
        'severity'     => $pick(['severity']),
        'certainty'    => $pick(['certainty']),
        'urgency'      => $pick(['urgency']),
        'area'         => $pick(['area_desc', 'area', 'affected_areas']),
        'effective'    => $pick(['effective', 'onset', 'starts']),
        'sent'         => $pick(['sent', 'received_at', 'created_at']),
        'expires'      => $pick(['expires']),
        'ends'         => $pick(['ends']),
        'status'       => $pick(['status']),
        'message_type' => $pick(['message_type', 'messageType']),
        'response'     => $pick(['response']),
        'source_area'  => $pick(['source_area']),
        'sender'       => $pick(['sender']),
        'sender_name'  => $pick(['sender_name']),
        'last_seen_at' => $pick(['last_seen_at']),
    ];

    if (!$fields['ends'] && !$fields['expires']) {
        return ['groups' => [], 'record_count' => 0, 'event_type_count' => 0];
    }

    $quote = static fn(string $name): string => '`' . str_replace('`', '``', $name) . '`';
    $select = [];
    foreach ($fields as $alias => $column) {
        $select[] = $column
            ? sprintf('%s AS %s', $quote($column), $quote($alias))
            : sprintf('NULL AS %s', $quote($alias));
    }

    if ($fields['ends'] && $fields['expires']) {
        $endExpression = sprintf(
            "COALESCE(NULLIF(%s, '0000-00-00 00:00:00'), NULLIF(%s, '0000-00-00 00:00:00'))",
            $quote($fields['ends']),
            $quote($fields['expires'])
        );
    } elseif ($fields['ends']) {
        $endExpression = sprintf("NULLIF(%s, '0000-00-00 00:00:00')", $quote($fields['ends']));
    } else {
        $endExpression = sprintf("NULLIF(%s, '0000-00-00 00:00:00')", $quote($fields['expires']));
    }

    // Alert timestamps are persisted in the application's configured time zone.
    $now = new DateTimeImmutable('now', new DateTimeZone(APP_TIMEZONE));
    $recentCutoff = $now->modify('-7 days');
    $recentField = $fields['sent'] ?? $fields['effective'] ?? $fields['ends'] ?? $fields['expires'];
    $where = [sprintf('(%s >= :now OR %s >= :recent_cutoff)', $endExpression, $quote($recentField))];
    if ($fields['last_seen_at']) {
        // State feeds poll NWS active alerts every five minutes. If an alert has
        // disappeared from those responses, retain it briefly for transient
        // polling failures, then suppress the stale CAP record even if its
        // original expiration time has not yet passed.
        $where[] = sprintf('%s >= UTC_TIMESTAMP() - INTERVAL 20 MINUTE', $quote($fields['last_seen_at']));
    }
    if ($fields['status']) {
        // CAP Test, Exercise, Draft, and System messages are not operational
        // weather alerts and must not contribute to dashboard alert counts.
        $where[] = sprintf("LOWER(COALESCE(%s, 'actual')) = 'actual'", $quote($fields['status']));
    }

    $sentOrder = $fields['sent'] ? $quote($fields['sent']) : $endExpression;
    $sql = 'SELECT ' . implode(', ', $select)
        . ' FROM weather_alerts WHERE ' . implode(' AND ', $where)
        . ' ORDER BY ' . $sentOrder . ' DESC LIMIT 500';
    $statement = $pdo->prepare($sql);
    $statement->execute([
        'now' => $now->format('Y-m-d H:i:s'),
        'recent_cutoff' => $recentCutoff->format('Y-m-d H:i:s'),
    ]);
    $rows = $statement->fetchAll();

    // NOAA may briefly retain both a superseded alert and its replacement.
    // Keep the newest record only when it is the same event/source area and
    // shares at least one named forecast area; distinct simultaneous alerts
    // remain visible.
    $areaParts = static function ($value): array {
        $parts = preg_split('/\s*;\s*/', mb_strtolower(trim((string)$value))) ?: [];
        return array_values(array_filter(array_map(
            static fn(string $part): string => preg_replace('/\s+/', ' ', trim($part)) ?? '',
            $parts
        )));
    };
    $newestCoverage = [];
    $deduplicatedRows = [];
    foreach ($rows as $row) {
        $messageType = strtolower(trim((string)($row['message_type'] ?? '')));
        $response = strtolower(trim((string)($row['response'] ?? '')));
        $isCancellation = $messageType === 'cancel' || $response === 'allclear';
        $revisionKey = strtolower(implode('|', [
            trim((string)($row['event'] ?? '')),
            trim((string)($row['source_area'] ?? '')),
            trim((string)($row['sender'] ?? '')),
        ]));
        $parts = $areaParts($row['area'] ?? '');
        $overlapsNewer = false;
        if (!$isCancellation && isset($newestCoverage[$revisionKey])) {
            // CAP updates for the same product/source replace any overlapping
            // older coverage. This handles NWS watch reductions and partial
            // replacements without leaving the original broad watch on the map.
            $overlapsNewer = (bool)array_intersect($parts, $newestCoverage[$revisionKey]);
        }
        if (!$overlapsNewer) {
            $deduplicatedRows[] = $row;
        }
        if (!$isCancellation) {
            $newestCoverage[$revisionKey] = array_values(array_unique(array_merge(
                $newestCoverage[$revisionKey] ?? [],
                $parts
            )));
        }
    }
    $rows = $deduplicatedRows;

    $normalizeTime = static function ($value): ?string {
        $value = trim((string)$value);
        if ($value === '' || preg_match('/^0{4}-0{2}-0{2}/', $value)) {
            return null;
        }
        return $value;
    };
    $normalizeText = static fn($value): string => preg_replace('/\s+/', ' ', trim((string)$value)) ?? '';

    // Newest row wins for a CAP revision of the same geographic segment.
    // Cancellations must be retained long enough to suppress older revisions.
    $segments = [];
    $cancelledSegments = [];
    foreach ($rows as $row) {
        foreach (['effective', 'sent', 'expires', 'ends'] as $dateField) {
            $row[$dateField] = $normalizeTime($row[$dateField] ?? null);
        }
        $row['display_expires'] = $row['ends'] ?: $row['expires'];
        $event = $normalizeText($row['event'] ?? '') ?: 'Weather Alert';
        $headline = $normalizeText($row['headline'] ?? '');
        $description = $normalizeText($row['description'] ?? '');
        $area = $normalizeText($row['area'] ?? '') ?: 'Area not specified';
        $segmentKey = strtolower(implode('|', [
            $event,
            $area,
            (string)($row['display_expires'] ?? ''),
        ]));

        // NWS may encode cancellation as a CAP Cancel, an AllClear response,
        // or cancellation text in a nominal Alert message.
        $messageType = strtolower($normalizeText($row['message_type'] ?? ''));
        $response = strtolower($normalizeText($row['response'] ?? ''));
        $isCancelled = $messageType === 'cancel'
            || $response === 'allclear'
            || preg_match('/\\b(?:has been |is )?cancel(?:led|ed)\\b/i', $headline)
            || preg_match('/\\b(?:has been |is )?cancel(?:led|ed)\\b/i', $description);
        if ($isCancelled) {
            $cancelledSegments[$segmentKey] = true;
            unset($segments[$segmentKey]);
            continue;
        }

        // Recent expired alerts are fetched only to find cancellations.
        $displayExpires = $row['display_expires']
            ? new DateTimeImmutable((string)$row['display_expires'], new DateTimeZone(APP_TIMEZONE))
            : null;
        if (!$displayExpires || $displayExpires <= $now || isset($cancelledSegments[$segmentKey])) {
            continue;
        }
        if (!isset($segments[$segmentKey])) {
            $segments[$segmentKey] = $row;
        }
    }

    $now = new DateTimeImmutable('now', new DateTimeZone(APP_TIMEZONE));
    $groups = [];
    foreach ($segments as $row) {
        $event = $normalizeText($row['event'] ?? '') ?: 'Weather Alert';
        $headline = $normalizeText($row['headline'] ?? '');
        $groupKey = strtolower(implode('|', [
            $event,
            (string)($row['effective'] ?? ''),
            (string)($row['display_expires'] ?? ''),
            // Headline is included only after removing common area suffixes.
            preg_replace('/\s+for\s+.+$/i', '', $headline) ?? $headline,
        ]));

        $area = $normalizeText($row['area'] ?? '') ?: 'Area not specified';
        $id = trim((string)($row['id'] ?? ''));
        $sourceUrl = filter_var($id, FILTER_VALIDATE_URL) ? $id : null;

        if (!isset($groups[$groupKey])) {
            $effective = $row['effective']
                ? new DateTimeImmutable((string)$row['effective'], new DateTimeZone(APP_TIMEZONE))
                : null;
            $row['source_url'] = $sourceUrl;
            $row['timing'] = $effective && $effective > $now ? 'future' : 'current';
            $row['regions'] = [];
            $row['source_urls'] = [];
            $row['record_count'] = 0;
            $row['alert_ids'] = [];
            $groups[$groupKey] = $row;
        }

        $groups[$groupKey]['regions'][$area] = $area;
        if ($sourceUrl) {
            $groups[$groupKey]['source_urls'][$sourceUrl] = $sourceUrl;
        }
        $groups[$groupKey]['record_count']++;
        if ($id !== '') $groups[$groupKey]['alert_ids'][$id] = $id;

        // Prefer a useful value over CAP's literal "Unknown" when another
        // segment of the same alert provides one.
        foreach (['severity', 'certainty', 'urgency', 'description', 'instruction'] as $field) {
            $current = trim((string)($groups[$groupKey][$field] ?? ''));
            $candidate = trim((string)($row[$field] ?? ''));
            if (($current === '' || strcasecmp($current, 'unknown') === 0)
                && $candidate !== '' && strcasecmp($candidate, 'unknown') !== 0) {
                $groups[$groupKey][$field] = $candidate;
            }
        }
    }

    $result = array_values(array_map(static function (array $group): array {
        $group['regions'] = array_values($group['regions']);
        $group['alert_ids'] = array_values($group['alert_ids'] ?? []);
        natcasesort($group['regions']);
        $group['regions'] = array_values($group['regions']);
        $group['region_count'] = count($group['regions']);
        $group['area'] = implode('; ', $group['regions']);
        $group['source_urls'] = array_values($group['source_urls']);
        $group['source_url'] = $group['source_urls'][0] ?? $group['source_url'] ?? null;
        $group['group_id'] = hash('sha256', strtolower(implode('|', [
            (string)($group['event'] ?? ''),
            (string)($group['effective'] ?? ''),
            (string)($group['display_expires'] ?? ''),
        ])));
        return $group;
    }, $groups));

    usort($result, static function (array $a, array $b): int {
        $ta = strtotime((string)($a['effective'] ?? $a['sent'] ?? '')) ?: PHP_INT_MAX;
        $tb = strtotime((string)($b['effective'] ?? $b['sent'] ?? '')) ?: PHP_INT_MAX;
        return $ta <=> $tb ?: strcasecmp((string)($a['event'] ?? ''), (string)($b['event'] ?? ''));
    });

    $eventTypes = [];
    foreach ($result as $group) {
        $eventTypes[strtolower((string)($group['event'] ?? 'Weather Alert'))] = true;
    }

    return [
        'groups' => $result,
        'record_count' => count($segments),
        'event_type_count' => count($eventTypes),
    ];
}
