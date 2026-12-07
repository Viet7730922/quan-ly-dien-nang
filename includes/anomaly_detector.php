<?php

declare(strict_types=1);

require_once __DIR__ . '/../app/Services/AnomalyDetectorService.php';

function detectReadingAnomalies(PDO $pdo, array $room, array $reading): array
{
    return (new AnomalyDetectorService($pdo))->detectRealtime($room, $reading);
}
