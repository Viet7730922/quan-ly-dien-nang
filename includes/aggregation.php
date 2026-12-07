<?php

declare(strict_types=1);

require_once __DIR__ . '/../app/Services/AggregationService.php';

function rebuildAggregates(PDO $pdo, DateTimeInterface $from): array
{
    return (new AggregationService($pdo))->rebuildAggregates($from);
}
