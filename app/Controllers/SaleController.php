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
use App\Services\DebtService;
use App\Services\FinanceException;
use App\Services\SaleService;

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
        // «Новая продажа» из карточки клиента: /sales/create?client=ID — клиент сразу выбран.
        $initialClient = null;
        $cid = (int) ($_GET['client'] ?? 0);
        if ($cid > 0) {
            $stmt = Database::connection()->prepare(
                'SELECT c.id, c.full_name, c.phone1, ' . ClientController::DEBT_COLUMNS . ' FROM clients c WHERE c.id = :id AND c.branch_id = :b'
            );
            $stmt->execute(['id' => $cid, 'b' => Auth::branchId()]);
            $initialClient = ClientController::withRisk(array_filter([$stmt->fetch(\PDO::FETCH_ASSOC)]))[0] ?? null;
        }
        View::render('sales/create', ['errors' => [], 'initialClient' => $initialClient]);
    }

    public function store(): void
    {
        Auth::requireLogin();
        Csrf::requireValid();

        $cart = json_decode($_POST['cart_json'] ?? '[]', true);
        if (is_array($cart)) {
            // Суммы из формы разбираем так же, как везде (неразрывные пробелы, запятая).
            foreach ($cart as &$line) {
                if (is_array($line) && isset($line['unit_price'])) {
                    $line['unit_price'] = Money::parse($line['unit_price']);
                }
            }
            unset($line);
        }

        try {
            $result = (new SaleService(Database::connection()))->create([
                'branch_id'        => (int) Auth::branchId(),
                'user_id'          => (int) Auth::userId(),
                'client_id'        => (int) ($_POST['client_id'] ?? 0) ?: null,
                'cart'             => is_array($cart) ? $cart : [],
                'months'           => (int) ($_POST['months'] ?? 1),
                'down_payment'     => Money::parse($_POST['down_payment'] ?? '0'),
                'cash_method'      => ($_POST['cash_payment_method'] ?? 'cash') === 'card' ? 'card' : 'cash',
                // Кассир продаёт только по цене из карточки товара (решение владельца, 17.11.2026).
                'can_change_price' => Auth::can('sales.change_price'),
                // Лимит долга (этап 4.2): кассиру сверх лимита нельзя, менеджеру и владельцу — можно, с записью в журнал.
                'can_exceed_limit'     => Auth::can('sales.exceed_limit'),
                'default_credit_limit' => self::defaultCreditLimit(),
            ]);
        } catch (FinanceException $e) {
            View::render('sales/create', ['errors' => [$e->message()]]);
            return;
        } catch (\Throwable $e) {
            AppLog::write('Sale create failed: ' . $e->getMessage());
            View::render('sales/create', ['errors' => [t('err.sale_failed')]]);
            return;
        }

        $saleId = $result['sale_id'];
        Activity::log('create', 'sale', $saleId, "total={$result['total']}, type={$result['type']}, credit={$result['credit']}");
        $branchId = (int) Auth::branchId();
        $who = (string) Auth::fullName();
        foreach ($result['price_changes'] as $change) {
            Activity::log('price_change', 'sale', $saleId, "product={$change['product_id']} ({$change['model']}): {$change['from']} → {$change['to']}");
            AdminBotService::notifyOwner($branchId, 'price_change', [
                'model' => $change['model'], 'from' => number_format((float) ($change['from']), 0, '.', ' '), 'to' => number_format((float) ($change['to']), 0, '.', ' '),
                'receipt' => $result['receipt'], 'user' => $who,
            ]);
        }
        if ($result['over_limit']) {
            Activity::log('sale.over_limit', 'sale', $saleId, "limit={$result['over_limit']['limit']} debt_after={$result['over_limit']['debt_after']}");
            $clientName = (string) Database::connection()->query('SELECT full_name FROM clients WHERE id = ' . (int) ($_POST['client_id'] ?? 0))->fetchColumn();
            AdminBotService::notifyOwner($branchId, 'over_limit', [
                'client' => $clientName, 'debt' => number_format((float) ($result['over_limit']['debt_after']), 0, '.', ' '),
                'limit' => number_format((float) ($result['over_limit']['limit']), 0, '.', ' '), 'receipt' => $result['receipt'], 'user' => $who,
            ]);
        }

        header('Location: /sales/' . $saleId . '/receipt');
        exit;
    }

    /** Общий лимит долга из настроек (Настройки → Клиенты); пусто или 0 — без лимита. */
    public static function defaultCreditLimit(): ?float
    {
        $v = (float) (\App\Core\Settings::get('credit_limit_default') ?? 0);
        return $v > 0 ? $v : null;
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
        $schedule = $plan ? ((new DebtService($db))->schedules([(int) $plan['id']])[(int) $plan['id']] ?? []) : [];

        View::render('sales/receipt', [
            'sale'     => $sale,
            'items'    => $items->fetchAll(),
            'plan'     => $plan,
            'schedule' => $schedule,
        ], withLayout: false);
    }
}
