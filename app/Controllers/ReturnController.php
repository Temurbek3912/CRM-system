<?php

namespace App\Controllers;

use App\Core\Activity;
use App\Core\AppLog;
use App\Core\Auth;
use App\Core\Csrf;
use App\Core\Database;
use App\Core\View;

class ReturnController
{
    /** История всех возвратов — общий список (аналог старого "отчёта по возвратам"). */
    public function index(): void
    {
        Auth::requireLogin();
        $db = Database::connection();

        $rows = $db->prepare(
            "SELECT r.id, r.quantity, r.reason, r.created_at,
                    p.model, p.photo,
                    si.unit_price, (r.quantity * si.unit_price) AS return_value,
                    s.id AS sale_id, s.receipt_number,
                    c.full_name AS client_name,
                    u.full_name AS user_name
             FROM returns r
             JOIN sale_items si ON si.id = r.sale_item_id
             JOIN products p ON p.id = si.product_id
             JOIN sales s ON s.id = si.sale_id
             LEFT JOIN clients c ON c.id = s.client_id
             LEFT JOIN users u ON u.id = r.user_id
             WHERE s.branch_id = :b
             ORDER BY r.created_at DESC
             LIMIT 300"
        );
        $rows->execute(['b' => Auth::branchId()]);

        View::render('returns/index', ['returns' => $rows->fetchAll()]);
    }

    /** Форма возврата — показывает чек с уже проданными и уже возвращёнными количествами. */
    public function form(int $saleId): void
    {
        Auth::requireLogin();
        $db = Database::connection();

        $sale = $db->prepare(
            'SELECT s.*, c.full_name AS client_name FROM sales s
             LEFT JOIN clients c ON c.id = s.client_id
             WHERE s.id = :id AND s.branch_id = :b'
        );
        $sale->execute(['id' => $saleId, 'b' => Auth::branchId()]);
        $sale = $sale->fetch();

        if (!$sale) {
            http_response_code(404);
            View::render('errors/404', [], withLayout: false);
            return;
        }

        $items = $db->prepare(
            "SELECT si.*, p.model,
                    COALESCE((SELECT SUM(r.quantity) FROM returns r WHERE r.sale_item_id = si.id), 0) AS already_returned
             FROM sale_items si
             JOIN products p ON p.id = si.product_id
             WHERE si.sale_id = :id"
        );
        $items->execute(['id' => $saleId]);

        View::render('returns/form', ['sale' => $sale, 'items' => $items->fetchAll(), 'errors' => []]);
    }

    public function store(int $saleId): void
    {
        Auth::requireLogin();
        Csrf::requireValid();

        $db = Database::connection();

        $sale = $db->prepare('SELECT * FROM sales WHERE id = :id AND branch_id = :b');
        $sale->execute(['id' => $saleId, 'b' => Auth::branchId()]);
        $sale = $sale->fetch();

        if (!$sale) {
            http_response_code(404);
            View::render('errors/404', [], withLayout: false);
            return;
        }

        $saleItemId = (int) ($_POST['sale_item_id'] ?? 0);
        $qty        = (int) ($_POST['quantity'] ?? 0);
        $reason     = trim($_POST['reason'] ?? '');

        // Блокируем строку чека ДО проверки «сколько уже возвращено»: иначе при двойном клике оба запроса
        // видят одно и то же «ещё можно вернуть» и возврат оформляется дважды (товар и деньги задваиваются).
        $db->beginTransaction();
        $db->prepare('SELECT id FROM sale_items WHERE id = :id AND sale_id = :sale_id FOR UPDATE')
           ->execute(['id' => $saleItemId, 'sale_id' => $saleId]);

        $item = $db->prepare(
            "SELECT si.*, COALESCE((SELECT SUM(r.quantity) FROM returns r WHERE r.sale_item_id = si.id), 0) AS already_returned
             FROM sale_items si WHERE si.id = :id AND si.sale_id = :sale_id"
        );
        $item->execute(['id' => $saleItemId, 'sale_id' => $saleId]);
        $item = $item->fetch();

        $errors = [];
        if (!$item) {
            $errors[] = t('err.return_item_not_found');
        } elseif ($qty <= 0) {
            $errors[] = t('err.return_qty_required');
        } elseif ($qty > ((int) $item['quantity'] - (int) $item['already_returned'])) {
            $errors[] = t('err.return_qty_exceeds');
        }

        if ($errors) {
            $db->rollBack();
            $this->renderFormWithErrors($saleId, $errors);
            return;
        }

        $returnValue  = $qty * (float) $item['unit_price'];
        $returnProfit = $qty * ((float) $item['unit_price'] - (float) $item['unit_cost']);

        try {
            $db->prepare(
                'INSERT INTO returns (sale_item_id, quantity, reason, user_id, created_at) VALUES (:si, :q, :r, :u, NOW())'
            )->execute(['si' => $saleItemId, 'q' => $qty, 'r' => $reason, 'u' => Auth::userId()]);

            // Товар возвращается на склад.
            $db->prepare('UPDATE products SET qty_in_stock = qty_in_stock + :q WHERE id = :id')
               ->execute(['q' => $qty, 'id' => $item['product_id']]);

            // Сумма и прибыль по чеку уменьшаются — иначе отчёты и дашборд
            // будут показывать прибыль по товару, которого уже нет у клиента.
            $db->prepare(
                'UPDATE sales SET total_amount = GREATEST(total_amount - :v, 0), profit_amount = profit_amount - :p WHERE id = :id'
            )->execute(['v' => $returnValue, 'p' => $returnProfit, 'id' => $saleId]);

            // Если ИМЕННО ЭТА позиция была "в долг" — остаток долга клиента
            // тоже уменьшается. Проверяем способ оплаты конкретного товара,
            // а не всего чека — в смешанном чеке (часть наличными, часть в
            // долг) это разные вещи.
            if ($item['payment_method'] === 'installment') {
                $db->prepare(
                    'UPDATE installment_plans SET total_amount = GREATEST(total_amount - :v, 0) WHERE sale_id = :id'
                )->execute(['v' => $returnValue, 'id' => $saleId]);

                // Если после возврата остатка по плану не осталось — закрываем план: вернули всё, что было «в долг» (сумма плана 0), —
                // «отменён»; клиент уже заплатил столько же или больше нового долга — «оплачен». Иначе план навсегда остался бы
                // «активным» с остатком 0: висел бы в списке долгов, а принять платёж по нему нельзя (остаток 0) — закрыть было бы нечем.
                // Остаток считается так же, как везде: сумма плана − первый взнос − платежи; порог 0,01 — как в DebtController::pay().
                $db->prepare(
                    "UPDATE installment_plans
                     SET status = CASE WHEN total_amount <= 0.01 THEN 'cancelled' ELSE 'paid' END
                     WHERE sale_id = :id AND status IN ('active', 'overdue')
                       AND total_amount - down_payment
                           - COALESCE((SELECT SUM(p.amount) FROM installment_payments p WHERE p.plan_id = installment_plans.id), 0) <= 0.01"
                )->execute(['id' => $saleId]);
            }

            // Пересчитываем статус чека: всё вернули или только часть.
            $totals = $db->prepare(
                'SELECT SUM(si.quantity) AS sold,
                        COALESCE((SELECT SUM(r.quantity) FROM returns r JOIN sale_items si2 ON si2.id = r.sale_item_id WHERE si2.sale_id = si.sale_id), 0) AS returned
                 FROM sale_items si WHERE si.sale_id = :id'
            );
            $totals->execute(['id' => $saleId]);
            $t = $totals->fetch();

            $status = 'completed';
            if ($t['returned'] > 0) {
                $status = ((int) $t['returned'] >= (int) $t['sold']) ? 'returned' : 'partially_returned';
            }
            $db->prepare('UPDATE sales SET status = :s WHERE id = :id')->execute(['s' => $status, 'id' => $saleId]);

            $db->commit();
        } catch (\Throwable $e) {
            $db->rollBack();
            AppLog::write('Return failed: ' . $e->getMessage());
            $this->renderFormWithErrors($saleId, [t('err.return_failed')]);
            return;
        }

        Activity::log('return', 'sale_item', $saleItemId, "qty={$qty}, reason={$reason}");
        $_SESSION['flash_success'] = t('flash.return_done');

        header('Location: /sales/' . $saleId . '/receipt');
        exit;
    }

    private function renderFormWithErrors(int $saleId, array $errors): void
    {
        $db = Database::connection();
        $sale = $db->prepare(
            'SELECT s.*, c.full_name AS client_name FROM sales s
             LEFT JOIN clients c ON c.id = s.client_id WHERE s.id = :id'
        );
        $sale->execute(['id' => $saleId]);

        $items = $db->prepare(
            "SELECT si.*, p.model,
                    COALESCE((SELECT SUM(r.quantity) FROM returns r WHERE r.sale_item_id = si.id), 0) AS already_returned
             FROM sale_items si JOIN products p ON p.id = si.product_id WHERE si.sale_id = :id"
        );
        $items->execute(['id' => $saleId]);

        View::render('returns/form', ['sale' => $sale->fetch(), 'items' => $items->fetchAll(), 'errors' => $errors]);
    }
}
