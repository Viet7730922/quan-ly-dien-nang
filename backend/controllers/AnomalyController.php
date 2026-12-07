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
        $allowedSeverities = ['low', 'medium', 'high', 'critical'];

        $anomalyModel = new AnomalyModel();
        $anomalies = $anomalyModel->getFiltered($status, $severity, null, 200, true);
        $openBySeverity = $anomalyModel->countOpenBySeverity();

        $this->render('anomalies/index', [
            'activePage' => $context['activePage'],
            'pageTitle' => $context['pageTitle'],
            'severity' => $severity,
            'status' => $status,
            'allowedSeverities' => $allowedSeverities,
            'anomalies' => $anomalies,
            'openBySeverity' => $openBySeverity,
        ]);
    }
}
