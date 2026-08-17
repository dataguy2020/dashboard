<?php
declare(strict_types=1);

require __DIR__ . "/../config.php";

safe_endpoint(static function (): array {
    $latestByArea = "SELECT AREA, MAX(dt_stamp) AS dt_stamp FROM md_power_outages_county GROUP BY AREA";
    $statement = db()->query("SELECT c.AREA AS area, c.outages, c.customers, c.percent_out, c.dt_stamp FROM md_power_outages_county c INNER JOIN ({$latestByArea}) latest ON latest.AREA = c.AREA AND latest.dt_stamp = c.dt_stamp ORDER BY c.AREA");
    $outages = [];
    $sourceObservedAt = null;
    foreach ($statement as $row) {
        $outages[strtolower(trim((string) $row["area"]))] = $row;
        if ($sourceObservedAt === null || (string) $row["dt_stamp"] > $sourceObservedAt) {
            $sourceObservedAt = (string) $row["dt_stamp"];
        }
    }

    $geojson = json_decode((string) file_get_contents(__DIR__ . "/../assets/data/mid-atlantic-counties.geojson"), true);
    $features = [];
    foreach (($geojson["features"] ?? []) as $feature) {
        $properties = $feature["properties"] ?? [];
        if (($properties["STATE"] ?? null) !== "24") {
            continue;
        }
        $area = ($properties["GEOID"] ?? null) === "24510" ? "Baltimore City" : (string) ($properties["BASENAME"] ?? "");
        $record = $outages[strtolower(trim($area))] ?? null;
        $features[] = [
            "type" => "Feature",
            "properties" => [
                "area" => $area,
                "outages" => (int) ($record["outages"] ?? 0),
                "customers" => (int) ($record["customers"] ?? 0),
                "percent_out" => (float) ($record["percent_out"] ?? 0),
                "observed_at" => $record["dt_stamp"] ?? null,
            ],
            "geometry" => $feature["geometry"] ?? null,
        ];
    }

    return [
        "type" => "FeatureCollection",
        "features" => $features,
        "source_observed_at" => $sourceObservedAt,
    ];
});
