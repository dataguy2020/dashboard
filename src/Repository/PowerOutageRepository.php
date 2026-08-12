<?php

declare(strict_types=1);

namespace MarylandEoc\Repository;

use DateTimeImmutable;
use DateTimeZone;
use PDO;

final class PowerOutageRepository
{
    public function __construct(
        private readonly PDO $pdo,
        private readonly DateTimeZone $timezone,
    ) {
    }

    /** @return array<string, mixed> */
    public function currentZipMetrics(): array
    {
        $latest = $this->pdo->query(
            "SELECT MAX(observed_at) FROM md_power_outages_zip_current WHERE zip_code REGEXP '^[0-9]{5}$'"
        )->fetchColumn();

        if (!$latest) {
            return $this->datedPayload(null, ['zips' => []]);
        }

        $rows = $this->currentZipRows();
        $rows = array_map(
            fn(array $row): array => $this->normalizeZipRow(
                $row,
                $row['observed_at'] ?: $row['last_seen_at'] ?: $row['ingest_time'] ?: null,
            ),
            $rows,
        );

        return $this->datedPayload((string) $latest, ['zips' => $rows]);
    }

    /** @return array<string, mixed> */
    public function currentZipGeoJson(): array
    {
        $sql = "SELECT c.zip_code, c.source_uid, c.outages, c.customers, c.percent_out,
                       c.observed_at, c.first_seen_at, c.last_seen_at, c.ingest_time,
                       s.geometry_json
                FROM (
                    SELECT zip_code, MAX(source_uid) source_uid, MAX(outages) outages,
                           MAX(customers) customers,
                           CASE WHEN MAX(customers) > 0 THEN MAX(outages) / MAX(customers) * 100 ELSE NULL END percent_out,
                           MAX(observed_at) observed_at, MIN(first_seen_at) first_seen_at,
                           MAX(last_seen_at) last_seen_at, MAX(ingest_time) ingest_time
                    FROM md_power_outages_zip_current
                    WHERE zip_code REGEXP '^[0-9]{5}$'
                      AND last_seen_at >= (
                          SELECT MAX(last_seen_at) - INTERVAL 5 MINUTE
                          FROM md_power_outages_zip_current
                      )
                    GROUP BY zip_code
                ) c
                LEFT JOIN md_zip_code_shapes s ON s.zip_code = c.zip_code
                ORDER BY c.outages DESC, c.zip_code";

        $features = [];
        $zips = [];
        $latest = null;

        foreach ($this->pdo->query($sql) as $row) {
            $stamp = $row['observed_at'] ?: $row['last_seen_at'] ?: $row['ingest_time'];
            if ($stamp && ($latest === null || strcmp((string) $stamp, $latest) > 0)) {
                $latest = (string) $stamp;
            }

            $properties = $this->normalizeZipRow($row, $stamp ?: null);
            $zips[] = $properties;
            $geometry = json_decode((string) ($row['geometry_json'] ?? ''), true);
            if (($geometry['type'] ?? null) === 'Feature') {
                $geometry = $geometry['geometry'] ?? null;
            }
            if (is_array($geometry) && !empty($geometry['type']) && !empty($geometry['coordinates'])) {
                $geometry = $this->simplifyGeometry($geometry);
                $features[] = ['type' => 'Feature', 'properties' => $properties, 'geometry' => $geometry];
            }
        }

        $outages = array_sum(array_column($zips, 'outages'));
        $customers = array_sum(array_column($zips, 'customers'));

        return [
            'type' => 'FeatureCollection',
            'features' => $features,
            'zips' => $zips,
            'count' => count($zips),
            'mapped_count' => count($features),
            'active_count' => count(array_filter($zips, static fn(array $zip): bool => $zip['outages'] > 0)),
            'totals' => [
                'outages' => $outages,
                'customers' => $customers,
                'percent_out' => $customers > 0 ? $outages / $customers * 100 : null,
            ],
            'latest' => $latest,
            'latest_epoch' => $latest ? $this->date($latest)->getTimestamp() : null,
            'generated_at' => gmdate('c'),
        ];
    }

    /** @return array<string, mixed> */
    public function currentCounties(): array
    {
        $latest = $this->pdo->query('SELECT MAX(dt_stamp) FROM md_power_outages_county')->fetchColumn();
        if (!$latest) {
            return $this->datedPayload(null, ['counties' => []]);
        }

        $rows = $this->pdo->query(
            'SELECT c.AREA area, c.outages, c.customers, c.percent_out, c.dt_stamp
             FROM md_power_outages_county c
             JOIN (
                 SELECT AREA, MAX(dt_stamp) dt_stamp
                 FROM md_power_outages_county
                 GROUP BY AREA
             ) latest ON latest.AREA = c.AREA AND latest.dt_stamp = c.dt_stamp
             ORDER BY c.outages DESC, c.AREA'
        )->fetchAll();

        $counties = array_map(static fn(array $row): array => [
            'area' => (string) $row['area'],
            'outages' => (int) $row['outages'],
            'customers' => (int) $row['customers'],
            'percent_out' => (float) $row['percent_out'],
            'dt_stamp' => $row['dt_stamp'],
        ], $rows);

        return $this->datedPayload((string) $latest, ['counties' => $counties]);
    }

    /** @return array<string, mixed> */
    public function history(string $range, ?string $zip): array
    {
        if ($zip === null && !$this->zipCustomersAvailable('md_power_outages_zip_history')) {
            return $this->countyStateHistory($range);
        }
        $scope = $zip === null ? 'state' : 'zip';
        $latest = $this->pdo->query(
            "SELECT MAX(observed_at) FROM md_power_outages_zip_history WHERE zip_code REGEXP '^[0-9]{5}$'"
        )->fetchColumn();

        if (!$latest) {
            return ['scope' => $scope, 'zip' => $zip, 'range' => $range, 'latest' => null, 'points' => []];
        }

        $latestDate = $this->date((string) $latest);
        $start = $this->historyStart($latestDate, $range);
        $where = ["zip_code REGEXP '^[0-9]{5}$'"];
        $parameters = [];
        if ($start) {
            $where[] = 'observed_at >= ?';
            $parameters[] = $start->format('Y-m-d H:i:s');
        }
        if ($zip !== null) {
            $where[] = 'zip_code = ?';
            $parameters[] = $zip;
        }

        $aggregate = $zip === null ? 'SUM' : 'MAX';
        $statement = $this->pdo->prepare(sprintf(
            'SELECT observed_at dt_stamp, %1$s(outages) outages, %1$s(customers) customers
             FROM md_power_outages_zip_history
             WHERE %2$s
             GROUP BY observed_at
             ORDER BY observed_at',
            $aggregate,
            implode(' AND ', $where)
        ));
        $statement->execute($parameters);
        $rows = $this->sample($statement->fetchAll(), 1200);

        $points = array_map(function (array $row): array {
            $outages = (int) $row['outages'];
            $customers = (int) $row['customers'];
            $date = $this->date((string) $row['dt_stamp']);
            return [
                'timestamp' => $row['dt_stamp'],
                'timestamp_iso' => $date->format(DATE_ATOM),
                'timestamp_epoch' => $date->getTimestamp(),
                'outages' => $outages,
                'customers' => $customers,
                'percent_out' => $customers > 0 ? $outages / $customers * 100 : null,
            ];
        }, $rows);

        return [
            'scope' => $scope,
            'zip' => $zip,
            'range' => $range,
            'latest' => $latest,
            'timezone' => $this->timezone->getName(),
            'point_count' => count($points),
            'points' => $points,
        ];
    }

    /** @return array<string, mixed> */
    public function snapshot(int $requestedEpoch): array
    {
        if ($requestedEpoch <= 0) {
            $stamp = $this->pdo->query('SELECT MAX(observed_at) FROM md_power_outages_zip_history')->fetchColumn();
        } else {
            $requested = (new DateTimeImmutable('@' . $requestedEpoch))->setTimezone($this->timezone);
            $statement = $this->pdo->prepare(
                'SELECT MAX(observed_at) FROM md_power_outages_zip_history WHERE observed_at <= ?'
            );
            $statement->execute([$requested->format('Y-m-d H:i:s')]);
            $stamp = $statement->fetchColumn();
        }

        if (!$stamp) {
            return ['timestamp' => null, 'timestamp_epoch' => null, 'zips' => []];
        }

        $statement = $this->pdo->prepare(
            "SELECT h.zip_code, MAX(h.outages) outages, MAX(h.customers) customers,
                    MAX(h.percent_out) percent_out, MAX(h.observed_at) observed_at
             FROM md_power_outages_zip_history h
             JOIN (
                 SELECT zip_code, MAX(observed_at) observed_at
                 FROM md_power_outages_zip_history
                 WHERE observed_at <= ? AND zip_code REGEXP '^[0-9]{5}$'
                 GROUP BY zip_code
             ) latest ON latest.zip_code = h.zip_code AND latest.observed_at = h.observed_at
             GROUP BY h.zip_code
             ORDER BY h.zip_code"
        );
        $statement->execute([$stamp]);
        $rows = array_map(static fn(array $row): array => [
            'zip_code' => (string) $row['zip_code'],
            'outages' => (int) $row['outages'],
            'customers' => (int) $row['customers'],
            'percent_out' => (int) $row['customers'] > 0 ? (float) $row['percent_out'] : null,
            'observed_at' => $row['observed_at'],
        ], $statement->fetchAll());

        $date = $this->date((string) $stamp);
        return [
            'timestamp' => (string) $stamp,
            'timestamp_iso' => $date->format(DATE_ATOM),
            'timestamp_epoch' => $date->getTimestamp(),
            'zips' => $rows,
        ];
    }

    /** @return list<array<string, mixed>> */
    private function currentZipRows(): array
    {
        return $this->pdo->query(
            "SELECT zip_code, MAX(source_uid) source_uid, MAX(outages) outages,
                    MAX(customers) customers,
                    CASE WHEN MAX(customers) > 0 THEN MAX(outages) / MAX(customers) * 100 ELSE NULL END percent_out,
                    MAX(observed_at) observed_at, MIN(first_seen_at) first_seen_at,
                    MAX(last_seen_at) last_seen_at, MAX(ingest_time) ingest_time
             FROM md_power_outages_zip_current
             WHERE zip_code REGEXP '^[0-9]{5}$'
               AND last_seen_at >= (
                   SELECT MAX(last_seen_at) - INTERVAL 5 MINUTE
                   FROM md_power_outages_zip_current
               )
             GROUP BY zip_code
             ORDER BY outages DESC, zip_code"
        )->fetchAll();
    }

    private function zipCustomersAvailable(string $table): bool
    {
        return (int) $this->pdo->query(
            "SELECT COALESCE(MAX(customers),0) FROM {$table} WHERE zip_code REGEXP '^[0-9]{5}$'"
        )->fetchColumn() > 0;
    }

    /** @return array<string, mixed> */
    private function countyStateHistory(string $range): array
    {
        $latest = $this->pdo->query('SELECT MAX(dt_stamp) FROM md_power_outages_county')->fetchColumn();
        if (!$latest) {
            return ['scope'=>'state','zip'=>null,'range'=>$range,'latest'=>null,'source'=>'county_fallback','points'=>[]];
        }
        $latestDate = $this->date((string) $latest);
        $start = $this->historyStart($latestDate, $range);
        $sql = 'SELECT dt_stamp, SUM(outages) outages, SUM(customers) customers FROM md_power_outages_county';
        $parameters = [];
        if ($start) {
            $sql .= ' WHERE dt_stamp >= ?';
            $parameters[] = $start->format('Y-m-d H:i:s');
        }
        $sql .= ' GROUP BY dt_stamp ORDER BY dt_stamp';
        $statement = $this->pdo->prepare($sql);
        $statement->execute($parameters);
        $rows = $this->sample($statement->fetchAll(), 1200);
        $points = array_map(function (array $row): array {
            $outages=(int)$row['outages']; $customers=(int)$row['customers']; $date=$this->date((string)$row['dt_stamp']);
            return ['timestamp'=>$row['dt_stamp'],'timestamp_iso'=>$date->format(DATE_ATOM),'timestamp_epoch'=>$date->getTimestamp(),'outages'=>$outages,'customers'=>$customers,'percent_out'=>$customers>0?$outages/$customers*100:null];
        }, $rows);
        return ['scope'=>'state','zip'=>null,'range'=>$range,'latest'=>$latest,'timezone'=>$this->timezone->getName(),'source'=>'county_fallback','point_count'=>count($points),'points'=>$points];
    }

    /** @param array<string, mixed> $extra @return array<string, mixed> */
    private function datedPayload(?string $latest, array $extra): array
    {
        $date = $latest ? $this->date($latest) : null;
        return array_merge([
            'latest' => $latest,
            'latest_iso' => $date?->format(DATE_ATOM),
            'latest_epoch' => $date?->getTimestamp(),
            'timezone' => $this->timezone->getName(),
        ], $extra);
    }

    /** @param array<string, mixed> $row @return array<string, mixed> */
    private function normalizeZipRow(array $row, ?string $stamp): array
    {
        return [
            'zip_code' => (string) $row['zip_code'],
            'source_uid' => $row['source_uid'],
            'outages' => (int) $row['outages'],
            'customers' => (int) $row['customers'],
            'percent_out' => (int) $row['customers'] > 0 ? (float) $row['percent_out'] : null,
            'observed_at' => $stamp,
            'first_seen_at' => $row['first_seen_at'],
            'last_seen_at' => $row['last_seen_at'],
            'ingest_time' => $row['ingest_time'],
        ];
    }

    private function date(string $value): DateTimeImmutable
    {
        return new DateTimeImmutable($value, $this->timezone);
    }

    /** @param array<string, mixed> $geometry @return array<string, mixed> */
    private function simplifyGeometry(array $geometry, int $maximumRingPoints = 300): array
    {
        $simplifyRing = static function (array $ring) use ($maximumRingPoints): array {
            $count = count($ring);
            if ($count <= $maximumRingPoints) {
                return $ring;
            }

            $step = (int) ceil(($count - 1) / ($maximumRingPoints - 1));
            $simplified = [];
            for ($index = 0; $index < $count - 1; $index += $step) {
                $simplified[] = $ring[$index];
            }
            $simplified[] = $simplified[0];
            return $simplified;
        };

        if (($geometry['type'] ?? null) === 'Polygon') {
            $geometry['coordinates'] = array_map($simplifyRing, $geometry['coordinates']);
        } elseif (($geometry['type'] ?? null) === 'MultiPolygon') {
            $geometry['coordinates'] = array_map(
                static fn(array $polygon): array => array_map($simplifyRing, $polygon),
                $geometry['coordinates'],
            );
        }

        return $geometry;
    }

    private function historyStart(DateTimeImmutable $latest, string $range): ?DateTimeImmutable
    {
        return match ($range) {
            '24h' => $latest->modify('-24 hours'),
            '30d' => $latest->modify('-30 days'),
            '90d' => $latest->modify('-90 days'),
            '180d' => $latest->modify('-180 days'),
            '1y' => $latest->modify('-1 year'),
            '3y' => $latest->modify('-3 years'),
            'all' => null,
            default => $latest->modify('-7 days'),
        };
    }

    /** @param list<array<string, mixed>> $rows @return list<array<string, mixed>> */
    private function sample(array $rows, int $maximum): array
    {
        if (count($rows) <= $maximum) {
            return $rows;
        }

        $step = count($rows) / $maximum;
        $sampled = [];
        for ($index = 0.0; (int) $index < count($rows); $index += $step) {
            $sampled[] = $rows[(int) $index];
        }
        if (end($sampled)['dt_stamp'] !== end($rows)['dt_stamp']) {
            $sampled[] = end($rows);
        }
        return $sampled;
    }
}
