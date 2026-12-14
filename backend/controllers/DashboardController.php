<?php

declare(strict_types=1);

/**
 * Controller trang Tổng quan năng lượng (Học phần 08 & 10).
 */
class DashboardController extends BaseController
{
    public function index(array $context): void
    {
        if (session_status() === PHP_SESSION_DISABLED) {
            throw new RuntimeException('Session hiện không được bật.');
        }
        if (session_status() === PHP_SESSION_NONE && !session_start()) {
            throw new RuntimeException('Không thể khởi tạo session cho Dashboard.');
        }
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        $csrfToken = (string) $_SESSION['csrf_token'];
        session_write_close();

        $todayStart = (new DateTimeImmutable('today', new DateTimeZone('Asia/Bangkok')))
            ->setTimezone(new DateTimeZone('UTC'))
            ->format('Y-m-d H:i:s');

        $roomModel = new RoomModel();
        $powerModel = new PowerReadingModel();
        $anomalyModel = new AnomalyModel();

        $roomRows = $roomModel->getDashboardRooms();
        $currentLoad = array_sum(array_map(
            static fn (array $room): float => (float) ($room['power_w'] ?? 0),
            $roomRows
        ));
        $onlineDevices = count(array_filter($roomRows, static function (array $room): bool {
            if (!$room['last_seen_at']) {
                return false;
            }
            return new DateTimeImmutable($room['last_seen_at'], new DateTimeZone('UTC'))
                >= new DateTimeImmutable('-15 minutes', new DateTimeZone('UTC'));
        }));

        $this->render('dashboard/index', [
            'activePage' => $context['activePage'],
            'pageTitle' => $context['pageTitle'],
            'roomRows' => $roomRows,
            'currentLoad' => $currentLoad,
            'onlineDevices' => $onlineDevices,
            'todayEnergy' => $powerModel->getTodayEnergyKwh($todayStart),
            'openAnomalies' => $anomalyModel->countOpen(),
            'recentAnomalies' => $anomalyModel->getRecentOpen(6),
            'csrfToken' => $csrfToken,
        ]);
    }
}
