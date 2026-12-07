<?php

declare(strict_types=1);

/**
 * Controller trang Quản lý Phòng & Thiết bị IoT.
 */
class RoomController extends BaseController
{
    public function index(array $context): void
    {
        $todayStart = (new DateTimeImmutable('today', new DateTimeZone('Asia/Bangkok')))
            ->setTimezone(new DateTimeZone('UTC'))
            ->format('Y-m-d H:i:s');

        $roomModel = new RoomModel();
        $rooms = $roomModel->getRoomsWithTodayEnergy($todayStart);

        $typeLabels = [
            'phong_hoc' => 'Phòng học',
            'phong_may' => 'Phòng máy',
            'ky_tuc_xa' => 'Ký túc xá',
        ];

        $this->render('rooms/index', [
            'activePage' => $context['activePage'],
            'pageTitle' => $context['pageTitle'],
            'rooms' => $rooms,
            'typeLabels' => $typeLabels,
        ]);
    }
}
