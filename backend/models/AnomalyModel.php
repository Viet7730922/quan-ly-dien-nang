<?php

declare(strict_types=1);

/**
 * Model quản lý Cảnh báo bất thường (anomalies - Học phần 04, 05).
 */
class AnomalyModel extends BaseModel
{
    public function countOpen(): int
    {
        return (int) $this->pdo->query(
            'SELECT COUNT(*) FROM anomalies WHERE is_resolved = 0'
        )->fetchColumn();
    }

    public function getRecentOpen(int $limit = 6): array
    {
        $statement = $this->pdo->prepare(
            "SELECT a.*, r.room_code, r.room_name
             FROM anomalies a
             JOIN rooms r ON r.id = a.room_id
             WHERE a.is_resolved = 0
             ORDER BY FIELD(a.severity, 'critical', 'high', 'medium', 'low'), a.detected_at DESC
             LIMIT ?"
        );
        $statement->bindValue(1, $limit, PDO::PARAM_INT);
        $statement->execute();

        return $statement->fetchAll();
    }

    public function countOpenBySeverity(): array
    {
        return $this->pdo->query(
            "SELECT severity, COUNT(*) AS total
             FROM anomalies
             WHERE is_resolved = 0
             GROUP BY severity"
        )->fetchAll(PDO::FETCH_KEY_PAIR);
    }

    public function getFiltered(
        string $status = 'open',
        string $severity = '',
        ?int $roomId = null,
        int $limit = 200,
        bool $orderBySeverity = true,
        string $anomalyType = '',
        int $offset = 0,
        ?string $fromUtc = null,
        ?string $toExclusiveUtc = null
    ): array {
        [$where, $parameters] = $this->filteredConditions(
            $status,
            $severity,
            $roomId,
            $anomalyType,
            $fromUtc,
            $toExclusiveUtc
        );
        $orderBy = $orderBySeverity
            ? "a.is_resolved, FIELD(a.severity, 'critical', 'high', 'medium', 'low'), a.detected_at DESC, a.id DESC"
            : 'a.detected_at DESC, a.id DESC';

        $statement = $this->pdo->prepare(
            "SELECT a.*, r.room_code, r.room_name
             FROM anomalies a
             JOIN rooms r ON r.id = a.room_id
             $where
             ORDER BY $orderBy
             LIMIT ? OFFSET ?"
        );
        $index = 1;
        foreach ($parameters as $param) {
            $statement->bindValue($index++, $param);
        }
        $statement->bindValue($index++, $limit, PDO::PARAM_INT);
        $statement->bindValue($index, max(0, $offset), PDO::PARAM_INT);
        $statement->execute();

        return $statement->fetchAll();
    }

    public function countFiltered(
        string $status = 'open',
        string $severity = '',
        ?int $roomId = null,
        string $anomalyType = '',
        ?string $fromUtc = null,
        ?string $toExclusiveUtc = null
    ): int {
        [$where, $parameters] = $this->filteredConditions(
            $status,
            $severity,
            $roomId,
            $anomalyType,
            $fromUtc,
            $toExclusiveUtc
        );
        $statement = $this->pdo->prepare(
            "SELECT COUNT(*)
             FROM anomalies a
             JOIN rooms r ON r.id = a.room_id
             $where"
        );
        $statement->execute($parameters);

        return (int) $statement->fetchColumn();
    }

    private function filteredConditions(
        string $status,
        string $severity,
        ?int $roomId,
        string $anomalyType,
        ?string $fromUtc,
        ?string $toExclusiveUtc
    ): array {
        $allowedSeverities = ['low', 'medium', 'high', 'critical'];
        $allowedTypes = ['zscore', 'moving_avg', 'night_high', 'sudden_spike', 'missing_data', 'overload', 'power_outage'];
        $conditions = [];
        $parameters = [];

        if ($roomId !== null) {
            $conditions[] = 'a.room_id = ?';
            $parameters[] = $roomId;
        }
        if (in_array($severity, $allowedSeverities, true)) {
            $conditions[] = 'a.severity = ?';
            $parameters[] = $severity;
        }
        if (in_array($anomalyType, $allowedTypes, true)) {
            $conditions[] = 'a.anomaly_type = ?';
            $parameters[] = $anomalyType;
        }
        if ($fromUtc !== null) {
            $conditions[] = 'a.detected_at >= ?';
            $parameters[] = $fromUtc;
        }
        if ($toExclusiveUtc !== null) {
            $conditions[] = 'a.detected_at < ?';
            $parameters[] = $toExclusiveUtc;
        }
        if ($status === 'open') {
            $conditions[] = 'a.is_resolved = 0';
        } elseif ($status === 'resolved') {
            $conditions[] = 'a.is_resolved = 1';
        }

        $where = $conditions ? 'WHERE ' . implode(' AND ', $conditions) : '';

        return [$where, $parameters];
    }

    public function resolveById(int $id): int
    {
        $statement = $this->pdo->prepare(
            'UPDATE anomalies
             SET is_resolved = 1, resolved_at = UTC_TIMESTAMP()
             WHERE id = ?'
        );
        $statement->execute([$id]);

        return $statement->rowCount();
    }

    public function resolveMany(array $ids): int
    {
        $cleanIds = array_values(array_unique(array_filter(array_map('intval', $ids), static fn (int $id): bool => $id > 0)));
        if (!$cleanIds) {
            return 0;
        }

        $placeholders = implode(',', array_fill(0, count($cleanIds), '?'));
        $statement = $this->pdo->prepare(
            "UPDATE anomalies
             SET is_resolved = 1, resolved_at = UTC_TIMESTAMP()
             WHERE id IN ($placeholders) AND is_resolved = 0"
        );
        $statement->execute($cleanIds);

        return $statement->rowCount();
    }

    public function resolveFiltered(
        string $severity = '',
        ?int $roomId = null,
        string $anomalyType = '',
        ?string $fromUtc = null,
        ?string $toExclusiveUtc = null
    ): int {
        [$where, $parameters] = $this->filteredConditions(
            'open',
            $severity,
            $roomId,
            $anomalyType,
            $fromUtc,
            $toExclusiveUtc
        );
        $statement = $this->pdo->prepare(
            "UPDATE anomalies a
             JOIN rooms r ON r.id = a.room_id
             SET a.is_resolved = 1, a.resolved_at = UTC_TIMESTAMP()
             $where"
        );
        $statement->execute($parameters);

        return $statement->rowCount();
    }
}
