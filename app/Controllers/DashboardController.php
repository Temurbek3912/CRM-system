<?php

namespace App\Controllers;

use App\Core\AdminBotService;
use App\Core\Auth;
use App\Core\ClientBotService;
use App\Core\CloudBackup;
use App\Core\Csrf;
use App\Core\Database;
use App\Core\DebtMaintenance;
use App\Core\ReminderService;
use App\Core\Settings;
use App\Core\TelegramNotifier;
use App\Core\View;
use DateTimeImmutable;
use PDO;

class DashboardController
{
    private const PERIODS = ['week', 'month', 'season', 'year'];
    private const TELEGRAM_CHECK_MIN_MINUTES = 15;

    /**
     * Главный экран после входа — только иконки-разделы, без единой цифры.
     * Владелец сам решает, когда захочет посмотреть выручку/долги — тогда
     * заходит в "Доходы" (см. overview()) или в конкретный раздел.
     */
    public function home(): void
    {
        Auth::requireLogin();
        DebtMaintenance::refreshOverdueStatuses();
        CloudBackup::autoRunIfDue();

        View::render('dashboard/home', []);
    }

    /** "Доходы" — то, что раньше было главным экраном: выручка, долги, график, должники, остатки. */
    public function overview(): void
    {
        Auth::requireRole(['owner', 'manager']);
        DebtMaintenance::refreshOverdueStatuses();
        $branchId = Auth::branchId();

        // Локальная запись на диск, не сеть — можно спокойно синхронно,
        // сама решает раз в сутки ли пора (см. CloudBackup::autoRunIfDue).
        CloudBackup::autoRunIfDue();

        View::render('dashboard/overview', [
            'kpi'              => $this->loadKpi($branchId),
            'chart'            => $this->loadChart($branchId, 'week'),
            'topDebtors'       => $this->loadTopDebtors($branchId),
            'lowStock'         => $this->loadLowStock($branchId),
            'telegramReady'    => TelegramNotifier::isConfigured(TelegramNotifier::CLIENT)
                                   || TelegramNotifier::isConfigured(TelegramNotifier::STAFF),
            'backupBanner'     => $this->backupBannerState(),
        ]);
    }

    /**
     * Что показать на дашборде про резервные копии: null — всё хорошо,
     * баннер не нужен. Иначе — текст и тон баннера.
     */
    private function backupBannerState(): ?array
    {
        if (!CloudBackup::isConfigured()) {
            return [
                'tone' => 'warning',
                'text' => t('dash.backup_not_configured'),
            ];
        }

        $last = CloudBackup::lastBackupAt();
        if (!$last || (time() - strtotime($last)) > 3 * 24 * 3600) {
            return [
                'tone' => 'danger',
                'text' => t('dash.backup_stale'),
            ];
        }

        return null;
    }

    /**
     * Вызывается фоновым запросом с уже отрисованной страницы "Доходы"
     * (см. app/Views/dashboard/overview.php) — не блокирует загрузку страницы,
     * даже если интернета сейчас нет и Telegram недоступен несколько секунд.
     * Сама себя ограничивает: не чаще раза в 15 минут, сколько бы раз
     * подряд ни открывали страницу. Обслуживает оба бота — клиентский
     * (привязка + напоминания о просрочке) и для персонала (привязка
     * сотрудников, поиск клиентов, уведомления о давних просрочках).
     */
    public function telegramCheck(): void
    {
        Auth::requireLogin();
        Csrf::requireValid();
        header('Content-Type: application/json; charset=utf-8');

        $clientOn = TelegramNotifier::isConfigured(TelegramNotifier::CLIENT);
        $staffOn  = TelegramNotifier::isConfigured(TelegramNotifier::STAFF);
        if (!$clientOn && !$staffOn) {
            echo json_encode(['skipped' => true]);
            return;
        }

        $last = (int) Settings::get('telegram_last_check', '0');
        if (time() - $last < self::TELEGRAM_CHECK_MIN_MINUTES * 60) {
            echo json_encode(['skipped' => true]);
            return;
        }
        Settings::set('telegram_last_check', (string) time());

        $result = ['linked_clients' => 0, 'reminders_sent' => 0, 'linked_staff' => 0, 'overdue_alerts' => 0];

        if ($clientOn) {
            $result['linked_clients'] = ClientBotService::pollAndLink();
            $result['reminders_sent'] = ReminderService::sendDueReminders(Auth::branchId());
        }
        if ($staffOn) {
            $result['linked_staff']   = AdminBotService::pollAndHandle();
            $result['overdue_alerts'] = AdminBotService::notifyLongOverdue(Auth::branchId());
        }

        echo json_encode($result);
    }

    /** JSON-эндпоинт для переключения периода на графике без перезагрузки страницы. */
    public function chartData(): void
    {
        Auth::requireRole(['owner', 'manager']);
        $period = $_GET['period'] ?? 'week';
        if (!in_array($period, self::PERIODS, true)) {
            $period = 'week';
        }

        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($this->loadChart(Auth::branchId(), $period), JSON_UNESCAPED_UNICODE);
    }

    private function loadKpi(int $branchId): array
    {
        $db = Database::connection();

        $today = $db->prepare(
            // Возвраты (полные и частичные) уже уменьшили total_amount/profit_amount
            // этого чека напрямую в момент возврата (см. ReturnController) — поэтому
            // фильтр по статусу здесь не нужен и даже вреден: он бы убирал из отчёта
            // весь чек целиком из-за одного частичного возврата, а не только вычитал
            // возвращённую часть.
            "SELECT COALESCE(SUM(total_amount),0) AS revenue, COALESCE(SUM(profit_amount),0) AS profit
             FROM sales WHERE branch_id = :b AND DATE(created_at) = CURDATE()"
        );
        $today->execute(['b' => $branchId]);
        $todayRow = $today->fetch();

        // Остаток долга по плану = сумма - первый взнос - все внесённые платежи.
        $debt = $db->prepare(
            "SELECT
                COALESCE(SUM(GREATEST(ip.total_amount - ip.down_payment - COALESCE(paid.total_paid,0), 0)), 0) AS total_debt,
                COALESCE(SUM(CASE WHEN ip.status = 'overdue'
                    THEN GREATEST(ip.total_amount - ip.down_payment - COALESCE(paid.total_paid,0), 0) ELSE 0 END), 0) AS overdue_debt
             FROM installment_plans ip
             JOIN sales s ON s.id = ip.sale_id
             LEFT JOIN (
                 SELECT plan_id, SUM(amount) AS total_paid FROM installment_payments GROUP BY plan_id
             ) paid ON paid.plan_id = ip.id
             WHERE s.branch_id = :b AND ip.status IN ('active','overdue')"
        );
        $debt->execute(['b' => $branchId]);
        $debtRow = $debt->fetch();

        return [
            'revenue_today' => (float) $todayRow['revenue'],
            'profit_today'  => (float) $todayRow['profit'],
            'total_debt'    => (float) $debtRow['total_debt'],
            'overdue_debt'  => (float) $debtRow['overdue_debt'],
        ];
    }

    /**
     * Данные для графика "прибыль сделана vs новый долг выдан" по периодам.
     * period ограничен фиксированным списком (self::PERIODS), поэтому SQL-выражение
     * для группировки безопасно собирается по switch, без участия пользовательского ввода.
     */
    private function loadChart(int $branchId, string $period): array
    {
        $db = Database::connection();
        [$from, $keys] = $this->periodKeys($period);

        $profitBucket = $this->bucketSql($period, 'created_at');
        $profitStmt = $db->prepare(
            // См. комментарий в loadKpi() — статус чека здесь не фильтруем по той же причине.
            "SELECT {$profitBucket} AS bucket, SUM(profit_amount) AS total
             FROM sales WHERE branch_id = :b AND created_at >= :from
             GROUP BY bucket"
        );
        $profitStmt->execute(['b' => $branchId, 'from' => $from]);
        $profitByBucket = array_column($profitStmt->fetchAll(), 'total', 'bucket');

        $debtBucket = $this->bucketSql($period, 'ip.created_at');
        $debtStmt = $db->prepare(
            "SELECT {$debtBucket} AS bucket, SUM(ip.total_amount) AS total
             FROM installment_plans ip
             JOIN sales s ON s.id = ip.sale_id
             WHERE s.branch_id = :b AND ip.created_at >= :from
             GROUP BY bucket"
        );
        $debtStmt->execute(['b' => $branchId, 'from' => $from]);
        $debtByBucket = array_column($debtStmt->fetchAll(), 'total', 'bucket');

        $labels = [];
        $profit = [];
        $debt   = [];
        foreach ($keys as $bucketKey => $label) {
            $labels[] = $label;
            $profit[] = round((float) ($profitByBucket[$bucketKey] ?? 0));
            $debt[]   = round((float) ($debtByBucket[$bucketKey] ?? 0));
        }

        return ['labels' => $labels, 'profit' => $profit, 'debt' => $debt];
    }

    /** SQL-выражение группировки по бакету периода. $period уже проверен по белому списку. */
    private function bucketSql(string $period, string $column): string
    {
        return match ($period) {
            'week'   => "DATE_FORMAT({$column}, '%Y-%m-%d')",
            'month'  => "DATE_FORMAT({$column}, '%Y-%m')",
            'season' => "CONCAT(YEAR({$column}), '-Q', QUARTER({$column}))",
            'year'   => "DATE_FORMAT({$column}, '%Y')",
            default  => "DATE_FORMAT({$column}, '%Y-%m-%d')",
        };
    }

    /** Возвращает дату начала выборки и упорядоченный список [ключ_бакета => подпись]. */
    private function periodKeys(string $period): array
    {
        $now = new DateTimeImmutable('now');
        $keys = [];

        switch ($period) {
            case 'month':
                for ($i = 5; $i >= 0; $i--) {
                    $d = $now->modify("-{$i} months");
                    $keys[$d->format('Y-m')] = $this->monthLabel((int) $d->format('n'));
                }
                $from = $now->modify('-5 months')->modify('first day of this month')->setTime(0, 0);
                break;

            case 'season':
                for ($i = 3; $i >= 0; $i--) {
                    $d = $now->modify("-{$i} months");
                    $q = intdiv(((int) $d->format('n') - 1), 3) + 1;
                    $keys[$d->format('Y') . '-Q' . $q] = $this->seasonLabel($q) . ' ' . $d->format('Y');
                }
                $from = $now->modify('-9 months')->modify('first day of this month')->setTime(0, 0);
                break;

            case 'year':
                for ($i = 3; $i >= 0; $i--) {
                    $y = (int) $now->format('Y') - $i;
                    $keys[(string) $y] = (string) $y;
                }
                $from = $now->modify('-3 years')->modify('first day of january this year')->setTime(0, 0);
                break;

            case 'week':
            default:
                for ($i = 6; $i >= 0; $i--) {
                    $d = $now->modify("-{$i} days");
                    $keys[$d->format('Y-m-d')] = $this->weekdayLabel((int) $d->format('N'));
                }
                $from = $now->modify('-6 days')->setTime(0, 0);
                break;
        }

        return [$from->format('Y-m-d H:i:s'), $keys];
    }

    private function weekdayLabel(int $isoDay): string
    {
        return t('chart.dow.' . $isoDay);
    }

    private function monthLabel(int $month): string
    {
        return t('chart.mon.' . $month);
    }

    private function seasonLabel(int $quarter): string
    {
        return ($quarter >= 1 && $quarter <= 4) ? t('chart.season.' . $quarter) : "Q{$quarter}";
    }

    private function loadTopDebtors(int $branchId, int $limit = 5): array
    {
        $db = Database::connection();
        $stmt = $db->prepare(
            "SELECT c.id, c.full_name,
                    GREATEST(ip.total_amount - ip.down_payment - COALESCE(paid.total_paid,0), 0) AS remaining,
                    DATEDIFF(CURDATE(), DATE_ADD(ip.start_date, INTERVAL ip.months MONTH)) AS days_overdue
             FROM installment_plans ip
             JOIN clients c ON c.id = ip.client_id
             JOIN sales s ON s.id = ip.sale_id
             LEFT JOIN (
                 SELECT plan_id, SUM(amount) AS total_paid FROM installment_payments GROUP BY plan_id
             ) paid ON paid.plan_id = ip.id
             WHERE s.branch_id = :b AND ip.status = 'overdue'
             ORDER BY remaining DESC
             LIMIT :lim"
        );
        $stmt->bindValue('b', $branchId, PDO::PARAM_INT);
        $stmt->bindValue('lim', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    private function loadLowStock(int $branchId, int $limit = 5): array
    {
        $db = Database::connection();
        $stmt = $db->prepare(
            'SELECT id, model, qty_in_stock, min_stock_alert FROM products
             WHERE branch_id = :b AND is_active = 1 AND qty_in_stock <= min_stock_alert
             ORDER BY qty_in_stock ASC LIMIT :lim'
        );
        $stmt->bindValue('b', $branchId, PDO::PARAM_INT);
        $stmt->bindValue('lim', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }
}
