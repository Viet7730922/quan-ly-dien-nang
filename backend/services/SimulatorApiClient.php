<?php

declare(strict_types=1);

final class SimulatorApiClient
{
    private const BASE_URL = 'https://sim.anvatkimchi.store/v1/power';

    public function fetchNow(string $roomCode, ?string $scenario = null): array
    {
        $query = $scenario !== null ? '?' . http_build_query(['scenario' => $scenario]) : '';

        return $this->get('/' . rawurlencode($roomCode) . '/now' . $query);
    }

    public function fetchEnergy(string $roomCode, string $from, string $to, ?string $scenario = null): array
    {
        $query = ['from' => $from, 'to' => $to];
        if ($scenario !== null) {
            $query['scenario'] = $scenario;
        }

        return $this->get(
            '/' . rawurlencode($roomCode) . '/energy?' . http_build_query($query)
        );
    }

    private function get(string $path): array
    {
        $ch = curl_init(self::BASE_URL . $path);
        if ($ch === false) {
            throw new RuntimeException('Không thể khởi tạo kết nối cURL.');
        }

        $configured = curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => 15,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ]);
        if (!$configured) {
            $error = curl_error($ch);
            curl_close($ch);
            throw new RuntimeException('Không thể cấu hình cURL: ' . $error);
        }

        $response = curl_exec($ch);
        $curlError = curl_error($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($response === false) {
            throw new RuntimeException('Lỗi cURL: ' . $curlError);
        }
        if ($httpCode !== 200) {
            throw new RuntimeException("API giả lập trả HTTP {$httpCode}.");
        }

        try {
            $data = json_decode($response, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new RuntimeException('API giả lập trả JSON không hợp lệ.', 0, $exception);
        }

        if (!is_array($data)) {
            throw new RuntimeException('Phản hồi API giả lập phải là một đối tượng JSON.');
        }

        return SimulatorDataMapper::normalizePayload($data);
    }
}
