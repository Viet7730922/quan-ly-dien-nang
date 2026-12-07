<?php

declare(strict_types=1);

/**
 * Controller trang Báo cáo tiêu thụ điện năng.
 */
class ReportController extends BaseController
{
    public function index(array $context): void
    {
        $roomModel = new RoomModel();

        $this->render('reports/index', [
            'activePage' => $context['activePage'],
            'pageTitle' => $context['pageTitle'],
            'rooms' => $roomModel->getSimpleList(),
        ]);
    }
}
