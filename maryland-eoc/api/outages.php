<?php

declare(strict_types=1);

use MarylandEoc\Http\Endpoint;
use MarylandEoc\Repository\PowerOutageRepository;

require __DIR__ . '/../src/bootstrap.php';

Endpoint::run(static fn(): array => (new PowerOutageRepository(
    db(),
    new DateTimeZone(APP_TIMEZONE),
))->currentZipMetrics());
