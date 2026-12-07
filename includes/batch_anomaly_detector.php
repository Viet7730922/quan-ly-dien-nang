<?php

declare(strict_types=1);

require_once __DIR__ . '/../app/Services/AnomalyDetectorService.php';

function detectHistoricalAnomalies(PDO $pdo, DateTimeInterface $from): array
{
    return (new AnomalyDetectorService($pdo))->detectHistorical($from);
}
