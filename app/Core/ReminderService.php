<?php

namespace App\Core;

/**
 * Всё, что бот пишет КЛИЕНТАМ (не сотрудникам — для них см. AdminBotService).
 *
 * Три повода написать клиенту:
 *  1. Взял товар в долг — сразу сообщаем сумму и новый общий долг.
 *  2. Внёс платёж — подтверждаем сумму и остаток.
 *  3. Просрочка — напоминание, не чаще раза в сутки на клиента (см.
 *     DebtMaintenance/sendDueReminders).
 */
class ReminderService
{
    private const MIN_HOURS_BETWEEN_OVERDUE_REMINDERS = 24;

    /** Автонапоминания о просрочке — вызывается по мере открытия дашборда, без cron. */
    public static function sendDueReminders(int $branchId): int
    {
        if (!TelegramNotifier::isConfigured(TelegramNotifier::CLIENT)) {
            return 0;
        }

        $db = Database::connection();

        $stmt = $db->prepare(
            "SELECT ip.id AS plan_id, c.id AS client_id, c.full_name, c.telegram_chat_id, c.language,
                    GREATEST(ip.total_amount - ip.down_payment - COALESCE(paid.total_paid,0), 0) AS remaining
             FROM installment_plans ip
             JOIN clients c ON c.id = ip.client_id
             JOIN sales s ON s.id = ip.sale_id
             LEFT JOIN (
                 SELECT plan_id, SUM(amount) AS total_paid FROM installment_payments GROUP BY plan_id
             ) paid ON paid.plan_id = ip.id
             WHERE s.branch_id = :b
               AND ip.status = 'overdue'
               AND c.telegram_chat_id IS NOT NULL
               AND NOT EXISTS (
                   SELECT 1 FROM notifications_log n
                   WHERE n.client_id = c.id AND n.channel = 'telegram' AND n.audience = 'client'
                     AND n.status = 'sent'
                     AND n.created_at > DATE_SUB(NOW(), INTERVAL :hours HOUR)
               )"
        );
        $stmt->execute(['b' => $branchId, 'hours' => self::MIN_HOURS_BETWEEN_OVERDUE_REMINDERS]);
        $due = $stmt->fetchAll();

        $sent = 0;
        foreach ($due as $row) {
            $text = self::overdueText($row['full_name'], (float) $row['remaining'], I18n::normalize($row['language'] ?? null));
            if (self::send((int) $row['client_id'], $row['telegram_chat_id'], $text)) {
                $sent++;
            }
        }

        return $sent;
    }

    /** Клиент только что взял товар в долг — сообщаем сумму и общий долг сразу же. */
    public static function notifyNewDebt(int $clientId, float $addedAmount): bool
    {
        if (!TelegramNotifier::isConfigured(TelegramNotifier::CLIENT)) {
            return false;
        }

        $client = self::findClient($clientId);
        if (!$client || empty($client['telegram_chat_id'])) {
            return false;
        }

        $total = self::totalOutstandingDebt($clientId);
        $text = self::tr(I18n::normalize($client['language'] ?? null), 'tg.client.new_debt', [
            'name'  => $client['full_name'],
            'added' => self::fmt($addedAmount),
            'total' => self::fmt($total),
        ]);

        return self::send($clientId, $client['telegram_chat_id'], $text);
    }

    /** Клиент только что внёс платёж — подтверждаем сумму и остаток. */
    public static function notifyPayment(int $clientId, string $chatId, float $paidAmount, float $remainingOnPlan): bool
    {
        if (!TelegramNotifier::isConfigured(TelegramNotifier::CLIENT)) {
            return false;
        }

        $totalRemaining = self::totalOutstandingDebt($clientId);
        $text = self::tr(self::languageOf($clientId), 'tg.client.payment', [
            'paid'  => self::fmt($paidAmount),
            'plan'  => self::fmt($remainingOnPlan),
            'total' => self::fmt($totalRemaining),
        ]);

        return self::send($clientId, $chatId, $text);
    }

    public static function sendManual(int $clientId, string $chatId, string $text): bool
    {
        return self::send($clientId, $chatId, $text);
    }

    /** Сколько клиент должен всего (по всем активным/просроченным планам). */
    public static function totalOutstandingDebt(int $clientId): float
    {
        $stmt = Database::connection()->prepare(
            "SELECT COALESCE(SUM(GREATEST(ip.total_amount - ip.down_payment - COALESCE(paid.total_paid,0), 0)), 0) AS total
             FROM installment_plans ip
             LEFT JOIN (
                 SELECT plan_id, SUM(amount) AS total_paid FROM installment_payments GROUP BY plan_id
             ) paid ON paid.plan_id = ip.id
             WHERE ip.client_id = :id AND ip.status IN ('active','overdue')"
        );
        $stmt->execute(['id' => $clientId]);
        return (float) $stmt->fetch()['total'];
    }

    private static function findClient(int $clientId): ?array
    {
        $stmt = Database::connection()->prepare('SELECT full_name, telegram_chat_id, language FROM clients WHERE id = :id');
        $stmt->execute(['id' => $clientId]);
        return $stmt->fetch() ?: null;
    }

    /** Язык сообщений клиента (колонка clients.language); нет клиента или значения — язык по умолчанию. */
    public static function languageOf(int $clientId): string
    {
        $stmt = Database::connection()->prepare('SELECT language FROM clients WHERE id = :id');
        $stmt->execute(['id' => $clientId]);
        $row = $stmt->fetch();
        return I18n::normalize($row['language'] ?? null);
    }

    /**
     * Перевод на язык КЛИЕНТА, а не сотрудника, который сейчас за компьютером.
     * {cur} (валюта) подставляется сам — на том же языке, что и весь текст.
     */
    private static function tr(string $lang, string $key, array $params = []): string
    {
        return I18n::tIn($lang, $key, $params + ['cur' => I18n::tIn($lang, 'common.currency')]);
    }

    private static function send(int $clientId, string $chatId, string $text): bool
    {
        $ok = TelegramNotifier::sendMessage(TelegramNotifier::CLIENT, $chatId, $text);

        Database::connection()->prepare(
            "INSERT INTO notifications_log (client_id, audience, channel, message, status, created_at)
             VALUES (:client_id, 'client', 'telegram', :message, :status, NOW())"
        )->execute([
            'client_id' => $clientId,
            'message'   => $text,
            'status'    => $ok ? 'sent' : 'failed',
        ]);

        return $ok;
    }

    private static function overdueText(string $fullName, float $remaining, string $lang): string
    {
        return self::tr($lang, 'tg.client.overdue', [
            'name'      => $fullName,
            'remaining' => self::fmt($remaining),
        ]);
    }

    private static function fmt(float $amount): string
    {
        return number_format($amount, 0, '.', ' ');
    }
}
