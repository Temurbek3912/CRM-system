<?php

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Database;
use App\Core\View;
use App\Services\ReportService;

class ReportController
{
    public function index(): void
    {
        Auth::requirePermission('reports.view');
        \App\Core\Privacy::zone();   // режим скрытности (этап 7.3)
        [$from, $to] = $this->resolveRange();
        $branchId = Auth::branchId();
        $db = Database::connection();

        $summary = $this->loadSummary($db, $branchId, $from, $to);

        // Сравнение с предыдущим периодом ТОЙ ЖЕ длины — чтобы можно было
        // сравнить день с днём, месяц с месяцем, год с годом и т.д.: какой
        // диапазон дат ни выбери, автоматически считается такой же по длине
        // период непосредственно перед ним.
        [$prevFrom, $prevTo] = $this->previousPeriod($from, $to);
        $prevSummary = $this->loadSummary($db, $branchId, $prevFrom, $prevTo);

        // Касса за день (этап 3): по умолчанию сегодня, ?day=ГГГГ-ММ-ДД — другой день.
        $day = (string) ($_GET['day'] ?? date('Y-m-d'));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $day) || strtotime($day) === false) {
            $day = date('Y-m-d');
        }
        $reports = new ReportService($db);

        View::render('reports/index', [
            'day'          => $day,
            'dayCash'      => $reports->cashBreakdown($branchId, $day, $day),
            'dayMoves'     => $reports->cashMovements($branchId, $day),
            'cashChart'    => $reports->cashByDay($branchId, $from, $to),
            'from'         => $from,
            'to'           => $to,
            'summary'      => $summary,
            'prevFrom'     => $prevFrom,
            'prevTo'       => $prevTo,
            'prevSummary'  => $prevSummary,
            'paymentSplit' => $this->loadPaymentMethodBreakdown($db, $branchId, $from, $to),
            'topProducts'  => $reports->topProducts($branchId, $from, $to),
            'topClients'   => $reports->topClients($branchId, $from, $to),
        ]);
    }

    public function exportCsv(): void
    {
        Auth::requirePermission('reports.view');
        // Режим скрытности (этап 7.3): пока суммы скрыты, выгрузки с ними нет — сначала «Показать».
        if (\App\Core\Privacy::hidden()) {
            $_SESSION['flash_error'] = t('privacy.export_hidden');
            header('Location: /reports');
            exit;
        }
        [$from, $to] = $this->resolveRange();
        $branchId = Auth::branchId();
        $db = Database::connection();

        $stmt = $db->prepare(
            'SELECT s.receipt_number, s.created_at, c.full_name AS client_name,
                    s.sale_type, s.cash_payment_method, s.total_amount, s.profit_amount, s.status
             FROM sales s LEFT JOIN clients c ON c.id = s.client_id
             WHERE s.branch_id = :b AND s.created_at BETWEEN :from AND :to
             ORDER BY s.created_at'
        );
        $stmt->execute(['b' => $branchId, 'from' => $from . ' 00:00:00', 'to' => $to . ' 23:59:59']);

        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="otchet_' . $from . '_' . $to . '.csv"');

        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF"); // BOM — чтобы Excel сразу правильно показал кириллицу
        fputcsv($out, [
            t('csv.receipt'), t('csv.date'), t('csv.client'), t('csv.type'),
            t('csv.payment'), t('csv.amount'), t('csv.profit'), t('csv.status'),
        ], ';');

        $statusLabels = [
            'completed'          => t('csv.status_completed'),
            'returned'           => t('sales.status_returned'),
            'partially_returned' => t('sales.status_partial_return'),
        ];
        $typeLabels = [
            'installment' => t('sales.type_installment'),
            'mixed'       => t('sales.type_mixed'),
            'cash'        => t('sales.type_cash'),
        ];
        while ($row = $stmt->fetch()) {
            fputcsv($out, [
                $row['receipt_number'],
                $row['created_at'],
                $row['client_name'] ?? t('common.no_client'),
                $typeLabels[$row['sale_type']] ?? $row['sale_type'],
                $row['cash_payment_method'] === 'card' ? t('common.card') : t('common.cash'),
                $row['total_amount'],
                $row['profit_amount'],
                $statusLabels[$row['status']] ?? $row['status'],
            ], ';');
        }
        fclose($out);
        exit;
    }

    /** Читает диапазон дат из GET (?from=&to=), по умолчанию — текущий календарный месяц. */
    private function resolveRange(): array
    {
        $from = $_GET['from'] ?? date('Y-m-01');
        $to   = $_GET['to'] ?? date('Y-m-d');

        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) {
            $from = date('Y-m-01');
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) {
            $to = date('Y-m-d');
        }
        if ($from > $to) {
            [$from, $to] = [$to, $from];
        }

        return [$from, $to];
    }

    private function loadSummary(\PDO $db, int $branchId, string $from, string $to): array
    {
        return (new ReportService($db))->summary($branchId, $from, $to);
    }

    /** Период той же длины, что и [$from, $to], но непосредственно перед ним. */
    private function previousPeriod(string $from, string $to): array
    {
        $fromDate = new \DateTimeImmutable($from);
        $toDate = new \DateTimeImmutable($to);
        $days = $toDate->diff($fromDate)->days + 1;

        $prevTo = $fromDate->modify('-1 day');
        $prevFrom = $prevTo->modify('-' . ($days - 1) . ' days');

        return [$prevFrom->format('Y-m-d'), $prevTo->format('Y-m-d')];
    }

    /**
     * Сверка кассы за период — по журналу денег (cash_movements): сколько пришло и сколько выдано
     * наличными и картой (продажи, первые взносы, платежи по долгу, возвраты денег клиентам).
     */
    private function loadPaymentMethodBreakdown(\PDO $db, int $branchId, string $from, string $to): array
    {
        return (new ReportService($db))->cashBreakdown($branchId, $from, $to);
    }
}
