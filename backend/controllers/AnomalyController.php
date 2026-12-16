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
        $startDate = trim((string) ($_GET['start_date'] ?? ''));
        $endDate = trim((string) ($_GET['end_date'] ?? ''));
        $dateFilterError = null;
        $bangkokTimezone = new DateTimeZone('Asia/Bangkok');
        $startDateBoundary = $this->dateFilterBoundary($startDate, $bangkokTimezone, $dateFilterError);
        $endDateStart = $this->dateFilterBoundary($endDate, $bangkokTimezone, $dateFilterError);
        $fromUtc = $startDateBoundary?->format('Y-m-d H:i:s');
        $toExclusiveUtc = $endDateStart?->modify('+1 day')
            ->setTimezone(new DateTimeZone('UTC'))
            ->format('Y-m-d H:i:s');

        if ($dateFilterError !== null) {
            $startDate = '';
            $endDate = '';
            $fromUtc = null;
            $toExclusiveUtc = null;
        } elseif ($startDate !== '' && $endDate !== '' && $startDate > $endDate) {
            $dateFilterError = 'Ngày bắt đầu phải trước hoặc bằng ngày kết thúc; bộ lọc thời gian đã được bỏ qua.';
            $startDate = '';
            $endDate = '';
            $fromUtc = null;
            $toExclusiveUtc = null;
        }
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
        $totalAnomalies = $anomalyModel->countFiltered(
            $status,
            $severity,
            $roomId,
            $anomalyType,
            $fromUtc,
            $toExclusiveUtc
        );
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
            ($page - 1) * $pageSize,
            $fromUtc,
            $toExclusiveUtc
        );
        $openBySeverity = $anomalyModel->countOpenBySeverity();

        $this->render('anomalies/index', [
            'activePage' => $context['activePage'],
            'pageTitle' => $context['pageTitle'],
            'severity' => $severity,
            'status' => $status,
            'roomId' => $roomId,
            'anomalyType' => $anomalyType,
            'startDate' => $startDate,
            'endDate' => $endDate,
            'dateFilterError' => $dateFilterError,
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

    private function dateFilterBoundary(
        string $value,
        DateTimeZone $timezone,
        ?string &$error
    ): ?DateTimeImmutable {
        if ($value === '') {
            return null;
        }

        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value, $timezone);
        $dateErrors = DateTimeImmutable::getLastErrors();
        if (
            $date === false ||
            $date->format('Y-m-d') !== $value ||
            ($dateErrors !== false && ($dateErrors['warning_count'] > 0 || $dateErrors['error_count'] > 0))
        ) {
            $error = 'Ngày lọc không hợp lệ; bộ lọc thời gian đã được bỏ qua.';
            return null;
        }

        return $date->setTimezone(new DateTimeZone('UTC'));
    }
}
