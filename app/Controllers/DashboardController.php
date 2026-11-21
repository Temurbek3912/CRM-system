<?php

namespace App\Controllers;

use App\Core\Auth;
use App\Core\CloudBackup;
use App\Core\Csrf;
use App\Core\Database;
use App\Core\DebtMaintenance;
use App\Core\TelegramNotifier;
use App\Core\View;
use PDO;
use App\Services\DebtService;
use App\Services\NotificationService;
use App\Services\OverviewService;

class DashboardController
{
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
        // Деньги и сравнение со вчера на главной — тем, кому видны отчёты (этап 7.8: по праву, а не по роли).
        $isCashier = !Auth::can('reports.view');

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
            'lowStock'  => (new OverviewService($db))->lowStock($b),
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
        Auth::requirePermission('reports.view');
        $overview = new OverviewService(Database::connection());
        DebtMaintenance::refreshOverdueStatuses();
        $branchId = Auth::branchId();

        // Локальная запись на диск, не сеть — можно спокойно синхронно,
        // сама решает раз в сутки ли пора (см. CloudBackup::autoRunIfDue).
        CloudBackup::autoRunIfDue();

        View::render('dashboard/overview', [
            'kpi'              => $overview->kpi($branchId),
            'chart'            => $overview->chart($branchId, 'week'),
            'topDebtors'       => $overview->topDebtors($branchId),
            'lowStock'         => $overview->lowStock($branchId),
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

        $result = NotificationService::backgroundCheck((int) Auth::branchId());
        echo json_encode($result ?? ['skipped' => true]);
    }

    /** JSON-эндпоинт для переключения периода на графике без перезагрузки страницы. */
    public function chartData(): void
    {
        Auth::requirePermission('reports.view');
        $period = $_GET['period'] ?? 'week';
        if (!in_array($period, OverviewService::PERIODS, true)) {
            $period = 'week';
        }

        header('Content-Type: application/json; charset=utf-8');
        $overview = new OverviewService(Database::connection());
        echo json_encode($overview->chart(Auth::branchId(), $period), JSON_UNESCAPED_UNICODE);
    }
}
