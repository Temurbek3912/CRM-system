<?php

namespace App\Controllers;

use App\Core\Activity;
use App\Core\AdminBotService;
use App\Core\AppLog;
use App\Core\Auth;
use App\Core\Csrf;
use App\Core\Database;
use App\Core\Money;
use App\Core\ReminderService;
use App\Core\View;

class SaleController
{
    public function index(): void
    {
        Auth::requireLogin();
        $db = Database::connection();

        $stmt = $db->prepare(
            'SELECT s.*, c.full_name AS client_name
             FROM sales s
             LEFT JOIN clients c ON c.id = s.client_id
             WHERE s.branch_id = :b
             ORDER BY s.created_at DESC
             LIMIT 100'
        );
        $stmt->execute(['b' => Auth::branchId()]);

        View::render('sales/index', ['sales' => $stmt->fetchAll()]);
    }

    public function create(): void
    {
        Auth::requireLogin();
        View::render('sales/create', ['errors' => []]);
    }

    public function store(): void
    {
        Auth::requireLogin();
        Csrf::requireValid();

        $clientId  = (int) ($_POST['client_id'] ?? 0) ?: null;
        $months    = max(1, (int) ($_POST['months'] ?? 1));
        // Первый взнос не может быть отрицательным: иначе долг клиента искусственно вырастал бы.
        $downPayment = max(0.0, Money::parse($_POST['down_payment'] ?? '0'));
        $cashPaymentMethod = ($_POST['cash_payment_method'] ?? 'cash') === 'card' ? 'card' : 'cash';
        $cartRaw   = $_POST['cart_json'] ?? '[]';
        $cart      = json_decode($cartRaw, true);

        $errors = [];

        if (!is_array($cart) || count($cart) === 0) {
            $errors[] = t('err.sale_empty');
        }

        $db = Database::connection();
        $products = [];

        if (!$errors) {
            // Собираем актуальные данные по товарам из базы — цену продажи можно
            // менять на кассе (торг — обычная практика), но себестоимость для
            // расчёта прибыли ВСЕГДА берётся из базы, а не от клиента браузера.
            foreach ($cart as $line) {
                $productId = (int) ($line['product_id'] ?? 0);
                $qty = (int) ($line['quantity'] ?? 0);
                if ($productId <= 0 || $qty <= 0) {
                    continue;
                }

                $stmt = $db->prepare('SELECT * FROM products WHERE id = :id AND branch_id = :b AND is_active = 1');
                $stmt->execute(['id' => $productId, 'b' => Auth::branchId()]);
                $product = $stmt->fetch();

                if (!$product) {
                    $errors[] = t('err.sale_product_missing');
                    break;
                }
                if ($qty > (int) $product['qty_in_stock']) {
                    $errors[] = t('err.sale_insufficient_stock', ['model' => $product['model'], 'qty' => $product['qty_in_stock']]);
                    break;
                }

                $unitPrice = isset($line['unit_price']) ? Money::parse($line['unit_price']) : (float) $product['sale_price'];
                if ($unitPrice < 0) {
                    $unitPrice = (float) $product['sale_price'];
                }

                // Способ оплаты — за каждый товар отдельно: часть чека можно
                // оплатить сразу, а часть взять в долг (явный запрос клиента).
                $paymentMethod = (isset($line['payment_method']) && $line['payment_method'] === 'installment')
                    ? 'installment' : 'cash';

                $products[] = [
                    'product'        => $product,
                    'quantity'       => $qty,
                    'unit_price'     => $unitPrice,
                    'unit_cost'      => (float) $product['purchase_price'],
                    'payment_method' => $paymentMethod,
                ];
            }

            if (!$products && !$errors) {
                $errors[] = t('err.sale_empty');
            }
        }

        $cashTotal = 0.0;
        $creditTotal = 0.0;
        $cashProfit = 0.0;
        $creditProfit = 0.0;
        foreach ($products as $p) {
            $lineTotal = $p['unit_price'] * $p['quantity'];
            $lineProfit = ($p['unit_price'] - $p['unit_cost']) * $p['quantity'];
            if ($p['payment_method'] === 'installment') {
                $creditTotal += $lineTotal;
                $creditProfit += $lineProfit;
            } else {
                $cashTotal += $lineTotal;
                $cashProfit += $lineProfit;
            }
        }
        $totalAmount = $cashTotal + $creditTotal;
        $profitAmount = $cashProfit + $creditProfit;

        if (!$errors && $creditTotal > 0 && !$clientId) {
            $errors[] = t('err.sale_credit_needs_client');
        }
        if (!$errors && $creditTotal > 0 && $downPayment > $creditTotal) {
            $errors[] = t('err.sale_down_payment_too_big');
        }

        if ($errors) {
            View::render('sales/create', ['errors' => $errors]);
            return;
        }

        $saleType = 'cash';
        if ($creditTotal > 0 && $cashTotal > 0) {
            $saleType = 'mixed';
        } elseif ($creditTotal > 0) {
            $saleType = 'installment';
        }

        $db->beginTransaction();
        try {
            $tempReceipt = 'TMP-' . bin2hex(random_bytes(6));
            $saleStmt = $db->prepare(
                'INSERT INTO sales (branch_id, client_id, user_id, receipt_number, sale_type, total_amount, profit_amount, cash_payment_method, status, created_at)
                 VALUES (:branch_id, :client_id, :user_id, :receipt, :sale_type, :total, :profit, :cash_method, \'completed\', NOW())'
            );
            $saleStmt->execute([
                'branch_id'   => Auth::branchId(),
                'client_id'   => $clientId,
                'user_id'     => Auth::userId(),
                'receipt'     => $tempReceipt,
                'sale_type'   => $saleType,
                'total'       => $totalAmount,
                'profit'      => $profitAmount,
                'cash_method' => $cashPaymentMethod,
            ]);
            $saleId = (int) $db->lastInsertId();

            $receiptNumber = 'MM-' . str_pad((string) $saleId, 5, '0', STR_PAD_LEFT);
            $db->prepare('UPDATE sales SET receipt_number = :r WHERE id = :id')
               ->execute(['r' => $receiptNumber, 'id' => $saleId]);

            $itemStmt = $db->prepare(
                'INSERT INTO sale_items (sale_id, product_id, quantity, unit_price, unit_cost, line_total, payment_method)
                 VALUES (:sale_id, :product_id, :qty, :unit_price, :unit_cost, :line_total, :payment_method)'
            );
            $stockStmt = $db->prepare(
                'UPDATE products SET qty_in_stock = qty_in_stock - :qty
                 WHERE id = :id AND qty_in_stock >= :qty2'
            );

            foreach ($products as $p) {
                $lineTotal = $p['unit_price'] * $p['quantity'];
                $itemStmt->execute([
                    'sale_id'        => $saleId,
                    'product_id'     => $p['product']['id'],
                    'qty'            => $p['quantity'],
                    'unit_price'     => $p['unit_price'],
                    'unit_cost'      => $p['unit_cost'],
                    'line_total'     => $lineTotal,
                    'payment_method' => $p['payment_method'],
                ]);

                $stockStmt->execute([
                    'qty'  => $p['quantity'],
                    'id'   => $p['product']['id'],
                    'qty2' => $p['quantity'],
                ]);
                if ($stockStmt->rowCount() === 0) {
                    // Кто-то другой успел продать этот же товар первым — отменяем всё.
                    throw new \RuntimeException(t('err.sale_sold_out', ['model' => $p['product']['model']]));
                }
            }

            if ($creditTotal > 0) {
                // Долг создаётся только на ту часть чека, что отмечена "в долг" —
                // не на всю сумму покупки, если часть оплачена сразу.
                $monthlyAmount = round(($creditTotal - $downPayment) / $months);
                // Если первым взносом покрыта вся «долговая» часть, остатка нет — план сразу «погашен».
                // Иначе он навсегда остался бы «активным» с остатком 0: висел бы в списке долгов, а принять
                // платёж по нему нельзя (остаток 0), то есть закрыть его было бы нечем.
                $planStatus = ($creditTotal - $downPayment) <= 0.01 ? 'paid' : 'active';
                $planStmt = $db->prepare(
                    'INSERT INTO installment_plans (sale_id, client_id, total_amount, down_payment, months, monthly_amount, start_date, status, created_at)
                     VALUES (:sale_id, :client_id, :total, :down, :months, :monthly, CURDATE(), :status, NOW())'
                );
                $planStmt->execute([
                    'sale_id' => $saleId,
                    'client_id' => $clientId,
                    'total'   => $creditTotal,
                    'down'    => $downPayment,
                    'months'  => $months,
                    'monthly' => $monthlyAmount,
                    'status'  => $planStatus,
                ]);
            }

            $db->commit();
        } catch (\Throwable $e) {
            $db->rollBack();
            AppLog::write('Sale create failed: ' . $e->getMessage());
            $message = $e instanceof \RuntimeException ? $e->getMessage() : t('err.sale_failed');
            View::render('sales/create', ['errors' => [$message]]);
            return;
        }

        Activity::log('create', 'sale', $saleId, "total={$totalAmount}, type={$saleType}, credit={$creditTotal}");

        header('Location: /sales/' . $saleId . '/receipt');
        exit;
    }

    /**
     * Уведомления клиенту и персоналу о продаже в долг — вызывается тихим
     * фоновым запросом уже СО страницы чека (см. sales/receipt.php), а не
     * отсюда напрямую. Причина та же, что и с дашбордом: если сейчас нет
     * интернета, каждый звонок к Telegram может ждать несколько секунд —
     * кассир не должен на это смотреть в момент оформления продажи.
     */
    public function notify(int $id): void
    {
        Auth::requireLogin();
        Csrf::requireValid();
        header('Content-Type: application/json; charset=utf-8');

        // Не отправлять дважды, если страницу чека случайно обновили.
        if (!empty($_SESSION['notified_sale_' . $id])) {
            echo json_encode(['skipped' => true]);
            return;
        }
        $_SESSION['notified_sale_' . $id] = true;

        $db = Database::connection();
        $sale = $db->prepare(
            "SELECT s.*, c.full_name AS client_name
             FROM sales s LEFT JOIN clients c ON c.id = s.client_id
             WHERE s.id = :id AND s.branch_id = :b AND s.sale_type IN ('installment','mixed')"
        );
        $sale->execute(['id' => $id, 'b' => Auth::branchId()]);
        $sale = $sale->fetch();

        if (!$sale || !$sale['client_id']) {
            echo json_encode(['skipped' => true]);
            return;
        }

        $plan = $db->prepare('SELECT total_amount, down_payment FROM installment_plans WHERE sale_id = :id');
        $plan->execute(['id' => $id]);
        $plan = $plan->fetch();
        if (!$plan) {
            echo json_encode(['skipped' => true]);
            return;
        }

        // total_amount плана — это уже сумма только "в долг" части чека (не всего чека),
        // см. SaleController::store(). Добавленный долг = сумма плана минус первый взнос.
        $addedDebt = (float) $plan['total_amount'] - (float) $plan['down_payment'];

        ReminderService::notifyNewDebt((int) $sale['client_id'], $addedDebt);
        AdminBotService::notifyCreditSale((int) $sale['branch_id'], (int) $sale['client_id'], $sale['client_name'], (float) $plan['total_amount'], $sale['receipt_number']);

        echo json_encode(['ok' => true]);
    }

    public function receipt(int $id): void
    {
        Auth::requireLogin();
        $db = Database::connection();

        $sale = $db->prepare(
            'SELECT s.*, c.full_name AS client_name, c.phone1 AS client_phone
             FROM sales s LEFT JOIN clients c ON c.id = s.client_id
             WHERE s.id = :id AND s.branch_id = :b'
        );
        $sale->execute(['id' => $id, 'b' => Auth::branchId()]);
        $sale = $sale->fetch();

        if (!$sale) {
            http_response_code(404);
            View::render('errors/404', [], withLayout: false);
            return;
        }

        $items = $db->prepare(
            'SELECT si.*, p.model FROM sale_items si JOIN products p ON p.id = si.product_id WHERE si.sale_id = :id'
        );
        $items->execute(['id' => $id]);

        $plan = null;
        if (in_array($sale['sale_type'], ['installment', 'mixed'], true)) {
            $planStmt = $db->prepare('SELECT * FROM installment_plans WHERE sale_id = :id');
            $planStmt->execute(['id' => $id]);
            $plan = $planStmt->fetch() ?: null;
        }

        View::render('sales/receipt', [
            'sale'  => $sale,
            'items' => $items->fetchAll(),
            'plan'  => $plan,
        ], withLayout: false);
    }
}
