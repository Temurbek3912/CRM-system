<?php

namespace App\Controllers;

use App\Core\Activity;
use App\Core\AppLog;
use App\Core\Auth;
use App\Core\Csrf;
use App\Core\FormOnce;
use App\Core\Database;
use App\Core\Money;
use App\Core\NotificationQueue;
use App\Core\TelegramNotifier;
use App\Core\DebtMaintenance;
use App\Core\ReminderService;
use App\Core\View;
use App\Services\DebtService;
use App\Services\FinanceException;
use App\Services\PaymentService;

class DebtController
{
    /** Вкладки списка долгов: ключ → условие на план (ip) и ближайший платёж (nx). */
    private const FILTERS = [
        'active_overdue' => "ip.status IN ('active','overdue')",
        'overdue'        => "ip.status = 'overdue'",
        'week'           => "ip.status IN ('active','overdue') AND nx.next_due_date <= DATE_ADD(CURDATE(), INTERVAL 7 DAY)",
        'paid'           => "ip.status = 'paid'",
    ];

    public function index(): void
    {
        Auth::requireLogin();
        \App\Core\Privacy::zone();   // режим скрытности (этап 7.3)
        DebtMaintenance::refreshOverdueStatuses();
        $db = Database::connection();

        $filter = (string) ($_GET['status'] ?? 'active_overdue');
        if (!isset(self::FILTERS[$filter])) {
            $filter = 'active_overdue';
        }
        $q = trim((string) ($_GET['q'] ?? ''));

        $from = "FROM installment_plans ip
             JOIN clients c ON c.id = ip.client_id
             JOIN sales s ON s.id = ip.sale_id
             LEFT JOIN (
                 SELECT plan_id, SUM(amount) AS total_paid FROM installment_payments GROUP BY plan_id
             ) paid ON paid.plan_id = ip.id
             " . DebtService::SCHEDULE_JOIN;
        $search = '';
        $params = ['b' => Auth::branchId()];
        if ($q !== '') {
            $search = ' AND (c.full_name LIKE :q1 OR c.phone1 LIKE :q2 OR c.phone2 LIKE :q3)';
            $like = '%' . addcslashes($q, '%_\\') . '%';
            $params += ['q1' => $like, 'q2' => $like, 'q3' => $like];
        }

        // Счётчики вкладок и итоги — одним запросом (поиск учитывается, чтобы числа совпадали со списком).
        $parts = [];
        foreach (self::FILTERS as $key => $cond) {
            $parts[] = "SUM(CASE WHEN {$cond} THEN 1 ELSE 0 END) AS cnt_{$key}";
        }
        $stats = $db->prepare(
            'SELECT ' . implode(', ', $parts) . ",
                    SUM(CASE WHEN ip.status IN ('active','overdue') THEN GREATEST(ip.total_amount - COALESCE(paid.total_paid,0), 0) ELSE 0 END) AS sum_remaining,
                    SUM(CASE WHEN ip.status IN ('active','overdue') THEN COALESCE(od.overdue_amount, 0) ELSE 0 END) AS sum_overdue,
                    SUM(CASE WHEN ip.status IN ('active','overdue') AND nx.next_due_date <= DATE_ADD(CURDATE(), INTERVAL 7 DAY)
                             THEN nx.next_due_amount ELSE 0 END) AS sum_week
             {$from}
             WHERE s.branch_id = :b{$search}"
        );
        $stats->execute($params);
        $totals = $stats->fetch() ?: [];

        $stmt = $db->prepare(
            "SELECT ip.*, c.id AS client_id, c.full_name, c.phone1, c.telegram_chat_id,
                    GREATEST(ip.total_amount - COALESCE(paid.total_paid,0), 0) AS remaining,
                    COALESCE(od.overdue_count, 0) AS overdue_count, od.overdue_amount,
                    DATEDIFF(CURDATE(), od.overdue_since) AS days_overdue,
                    nx.next_due_date, nx.next_due_amount
             {$from}
             WHERE s.branch_id = :b AND " . self::FILTERS[$filter] . "{$search}
             ORDER BY (ip.status = 'overdue') DESC, days_overdue DESC, nx.next_due_date, remaining DESC"
        );
        $stmt->execute($params);

        $plans = $stmt->fetchAll();
        $ratings = (new \App\Services\ClientRisk($db))->ratings(array_column($plans, 'client_id'));
        View::render('debts/index', ['plans' => $plans, 'filter' => $filter, 'q' => $q, 'totals' => $totals, 'ratings' => $ratings]);
    }

    /**
     * Массовое напоминание (этап 4.4): GET — предпросмотр группы (кому уйдёт, у кого нет Telegram, кому сегодня
     * уже напоминали), POST — поставить в очередь. Владелец и менеджер (debts.mass_remind).
     */
    public function remindForm(): void
    {
        Auth::requirePermission('debts.mass_remind');
        $group = in_array($_GET['group'] ?? '', ReminderService::MASS_GROUPS, true) ? $_GET['group'] : 'overdue';
        $result = $_SESSION['mass_remind_result'] ?? null;
        unset($_SESSION['mass_remind_result']);
        View::render('debts/remind', [
            'group'      => $group,
            'rows'       => ReminderService::massGroup((int) Auth::branchId(), $group),
            'botReady'   => TelegramNotifier::isConfigured(TelegramNotifier::CLIENT),
            'workerOn'   => TelegramNotifier::workerAlive(),
            'pending'    => NotificationQueue::pending(),
            'result'     => $result,
        ]);
    }

    public function remindSend(): void
    {
        Auth::requirePermission('debts.mass_remind');
        Csrf::requireValid();
        $group = in_array($_POST['group'] ?? '', ReminderService::MASS_GROUPS, true) ? $_POST['group'] : 'overdue';
        if (!TelegramNotifier::isConfigured(TelegramNotifier::CLIENT)) {
            $_SESSION['flash_error'] = t('remind.err_no_bot');
            header('Location: /debts/mass?group=' . $group);
            exit;
        }
        $r = ReminderService::queueMass((int) Auth::branchId(), $group);
        Activity::log('debts.mass_remind', 'client', null, "group={$group} queued={$r['queued']} skipped={$r['skipped']} no_telegram=" . count($r['no_telegram']));
        // Фонового бота нет — отправляем сами, сколько успеем; остальное уйдёт при следующем открытии главной.
        if (!TelegramNotifier::workerAlive()) {
            @set_time_limit(120);
            NotificationQueue::drain(60);
        }
        $_SESSION['mass_remind_result'] = ['queued' => $r['queued'], 'skipped' => $r['skipped'], 'no_telegram' => count($r['no_telegram'])];
        header('Location: /debts/mass?group=' . $group);
        exit;
    }

    /** Приём оплаты по конкретному плану рассрочки. */
    /**
     * Адрес возврата после платежа берём из формы — пропускаем только путь внутри этого же сайта
     * (начинается с одиночного «/»), иначе подставленный адрес превратил бы страницу в «открытый редирект».
     */
    public static function safeRedirect(mixed $raw, string $fallback = '/clients/debts'): string
    {
        $url = is_string($raw) ? $raw : '';
        if ($url === '' || $url[0] !== '/' || str_starts_with($url, '//') || strpbrk($url, "\\\r\n") !== false) {
            return $fallback;
        }
        return $url;
    }

    public function pay(int $planId): void
    {
        Auth::requirePermission('sales.create');
        Csrf::requireValid();

        $redirectBack = self::safeRedirect($_POST['redirect'] ?? '/clients/debts');
        // Повтор той же формы платежа не записывает платёж второй раз (найдено аудитом 5.4).
        FormOnce::redirectIfReplayed();

        try {
            $result = (new PaymentService(Database::connection()))->accept(
                $planId,
                (int) Auth::branchId(),
                Money::parse($_POST['amount'] ?? '0'),
                ($_POST['payment_method'] ?? 'cash') === 'card' ? 'card' : 'cash',
                (int) Auth::userId(),
                trim((string) ($_POST['note'] ?? ''))
            );
        } catch (FinanceException $e) {
            if ($e->key === 'err.plan_not_found') {
                http_response_code(404);
                View::render('errors/404', [], withLayout: false);
                return;
            }
            $_SESSION['flash_error'] = $e->message();
            header('Location: ' . $redirectBack);
            exit;
        } catch (\Throwable $e) {
            AppLog::write('Payment failed: ' . $e->getMessage());
            $_SESSION['flash_error'] = t('err.payment_save_failed');
            header('Location: ' . $redirectBack);
            exit;
        }
        $amount = $result['amount'];
        FormOnce::remember($redirectBack);
        Activity::log('payment', 'installment_plan', $planId, "amount={$amount}");
        $_SESSION['flash_success'] = t('flash.payment_accepted', ['amount' => number_format($amount, 0, '.', ' ') . ' ' . t('common.currency')]);

        // Уведомление клиенту не отправляем прямо здесь (сетевой вызов может
        // подождать несколько секунд без интернета) — вместо этого сигналим
        // через параметр в адресе, а сама отправка идёт фоново уже на
        // следующей странице (см. clients/show.php и debts/index.php).
        $separator = str_contains($redirectBack, '?') ? '&' : '?';
        header('Location: ' . $redirectBack . $separator . 'paid_plan=' . $planId);
        exit;
    }

    /** Фоновая отправка подтверждения платежа клиенту — вызывается со страницы после редиректа, не блокирует его. */
    public function notifyPayment(int $planId): void
    {
        Auth::requireLogin();
        Csrf::requireValid();
        header('Content-Type: application/json; charset=utf-8');

        $db = Database::connection();
        $stmt = $db->prepare(
            "SELECT ip.client_id, c.telegram_chat_id,
                    GREATEST(ip.total_amount - COALESCE(paid.total_paid,0), 0) AS remaining,
                    last_payment.amount AS last_amount, last_payment.id AS last_payment_id
             FROM installment_plans ip
             JOIN clients c ON c.id = ip.client_id
             JOIN sales s ON s.id = ip.sale_id
             LEFT JOIN (
                 SELECT plan_id, SUM(amount) AS total_paid FROM installment_payments GROUP BY plan_id
             ) paid ON paid.plan_id = ip.id
             LEFT JOIN (
                 SELECT plan_id, amount, id FROM installment_payments
                 WHERE id IN (SELECT MAX(id) FROM installment_payments WHERE kind = 'payment' GROUP BY plan_id)
             ) last_payment ON last_payment.plan_id = ip.id
             WHERE ip.id = :id AND s.branch_id = :b"
        );
        $stmt->execute(['id' => $planId, 'b' => Auth::branchId()]);
        $row = $stmt->fetch();

        if (!$row || empty($row['telegram_chat_id']) || !$row['last_payment_id']) {
            echo json_encode(['skipped' => true]);
            return;
        }

        // Защита от повторной отправки при обновлении страницы: помечаем
        // конкретный id платежа, а не план целиком — так следующий платёж
        // по тому же плану всё равно уведомит.
        $sessionKey = 'notified_payment_id_' . $row['last_payment_id'];
        if (!empty($_SESSION[$sessionKey])) {
            echo json_encode(['skipped' => true]);
            return;
        }
        $_SESSION[$sessionKey] = true;

        ReminderService::notifyPayment(
            (int) $row['client_id'],
            $row['telegram_chat_id'],
            (float) $row['last_amount'],
            (float) $row['remaining']
        );

        echo json_encode(['ok' => true]);
    }
}
