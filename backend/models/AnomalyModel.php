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
        bool $orderBySeverity = true
    ): array {
        $allowedSeverities = ['low', 'medium', 'high', 'critical'];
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
        if ($status === 'open') {
            $conditions[] = 'a.is_resolved = 0';
        } elseif ($status === 'resolved') {
            $conditions[] = 'a.is_resolved = 1';
        }

        $where = $conditions ? 'WHERE ' . implode(' AND ', $conditions) : '';
        $orderBy = $orderBySeverity
            ? "a.is_resolved, FIELD(a.severity, 'critical', 'high', 'medium', 'low'), a.detected_at DESC"
            : 'a.detected_at DESC';

        $statement = $this->pdo->prepare(
            "SELECT a.*, r.room_code, r.room_name
             FROM anomalies a
             JOIN rooms r ON r.id = a.room_id
             $where
             ORDER BY $orderBy
             LIMIT ?"
        );
        $index = 1;
        foreach ($parameters as $param) {
            $statement->bindValue($index++, $param);
        }
        $statement->bindValue($index, $limit, PDO::PARAM_INT);
        $statement->execute();

        return $statement->fetchAll();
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
}
