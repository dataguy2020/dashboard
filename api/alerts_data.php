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

    $where = [sprintf('%s >= NOW()', $endExpression)];
    if ($fields['message_type']) {
        $where[] = sprintf("LOWER(COALESCE(%s, '')) <> 'cancel'", $quote($fields['message_type']));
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
    $rows = $pdo->query($sql)->fetchAll();

    $normalizeTime = static function ($value): ?string {
        $value = trim((string)$value);
        if ($value === '' || preg_match('/^0{4}-0{2}-0{2}/', $value)) {
            return null;
        }
        return $value;
    };
    $normalizeText = static fn($value): string => preg_replace('/\s+/', ' ', trim((string)$value)) ?? '';

    // Newest row wins for a CAP revision of the same geographic segment.
    // Some ingesters persist NWS cancellation messages with message_type
    // "Alert", so message_type alone is not sufficient to identify them.
    $segments = [];
    foreach ($rows as $row) {
        foreach (['effective', 'sent', 'expires', 'ends'] as $dateField) {
            $row[$dateField] = $normalizeTime($row[$dateField] ?? null);
        }
        $row['display_expires'] = $row['ends'] ?: $row['expires'];
        $event = $normalizeText($row['event'] ?? '') ?: 'Weather Alert';
        $headline = $normalizeText($row['headline'] ?? '');
        $description = $normalizeText($row['description'] ?? '');
        if (preg_match('/\\b(?:has been |is )?cancel(?:led|ed)\\b/i', $headline)
            || preg_match('/\\b(?:has been |is )?cancel(?:led|ed)\\b/i', $description)) {
            continue;
        }
        $area = $normalizeText($row['area'] ?? '') ?: 'Area not specified';
        $segmentKey = strtolower(implode('|', [
            $event,
            $area,
            (string)($row['display_expires'] ?? ''),
        ]));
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
            $groups[$groupKey] = $row;
        }

        $groups[$groupKey]['regions'][$area] = $area;
        if ($sourceUrl) {
            $groups[$groupKey]['source_urls'][$sourceUrl] = $sourceUrl;
        }
        $groups[$groupKey]['record_count']++;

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
