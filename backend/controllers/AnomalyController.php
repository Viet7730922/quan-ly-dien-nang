<?php

declare(strict_types=1);

/**
 * Controller trang Cảnh báo bất thường.
 */
class AnomalyController extends BaseController
{
    public function index(array $context): void
    {
        $severity = (string) ($_GET['severity'] ?? '');
        $status = (string) ($_GET['status'] ?? 'open');
        $roomId = requestInt('room_id');
        $anomalyType = (string) ($_GET['anomaly_type'] ?? '');
        $pageSize = 25;
        $allowedSeverities = ['low', 'medium', 'high', 'critical'];
        $allowedTypes = [
            'overload' => 'Quá tải (overload)',
            'sudden_spike' => 'Tăng đột ngột (sudden_spike)',
            'zscore' => 'Z-score (zscore)',
            'night_high' => 'Tải cao ban đêm (night_high)',
            'moving_avg' => 'Trung bình trượt (moving_avg)',
            'missing_data' => 'Mất dữ liệu (missing_data)',
            'power_outage' => 'Mất điện (power_outage)',
        ];

        $anomalyModel = new AnomalyModel();
        $roomModel = new RoomModel();
        $totalAnomalies = $anomalyModel->countFiltered($status, $severity, $roomId, $anomalyType);
        $totalPages = max(1, (int) ceil($totalAnomalies / $pageSize));
        $page = filter_var($_GET['page_number'] ?? 1, FILTER_VALIDATE_INT);
        $page = $page !== false ? max(1, min($page, $totalPages)) : 1;
        $anomalies = $anomalyModel->getFiltered(
            $status,
            $severity,
            $roomId,
            $pageSize,
            true,
            $anomalyType,
            ($page - 1) * $pageSize
        );
        $openBySeverity = $anomalyModel->countOpenBySeverity();

        $this->render('anomalies/index', [
            'activePage' => $context['activePage'],
            'pageTitle' => $context['pageTitle'],
            'severity' => $severity,
            'status' => $status,
            'roomId' => $roomId,
            'anomalyType' => $anomalyType,
            'rooms' => $roomModel->getSimpleList(),
            'page' => $page,
            'pageSize' => $pageSize,
            'totalAnomalies' => $totalAnomalies,
            'totalPages' => $totalPages,
            'allowedSeverities' => $allowedSeverities,
            'allowedTypes' => $allowedTypes,
            'anomalies' => $anomalies,
            'openBySeverity' => $openBySeverity,
            'canResolve' => AuthService::userHasRole($context['currentUser'], ['admin', 'operator']),
            'csrfToken' => $context['csrfToken'],
            'currentUser' => $context['currentUser'],
        ]);
    }
}
