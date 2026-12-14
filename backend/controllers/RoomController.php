<?php

declare(strict_types=1);

/**
 * Controller trang Quản lý Phòng & Thiết bị IoT.
 */
class RoomController extends BaseController
{
    public function index(array $context): void
    {
        $roomModel = new RoomModel();
        $flashSuccess = null;
        $flashError = null;
        $generatedToken = null;

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!AuthService::userHasRole($context['currentUser'], ['admin'])) {
                http_response_code(403);
                exit('Bạn không có quyền quản lý phòng và thiết bị.');
            }
            if (!AuthService::isValidCsrf($_POST['_csrf_token'] ?? null)) {
                http_response_code(403);
                exit('Token bảo mật không hợp lệ.');
            }

            $action = (string) ($_POST['action'] ?? '');

            try {
                if ($action === 'create' || $action === 'update') {
                    $roomCode = strtoupper(trim((string) ($_POST['room_code'] ?? '')));
                    $roomName = trim((string) ($_POST['room_name'] ?? ''));
                    $roomType = (string) ($_POST['room_type'] ?? 'phong_hoc');
                    $floorId = filter_var($_POST['floor_id'] ?? null, FILTER_VALIDATE_INT) ?: null;
                    $baselinePower = filter_var($_POST['baseline_power'] ?? 800, FILTER_VALIDATE_FLOAT);
                    $maxPower = filter_var($_POST['max_power'] ?? 3000, FILTER_VALIDATE_FLOAT);
                    $capacity = filter_var($_POST['capacity'] ?? null, FILTER_VALIDATE_INT) ?: null;
                    $deviceUid = trim((string) ($_POST['device_uid'] ?? ''));
                    $deviceName = trim((string) ($_POST['device_name'] ?? ''));
                    $mqttTopic = trim((string) ($_POST['mqtt_topic'] ?? ''));

                    if ($roomCode === '' || $roomName === '') {
                        throw new InvalidArgumentException('Mã phòng và tên phòng không được để trống.');
                    }
                    if (!in_array($roomType, ['phong_hoc', 'phong_may', 'ky_tuc_xa'], true)) {
                        throw new InvalidArgumentException('Loại phòng không hợp lệ.');
                    }
                    if ($baselinePower === false || $baselinePower < 0 || $maxPower === false || $maxPower <= 0) {
                        throw new InvalidArgumentException('Công suất nền và công suất tối đa phải là số hợp lệ.');
                    }

                    $payload = [
                        'floor_id' => $floorId,
                        'room_code' => $roomCode,
                        'room_name' => $roomName,
                        'room_type' => $roomType,
                        'baseline_power' => (float) $baselinePower,
                        'max_power' => (float) $maxPower,
                        'capacity' => $capacity,
                        'device_uid' => $deviceUid,
                        'device_name' => $deviceName,
                        'mqtt_topic' => $mqttTopic,
                    ];

                    if ($action === 'create') {
                        $result = $roomModel->createRoomWithDevice($payload);
                        $flashSuccess = "Đã thêm phòng {$roomCode} thành công.";
                        if (!empty($result['plain_token'])) {
                            $generatedToken = [
                                'device_uid' => $deviceUid,
                                'token' => $result['plain_token'],
                            ];
                        }
                    } else {
                        $roomId = filter_var($_POST['room_id'] ?? null, FILTER_VALIDATE_INT);
                        if (!$roomId) {
                            throw new InvalidArgumentException('Thiếu ID phòng cần cập nhật.');
                        }
                        $result = $roomModel->updateRoomWithDevice((int) $roomId, $payload);
                        $flashSuccess = "Đã cập nhật phòng {$roomCode}.";
                        if (!empty($result['plain_token'])) {
                            $generatedToken = [
                                'device_uid' => $deviceUid,
                                'token' => $result['plain_token'],
                            ];
                        }
                    }
                } elseif ($action === 'delete') {
                    $roomId = filter_var($_POST['room_id'] ?? null, FILTER_VALIDATE_INT);
                    if (!$roomId) {
                        throw new InvalidArgumentException('Thiếu ID phòng cần xóa.');
                    }
                    $roomModel->deleteRoom((int) $roomId);
                    $flashSuccess = 'Đã xóa phòng và dữ liệu liên quan.';
                } elseif ($action === 'regenerate_token') {
                    $roomId = filter_var($_POST['room_id'] ?? null, FILTER_VALIDATE_INT);
                    if (!$roomId) {
                        throw new InvalidArgumentException('Thiếu ID phòng cần cấp lại token.');
                    }
                    $result = $roomModel->regenerateDeviceToken((int) $roomId);
                    if (!$result) {
                        throw new InvalidArgumentException('Phòng này chưa được gán thiết bị ESP32.');
                    }
                    $flashSuccess = "Đã tạo token mới cho thiết bị {$result['device_uid']}.";
                    $generatedToken = [
                        'device_uid' => $result['device_uid'],
                        'token' => $result['plain_token'],
                    ];
                }
            } catch (Throwable $exception) {
                $flashError = $exception instanceof PDOException
                    ? 'Không thể lưu dữ liệu (mã phòng hoặc mã thiết bị có thể đã tồn tại).'
                    : $exception->getMessage();
            }
        }

        $todayStart = (new DateTimeImmutable('today', new DateTimeZone('Asia/Bangkok')))
            ->setTimezone(new DateTimeZone('UTC'))
            ->format('Y-m-d H:i:s');

        $rooms = $roomModel->getRoomsWithTodayEnergy($todayStart);
        $floors = $roomModel->getFloorsWithBuildings();
        $buildings = $roomModel->getBuildings();

        $typeLabels = [
            'phong_hoc' => 'Phòng học',
            'phong_may' => 'Phòng máy',
            'ky_tuc_xa' => 'Ký túc xá',
        ];

        $this->render('rooms/index', [
            'activePage' => $context['activePage'],
            'pageTitle' => $context['pageTitle'],
            'rooms' => $rooms,
            'floors' => $floors,
            'buildings' => $buildings,
            'typeLabels' => $typeLabels,
            'flashSuccess' => $flashSuccess,
            'flashError' => $flashError,
            'generatedToken' => $generatedToken,
            'canManageRooms' => AuthService::userHasRole($context['currentUser'], ['admin']),
            'csrfToken' => $context['csrfToken'],
            'currentUser' => $context['currentUser'],
        ]);
    }
}
