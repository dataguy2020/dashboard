<?php

declare(strict_types=1);

use MarylandEoc\Http\Endpoint;
use MarylandEoc\Http\QueryParameters;
use MarylandEoc\Repository\PowerOutageRepository;

require __DIR__ . '/../src/bootstrap.php';

Endpoint::run(static function (): array {
    $range = QueryParameters::choice(
        'range',
        ['24h', '7d', '30d', '90d', '180d', '1y', '3y', 'all'],
        '7d',
    );
    $scope = QueryParameters::choice('scope', ['state', 'zip'], 'state');
    $zip = $scope === 'zip' ? QueryParameters::zip() : null;

    return (new PowerOutageRepository(db(), new DateTimeZone(APP_TIMEZONE)))
        ->history($range, $zip);
});
