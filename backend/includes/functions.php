<?php

declare(strict_types=1);

function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function jsonResponse(array $payload, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function readJsonBody(): array
{
    $raw = file_get_contents('php://input');
    $payload = json_decode($raw ?: '{}', true);

    if (!is_array($payload)) {
        jsonResponse(['success' => false, 'message' => 'JSON không hợp lệ.'], 400);
    }

    return $payload;
}

function requestInt(string $key, ?int $default = null): ?int
{
    $value = $_GET[$key] ?? $default;
    if ($value === null || $value === '') {
        return null;
    }

    return filter_var($value, FILTER_VALIDATE_INT) !== false ? (int) $value : $default;
}

function getSetting(PDO $pdo, string $key, string $default): string
{
    static $cache = [];

    if (array_key_exists($key, $cache)) {
        return $cache[$key];
    }

    $statement = $pdo->prepare('SELECT setting_value FROM settings WHERE setting_key = ? LIMIT 1');
    $statement->execute([$key]);
    $cache[$key] = (string) ($statement->fetchColumn() ?: $default);

    return $cache[$key];
}

function utcDate(string $value, string $format = 'd/m/Y H:i'): string
{
    if ($value === '') {
        return '—';
    }

    $date = new DateTimeImmutable($value, new DateTimeZone('UTC'));
    return $date->setTimezone(new DateTimeZone('Asia/Bangkok'))->format($format);
}

function statusLabel(?string $lastSeenAt): array
{
    if (!$lastSeenAt) {
        return ['Ngoại tuyến', 'secondary'];
    }

    $lastSeen = new DateTimeImmutable($lastSeenAt, new DateTimeZone('UTC'));
    $online = $lastSeen >= new DateTimeImmutable('-15 minutes', new DateTimeZone('UTC'));

    return $online ? ['Trực tuyến', 'success'] : ['Ngoại tuyến', 'secondary'];
}
