<?php

namespace App\Controllers;

use App\Core\Activity;
use App\Core\AppLog;
use App\Core\Auth;
use App\Core\Csrf;
use App\Core\Database;
use App\Core\Money;
use App\Core\DebtMaintenance;
use App\Core\ReminderService;
use App\Core\View;

class DebtController
{
    public function index(): void
    {
        Auth::requireLogin();
        DebtMaintenance::refreshOverdueStatuses();
        $db = Database::connection();

        $filter = $_GET['status'] ?? 'active_overdue';

        $where = "s.branch_id = :b";
        if ($filter === 'overdue') {
            $where .= " AND ip.status = 'overdue'";
        } elseif ($filter === 'paid') {
            $where .= " AND ip.status = 'paid'";
        } else {
            $where .= " AND ip.status IN ('active','overdue')";
        }

        $stmt = $db->prepare(
            "SELECT ip.*, c.id AS client_id, c.full_name,
                    GREATEST(ip.total_amount - ip.down_payment - COALESCE(paid.total_paid,0), 0) AS remaining
             FROM installment_plans ip
             JOIN clients c ON c.id = ip.client_id
             JOIN sales s ON s.id = ip.sale_id
             LEFT JOIN (
                 SELECT plan_id, SUM(amount) AS total_paid FROM installment_payments GROUP BY plan_id
             ) paid ON paid.plan_id = ip.id
             WHERE {$where}
             ORDER BY (ip.status = 'overdue') DESC, remaining DESC"
        );
        $stmt->execute(['b' => Auth::branchId()]);

        View::render('debts/index', ['plans' => $stmt->fetchAll(), 'filter' => $filter]);
    }

    /** Приём оплаты по конкретному плану рассрочки. */
    /**
     * Адрес возврата после платежа берём из формы — пропускаем только путь внутри этого же сайта
     * (начинается с одиночного «/»), иначе подставленный адрес превратил бы страницу в «открытый редирект».
     */
    private static function safeRedirect(mixed $raw): string
    {
        $url = is_string($raw) ? $raw : '';
        if ($url === '' || $url[0] !== '/' || str_starts_with($url, '//') || strpbrk($url, "\\\r\n") !== false) {
            return '/debts';
        }
        return $url;
    }

    public function pay(int $planId): void
    {
        Auth::requireLogin();
        Csrf::requireValid();

        $db = Database::connection();

        // Вся операция — в ОДНОЙ транзакции с блокировкой строки рассрочки. Без этого два почти одновременных
        // нажатия «Принять» (двойной клик) оба считали остаток до записи и оба записывали полный платёж.
        $db->beginTransaction();
        $db->prepare('SELECT id FROM installment_plans WHERE id = :id FOR UPDATE')->execute(['id' => $planId]);

        $stmt = $db->prepare(
            "SELECT ip.*, s.branch_id,
                    GREATEST(ip.total_amount - ip.down_payment - COALESCE(paid.total_paid,0), 0) AS remaining
             FROM installment_plans ip
             JOIN sales s ON s.id = ip.sale_id
             LEFT JOIN (
                 SELECT plan_id, SUM(amount) AS total_paid FROM installment_payments GROUP BY plan_id
             ) paid ON paid.plan_id = ip.id
             WHERE ip.id = :id"
        );
        $stmt->execute(['id' => $planId]);
        $plan = $stmt->fetch();

        $redirectBack = self::safeRedirect($_POST['redirect'] ?? '/debts');

        if (!$plan || (int) $plan['branch_id'] !== Auth::branchId()) {
            $db->rollBack();
            http_response_code(404);
            View::render('errors/404', [], withLayout: false);
            return;
        }

        $amount = Money::parse($_POST['amount'] ?? '0');
        $paymentMethod = ($_POST['payment_method'] ?? 'cash') === 'card' ? 'card' : 'cash';
        if ($amount <= 0) {
            $db->rollBack();
            $_SESSION['flash_error'] = t('err.payment_amount_positive');
            header('Location: ' . $redirectBack);
            exit;
        }
        if ((float) $plan['remaining'] <= 0.01) {
            // Уже погашено (например, второй клик по «Принять»): пустой платёж на 0 сум не создаём.
            $db->rollBack();
            $_SESSION['flash_error'] = t('err.payment_already_paid');
            header('Location: ' . $redirectBack);
            exit;
        }
        if ($amount > (float) $plan['remaining']) {
            $amount = (float) $plan['remaining']; // не даём переплатить сверх остатка
        }

        try {
            $insert = $db->prepare(
                'INSERT INTO installment_payments (plan_id, amount, payment_method, paid_at, received_by, note)
                 VALUES (:plan_id, :amount, :payment_method, NOW(), :received_by, :note)'
            );
            $insert->execute([
                'plan_id'        => $planId,
                'payment_method' => $paymentMethod,
                'amount'      => $amount,
                'received_by' => Auth::userId(),
                'note'        => trim($_POST['note'] ?? ''),
            ]);

            $remainingAfter = (float) $plan['remaining'] - $amount;
            if ($remainingAfter <= 0.01) {
                $upd = $db->prepare("UPDATE installment_plans SET status = 'paid' WHERE id = :id");
                $upd->execute(['id' => $planId]);
            }
            // Если остаток ещё есть, статус (active/overdue) не трогаем вручную —
            // его самостоятельно поддерживает DebtMaintenance по фактической дате,
            // а не по факту последнего платежа.

            $db->commit();
        } catch (\Throwable $e) {
            $db->rollBack();
            AppLog::write('Payment failed: ' . $e->getMessage());
            $_SESSION['flash_error'] = t('err.payment_save_failed');
            header('Location: ' . $redirectBack);
            exit;
        }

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
                    GREATEST(ip.total_amount - ip.down_payment - COALESCE(paid.total_paid,0), 0) AS remaining,
                    last_payment.amount AS last_amount, last_payment.id AS last_payment_id
             FROM installment_plans ip
             JOIN clients c ON c.id = ip.client_id
             JOIN sales s ON s.id = ip.sale_id
             LEFT JOIN (
                 SELECT plan_id, SUM(amount) AS total_paid FROM installment_payments GROUP BY plan_id
             ) paid ON paid.plan_id = ip.id
             LEFT JOIN (
                 SELECT plan_id, amount, id FROM installment_payments
                 WHERE id IN (SELECT MAX(id) FROM installment_payments GROUP BY plan_id)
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
