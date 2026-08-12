<?php

declare(strict_types=1);

use MarylandEoc\Http\Endpoint;
use MarylandEoc\Repository\PowerOutageRepository;

require __DIR__ . '/../src/bootstrap.php';

Endpoint::run(static fn(): array => (new PowerOutageRepository(
    db(),
    // Source outage timestamps are stored as GMT/UTC without an offset.
    new DateTimeZone('UTC'),
))->currentZipMetrics());
