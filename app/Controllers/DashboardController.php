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
use App\Services\DebtService;
use App\Services\ReportService;

class DashboardController
{
    private const PERIODS = ['week', 'month', 'season', 'year'];
    private const TELEGRAM_CHECK_MIN_MINUTES = 15;

    /**
     * Главная — «рабочий стол дня» (этап 3, макет docs/mockups/stage3-home.html): цифры за сегодня, кто должен
     * заплатить сегодня или уже просрочил, быстрые действия, последние продажи, что заканчивается на складе.
     * Кассиру — без сравнения со вчера и без суммы в кассе (решение владельца, 18.11.2026).
     */
    public function home(): void
    {
        Auth::requireLogin();
        DebtMaintenance::refreshOverdueStatuses();
        CloudBackup::autoRunIfDue();

        $db = Database::connection();
        $b = (int) Auth::branchId();
        $isCashier = Auth::role() === 'cashier';

        $sales = $db->prepare(
            'SELECT COUNT(*) AS cnt, COALESCE(SUM(total_amount), 0) AS total FROM sales
             WHERE branch_id = :b AND created_at >= :from AND created_at < :to'
        );
        $sales->execute(['b' => $b, 'from' => date('Y-m-d'), 'to' => date('Y-m-d', strtotime('+1 day'))]);
        $today = $sales->fetch();
        $yesterday = null;
        if (!$isCashier) {
            $sales->execute(['b' => $b, 'from' => date('Y-m-d', strtotime('-1 day')), 'to' => date('Y-m-d')]);
            $yesterday = $sales->fetch();
        }

        // Деньги за день — из журнала денег (этап 1): платежи по долгам, приход по способам, выдачи при возвратах.
        $cash = $db->prepare(
            "SELECT
                COALESCE(SUM(CASE WHEN kind = 'payment' THEN amount END), 0) AS payments,
                COALESCE(SUM(CASE WHEN kind = 'payment' THEN 1 ELSE 0 END), 0) AS payments_cnt,
                COALESCE(SUM(CASE WHEN method = 'cash' AND amount > 0 THEN amount END), 0) AS in_cash,
                COALESCE(SUM(CASE WHEN method = 'card' AND amount > 0 THEN amount END), 0) AS in_card,
                COALESCE(SUM(CASE WHEN amount < 0 THEN amount END), 0) AS out_total,
                COALESCE(SUM(amount), 0) AS net
             FROM cash_movements WHERE branch_id = :b AND occurred_at >= :from AND occurred_at < :to"
        );
        $cash->execute(['b' => $b, 'from' => date('Y-m-d'), 'to' => date('Y-m-d', strtotime('+1 day'))]);

        // Кто должен заплатить сегодня или просрочил: строки графика со сроком не позже сегодня, не оплаченные полностью.
        $dueSql = "FROM installment_schedule sch
             JOIN installment_plans ip ON ip.id = sch.plan_id
             JOIN sales s ON s.id = ip.sale_id
             JOIN clients c ON c.id = ip.client_id
             WHERE s.branch_id = :b AND ip.status IN ('active','overdue')
               AND sch.due_date <= CURDATE() AND sch.amount_paid + 0.005 < sch.amount_due";
        $dueTotals = $db->prepare(
            "SELECT COUNT(DISTINCT c.id) AS clients, COUNT(DISTINCT CASE WHEN sch.due_date < CURDATE() THEN c.id END) AS late_clients,
                    COALESCE(SUM(sch.amount_due - sch.amount_paid), 0) AS amount {$dueSql}"
        );
        $dueTotals->execute(['b' => $b]);
        $dueList = $db->prepare(
            "SELECT ip.id AS plan_id, c.id AS client_id, c.full_name, c.phone1,
                    SUM(sch.amount_due - sch.amount_paid) AS due_amount, COUNT(*) AS due_count,
                    DATEDIFF(CURDATE(), MIN(sch.due_date)) AS days,
                    GREATEST(ip.total_amount - COALESCE((SELECT SUM(p.amount) FROM installment_payments p WHERE p.plan_id = ip.id), 0), 0) AS remaining
             {$dueSql}
             GROUP BY ip.id, c.id, c.full_name, c.phone1, ip.total_amount
             ORDER BY days DESC, due_amount DESC
             LIMIT 8"
        );
        $dueList->execute(['b' => $b]);

        $recent = $db->prepare(
            'SELECT s.id, s.receipt_number, s.total_amount, s.sale_type, s.created_at, c.full_name
             FROM sales s LEFT JOIN clients c ON c.id = s.client_id
             WHERE s.branch_id = :b ORDER BY s.created_at DESC, s.id DESC LIMIT 5'
        );
        $recent->execute(['b' => $b]);

        View::render('dashboard/home', [
            'isCashier' => $isCashier,
            'today'     => $today,
            'yesterday' => $yesterday,
            'cash'      => $cash->fetch(),
            'dueTotals' => $dueTotals->fetch(),
            'dueList'   => $dueList->fetchAll(),
            'recent'    => $recent->fetchAll(),
            'lowStock'  => $this->loadLowStock($b),
        ]);
    }

    /**
     * Общий поиск (Ctrl+K на любой странице): клиенты по имени/телефону, товары по названию/штрихкоду, чеки по номеру.
     * Ответ — JSON для assets/js/search-palette.js.
     */
    public function search(): void
    {
        Auth::requireLogin();
        header('Content-Type: application/json; charset=utf-8');
        $q = trim((string) ($_GET['q'] ?? ''));
        if (mb_strlen($q) < 2) {
            echo json_encode(['clients' => [], 'products' => [], 'sales' => []]);
            return;
        }
        $db = Database::connection();
        $b = (int) Auth::branchId();
        $like = '%' . addcslashes($q, '%_\\') . '%';

        $clients = $db->prepare(
            "SELECT c.id, c.full_name, c.phone1,
                    COALESCE((SELECT SUM(GREATEST(ip.total_amount - COALESCE((SELECT SUM(p.amount) FROM installment_payments p WHERE p.plan_id = ip.id), 0), 0))
                              FROM installment_plans ip WHERE ip.client_id = c.id AND ip.status IN ('active','overdue')), 0) AS debt
             FROM clients c
             WHERE c.branch_id = :b AND (c.full_name LIKE :q1 OR c.phone1 LIKE :q2 OR c.phone2 LIKE :q3)
             ORDER BY c.full_name LIMIT 6"
        );
        $clients->execute(['b' => $b, 'q1' => $like, 'q2' => $like, 'q3' => $like]);

        $products = $db->prepare(
            'SELECT id, model, barcode, sale_price, qty_in_stock FROM products
             WHERE branch_id = :b AND is_active = 1 AND (model LIKE :q1 OR barcode LIKE :q2)
             ORDER BY model LIMIT 6'
        );
        $products->execute(['b' => $b, 'q1' => $like, 'q2' => $like]);

        $sales = $db->prepare(
            'SELECT s.id, s.receipt_number, s.total_amount, s.created_at, c.full_name
             FROM sales s LEFT JOIN clients c ON c.id = s.client_id
             WHERE s.branch_id = :b AND s.receipt_number LIKE :q1
             ORDER BY s.created_at DESC LIMIT 5'
        );
        $sales->execute(['b' => $b, 'q1' => $like]);

        echo json_encode([
            'clients'  => $clients->fetchAll(PDO::FETCH_ASSOC),
            'products' => $products->fetchAll(PDO::FETCH_ASSOC),
            'sales'    => $sales->fetchAll(PDO::FETCH_ASSOC),
        ], JSON_UNESCAPED_UNICODE);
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
        // Запущен фоновый процесс бота (scripts/bot_worker.php) — он сам опрашивает ботов и рассылает
        // напоминания; здесь — только запасной путь, когда процесса нет (этап 4.3).
        if ((!$clientOn && !$staffOn) || TelegramNotifier::workerAlive()) {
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
            $result['reminders_sent'] = ReminderService::sendDueReminders(Auth::branchId())
                + \App\Core\NotificationQueue::drain();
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

        // Выручка и прибыль за сегодня: продажи сегодня − возвраты, оформленные сегодня (см. ReportService).
        $todayDate = date('Y-m-d');
        $todayRow = (new ReportService($db))->summary($branchId, $todayDate, $todayDate);

        // Остаток долга по плану = сумма плана − книга плана (первый взнос, платежи, зачёты возвратов).
        $debt = $db->prepare(
            "SELECT
                COALESCE(SUM(GREATEST(ip.total_amount - COALESCE(paid.total_paid,0), 0)), 0) AS total_debt,
                COALESCE(SUM(CASE WHEN ip.status = 'overdue'
                    THEN GREATEST(ip.total_amount - COALESCE(paid.total_paid,0), 0) ELSE 0 END), 0) AS overdue_debt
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

        // Прибыль продаж − прибыль возвратов, каждая по своей дате (возврат не переписывает прошлый период).
        $profitByBucket = (new ReportService($db))->profitByBucket($branchId, $from, $this->bucketSql($period, '{col}'));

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
                    GREATEST(ip.total_amount - COALESCE(paid.total_paid,0), 0) AS remaining,
                    DATEDIFF(CURDATE(), od.overdue_since) AS days_overdue
             FROM installment_plans ip
             JOIN clients c ON c.id = ip.client_id
             JOIN sales s ON s.id = ip.sale_id
             LEFT JOIN (
                 SELECT plan_id, SUM(amount) AS total_paid FROM installment_payments GROUP BY plan_id
             ) paid ON paid.plan_id = ip.id
             " . DebtService::SCHEDULE_JOIN . "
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
