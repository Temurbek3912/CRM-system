<?php

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Database;
use App\Core\View;

class ReportController
{
    public function index(): void
    {
        Auth::requireRole(['owner', 'manager']);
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

        View::render('reports/index', [
            'from'         => $from,
            'to'           => $to,
            'summary'      => $summary,
            'prevFrom'     => $prevFrom,
            'prevTo'       => $prevTo,
            'prevSummary'  => $prevSummary,
            'paymentSplit' => $this->loadPaymentMethodBreakdown($db, $branchId, $from, $to),
            'topProducts'  => $this->loadTopProducts($db, $branchId, $from, $to),
            'topClients'   => $this->loadTopClients($db, $branchId, $from, $to),
        ]);
    }

    public function exportCsv(): void
    {
        Auth::requireRole(['owner', 'manager']);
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
        $range = ['b' => $branchId, 'from' => $from . ' 00:00:00', 'to' => $to . ' 23:59:59'];

        $sales = $db->prepare(
            'SELECT COALESCE(SUM(total_amount),0) AS revenue, COALESCE(SUM(profit_amount),0) AS profit, COUNT(*) AS count
             FROM sales WHERE branch_id = :b AND created_at BETWEEN :from AND :to'
        );
        $sales->execute($range);
        $salesRow = $sales->fetch();

        $collected = $db->prepare(
            'SELECT COALESCE(SUM(ip2.amount),0) AS total
             FROM installment_payments ip2
             JOIN installment_plans ip ON ip.id = ip2.plan_id
             JOIN sales s ON s.id = ip.sale_id
             WHERE s.branch_id = :b AND ip2.paid_at BETWEEN :from AND :to'
        );
        $collected->execute($range);

        $issued = $db->prepare(
            'SELECT COALESCE(SUM(ip.total_amount),0) AS total
             FROM installment_plans ip
             JOIN sales s ON s.id = ip.sale_id
             WHERE s.branch_id = :b AND ip.created_at BETWEEN :from AND :to'
        );
        $issued->execute($range);

        $returned = $db->prepare(
            'SELECT COALESCE(SUM(r.quantity * si.unit_price),0) AS total
             FROM returns r
             JOIN sale_items si ON si.id = r.sale_item_id
             JOIN sales s ON s.id = si.sale_id
             WHERE s.branch_id = :b AND r.created_at BETWEEN :from AND :to'
        );
        $returned->execute($range);

        return [
            'revenue'        => (float) $salesRow['revenue'],
            'profit'         => (float) $salesRow['profit'],
            'sales_count'    => (int) $salesRow['count'],
            'debt_collected' => (float) $collected->fetch()['total'],
            'debt_issued'    => (float) $issued->fetch()['total'],
            'returned'       => (float) $returned->fetch()['total'],
        ];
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
     * Сколько денег физически получено наличными, а сколько картой за период —
     * и от немедленной части продаж, и от последующих платежей по долгу.
     * Полезно для сверки кассы в конце дня.
     */
    private function loadPaymentMethodBreakdown(\PDO $db, int $branchId, string $from, string $to): array
    {
        $range = ['b' => $branchId, 'from' => $from . ' 00:00:00', 'to' => $to . ' 23:59:59'];

        // Немедленная часть продаж = весь чек минус то, что ушло в долг,
        // плюс первый взнос (он тоже получен сразу, отдельно от "долговой" суммы).
        $fromSales = $db->prepare(
            "SELECT s.cash_payment_method AS method,
                    COALESCE(SUM(s.total_amount - COALESCE(ip.total_amount,0) + COALESCE(ip.down_payment,0)), 0) AS total
             FROM sales s
             LEFT JOIN installment_plans ip ON ip.sale_id = s.id
             WHERE s.branch_id = :b AND s.created_at BETWEEN :from AND :to
             GROUP BY s.cash_payment_method"
        );
        $fromSales->execute($range);

        $fromPayments = $db->prepare(
            "SELECT ip2.payment_method AS method, COALESCE(SUM(ip2.amount),0) AS total
             FROM installment_payments ip2
             JOIN installment_plans ip ON ip.id = ip2.plan_id
             JOIN sales s ON s.id = ip.sale_id
             WHERE s.branch_id = :b AND ip2.paid_at BETWEEN :from AND :to
             GROUP BY ip2.payment_method"
        );
        $fromPayments->execute($range);

        $result = ['cash' => 0.0, 'card' => 0.0];
        foreach ($fromSales->fetchAll() as $row) {
            $result[$row['method']] += (float) $row['total'];
        }
        foreach ($fromPayments->fetchAll() as $row) {
            $result[$row['method']] += (float) $row['total'];
        }

        return $result;
    }

    private function loadTopProducts(\PDO $db, int $branchId, string $from, string $to, int $limit = 8): array
    {
        $stmt = $db->prepare(
            'SELECT p.model, SUM(si.quantity) AS qty, SUM(si.line_total) AS total
             FROM sale_items si
             JOIN sales s ON s.id = si.sale_id
             JOIN products p ON p.id = si.product_id
             WHERE s.branch_id = :b AND s.created_at BETWEEN :from AND :to
             GROUP BY si.product_id, p.model
             ORDER BY qty DESC
             LIMIT :lim'
        );
        $stmt->bindValue('b', $branchId, \PDO::PARAM_INT);
        $stmt->bindValue('from', $from . ' 00:00:00');
        $stmt->bindValue('to', $to . ' 23:59:59');
        $stmt->bindValue('lim', $limit, \PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    private function loadTopClients(\PDO $db, int $branchId, string $from, string $to, int $limit = 8): array
    {
        $stmt = $db->prepare(
            "SELECT c.full_name AS full_name, c.id, SUM(s.total_amount) AS total
             FROM sales s
             LEFT JOIN clients c ON c.id = s.client_id
             WHERE s.branch_id = :b AND s.created_at BETWEEN :from AND :to
             GROUP BY s.client_id, c.full_name
             ORDER BY total DESC
             LIMIT :lim"
        );
        $stmt->bindValue('b', $branchId, \PDO::PARAM_INT);
        $stmt->bindValue('from', $from . ' 00:00:00');
        $stmt->bindValue('to', $to . ' 23:59:59');
        $stmt->bindValue('lim', $limit, \PDO::PARAM_INT);
        $stmt->execute();
        $rows = $stmt->fetchAll();

        // Продажи без клиента (NULL) подписываем на языке интерфейса.
        foreach ($rows as &$row) {
            $row['full_name'] = $row['full_name'] ?? t('common.no_client');
        }
        unset($row);

        return $rows;
    }
}
