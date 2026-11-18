<?php

namespace App\Core;

/**
 * Бот для владельца и сотрудников — отдельный от клиентского (свой токен,
 * свой username, настраивается в «Настройки» самим сотрудником для себя).
 *
 * Делает три вещи:
 *  1. /start <ключ> — привязывает Telegram сотрудника (случайный ключ из BotLinks, не номер — этап 4.3).
 *  2. Любой другой текст от УЖЕ привязанного сотрудника — ищет клиента по
 *     ID (если написали число) или по имени (если текст) и отвечает списком
 *     с долгом. Люди, которых бот не узнал (не привязаны) — игнорируются,
 *     чтобы случайный человек, нашедший ссылку, не мог искать клиентов.
 *  3. Автоматические уведомления о новых продажах в долг и о клиентах с
 *     давней просрочкой — рассылаются всем привязанным сотрудникам.
 *
 * Язык: каждому сотруднику сообщения приходят на ЕГО языке (users.language,
 * выбирается в «Настройки → Мои уведомления»); если не выбран — на языке по
 * умолчанию магазина (app_settings.telegram_staff_bot_lang). Поэтому текст
 * рендерится отдельно для каждого получателя, а не один раз на всех.
 */
class AdminBotService
{
    private const LONG_OVERDUE_DAYS = 14; // совпадает с overdue_critical_days в config.php по смыслу
    private const MAX_SEARCH_RESULTS = 8;

    /** @return int Сколько новых сотрудников подключилось за эту проверку. */
    public static function pollAndHandle(): int
    {
        $updates = TelegramNotifier::getUpdates(TelegramNotifier::STAFF);
        if (!$updates) {
            return 0;
        }

        $db = Database::connection();
        $linked = 0;

        foreach ($updates as $update) {
            $text = trim($update['message']['text'] ?? '');
            $chatId = $update['message']['chat']['id'] ?? null;
            if (!$chatId || $text === '') {
                continue;
            }

            // Привязка по ссылке из «Настроек» сотрудника: /start <случайный ключ> (BotLinks), не номер.
            $start = BotLinks::parseStart($text);
            if ($start !== null) {
                if (self::linkStaff($start, (string) $chatId)) {
                    $linked++;
                }
                continue;
            }

            // Не /start — значит это, возможно, поисковый запрос. Отвечаем
            // только тем, кто уже привязан (см. пояснение в доке класса),
            // и ищем только среди клиентов ЕГО ЖЕ филиала.
            $staff = self::findStaff((string) $chatId);
            if ($staff !== null) {
                self::handleSearch((string) $chatId, $text, $staff['branch_id'], $staff['lang']);
            }
        }

        return $linked;
    }

    /** @param array{key?:string, legacy?:bool} $start */
    private static function linkStaff(array $start, string $chatId): bool
    {
        $db = Database::connection();
        $key = (string) ($start['key'] ?? '');
        $userId = 0;
        if ($key !== '') {
            $find = $db->prepare('SELECT id FROM users WHERE telegram_key = :k AND is_active = 1');
            $find->execute(['k' => $key]);
            $userId = (int) $find->fetchColumn();
        }
        if ($userId <= 0) {
            $msgKey = !empty($start['legacy']) ? 'tg.staff.link_outdated' : 'tg.staff.link_invalid';
            TelegramNotifier::sendMessage(TelegramNotifier::STAFF, $chatId, I18n::tIn('ru', $msgKey) . "\n\n" . I18n::tIn('uz', $msgKey));
            return false;
        }
        $stmt = $db->prepare('UPDATE users SET telegram_chat_id = :chat WHERE id = :id');
        $stmt->execute(['chat' => $chatId, 'id' => $userId]);

        if ($stmt->rowCount() > 0) {
            TelegramNotifier::sendMessage(
                TelegramNotifier::STAFF,
                $chatId,
                self::tr(self::langOfUser($userId), 'tg.staff.linked')
            );
            return true;
        }
        return false;
    }

    /**
     * @return array{branch_id:int, lang:string}|null Филиал и язык сотрудника, если этот
     *         чат привязан к активному сотруднику, иначе null.
     */
    private static function findStaff(string $chatId): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT branch_id, language FROM users WHERE telegram_chat_id = :chat AND is_active = 1'
        );
        $stmt->execute(['chat' => $chatId]);
        $row = $stmt->fetch();
        return $row
            ? ['branch_id' => (int) $row['branch_id'], 'lang' => self::langFor($row['language'])]
            : null;
    }

    private static function handleSearch(string $chatId, string $query, int $branchId, string $lang): void
    {
        $db = Database::connection();

        if (ctype_digit($query)) {
            $stmt = $db->prepare(
                "SELECT c.id, c.full_name, c.phone1,
                        COALESCE(SUM(GREATEST(ip.total_amount - COALESCE(paid.total_paid,0), 0)), 0) AS debt
                 FROM clients c
                 LEFT JOIN installment_plans ip ON ip.client_id = c.id AND ip.status IN ('active','overdue')
                 LEFT JOIN (
                     SELECT plan_id, SUM(amount) AS total_paid FROM installment_payments GROUP BY plan_id
                 ) paid ON paid.plan_id = ip.id
                 WHERE c.id = :q AND c.branch_id = :b
                 GROUP BY c.id, c.full_name, c.phone1"
            );
            $stmt->execute(['q' => (int) $query, 'b' => $branchId]);
        } else {
            $stmt = $db->prepare(
                "SELECT c.id, c.full_name, c.phone1,
                        COALESCE(SUM(GREATEST(ip.total_amount - COALESCE(paid.total_paid,0), 0)), 0) AS debt
                 FROM clients c
                 LEFT JOIN installment_plans ip ON ip.client_id = c.id AND ip.status IN ('active','overdue')
                 LEFT JOIN (
                     SELECT plan_id, SUM(amount) AS total_paid FROM installment_payments GROUP BY plan_id
                 ) paid ON paid.plan_id = ip.id
                 WHERE c.full_name LIKE :q AND c.branch_id = :b
                 GROUP BY c.id, c.full_name, c.phone1
                 LIMIT :lim"
            );
            $stmt->bindValue('q', '%' . $query . '%');
            $stmt->bindValue('b', $branchId, \PDO::PARAM_INT);
            $stmt->bindValue('lim', self::MAX_SEARCH_RESULTS, \PDO::PARAM_INT);
        }
        $stmt->execute();
        $results = $stmt->fetchAll();

        if (!$results) {
            TelegramNotifier::sendMessage(TelegramNotifier::STAFF, $chatId, self::tr($lang, 'tg.staff.not_found', ['query' => $query]));
            return;
        }

        $lines = [];
        foreach ($results as $c) {
            $debt = number_format((float) $c['debt'], 0, '.', ' ');
            $lines[] = self::tr($lang, 'tg.staff.client_line', [
                'id'    => $c['id'],
                'name'  => $c['full_name'],
                'phone' => $c['phone1'],
                'debt'  => $debt,
            ]);
        }
        TelegramNotifier::sendMessage(TelegramNotifier::STAFF, $chatId, implode("\n", $lines));
    }

    /** Продан товар в долг — уведомляем всех привязанных сотрудников того же филиала. */
    public static function notifyCreditSale(int $branchId, int $clientId, string $clientName, float $amount, string $receiptNumber): void
    {
        if (!TelegramNotifier::isConfigured(TelegramNotifier::STAFF)) {
            return;
        }
        self::broadcastToStaff($branchId, 'tg.staff.credit_sale', [
            'client'  => $clientName,
            'amount'  => number_format($amount, 0, '.', ' '),
            'receipt' => $receiptNumber,
        ], $clientId);
    }

    /** Раз в сутки на клиента: клиенты, которые давно (см. LONG_OVERDUE_DAYS) не платят. */
    public static function notifyLongOverdue(int $branchId): int
    {
        if (!TelegramNotifier::isConfigured(TelegramNotifier::STAFF)) {
            return 0;
        }

        $db = Database::connection();
        $stmt = $db->prepare(
            "SELECT c.id AS client_id, c.full_name,
                    GREATEST(ip.total_amount - COALESCE(paid.total_paid,0), 0) AS remaining,
                    DATEDIFF(CURDATE(), od.overdue_since) AS days_overdue
             FROM installment_plans ip
             JOIN clients c ON c.id = ip.client_id
             JOIN sales s ON s.id = ip.sale_id
             LEFT JOIN (
                 SELECT plan_id, SUM(amount) AS total_paid FROM installment_payments GROUP BY plan_id
             ) paid ON paid.plan_id = ip.id
             " . \App\Services\DebtService::SCHEDULE_JOIN . "
             WHERE s.branch_id = :b AND ip.status = 'overdue'
               AND DATEDIFF(CURDATE(), od.overdue_since) >= :days
               AND NOT EXISTS (
                   SELECT 1 FROM notifications_log n
                   WHERE n.audience = 'staff' AND n.channel = 'telegram' AND n.client_id = c.id
                     AND n.status = 'sent' AND n.created_at > DATE_SUB(NOW(), INTERVAL 24 HOUR)
               )"
        );
        $stmt->execute(['b' => $branchId, 'days' => self::LONG_OVERDUE_DAYS]);
        $rows = $stmt->fetchAll();

        foreach ($rows as $row) {
            self::broadcastToStaff($branchId, 'tg.staff.long_overdue', [
                'days'      => $row['days_overdue'],
                'name'      => $row['full_name'],
                'remaining' => number_format((float) $row['remaining'], 0, '.', ' '),
            ], (int) $row['client_id']);
        }

        return count($rows);
    }

    /** Язык по умолчанию для персонала — общая настройка магазина (Настройки → Уведомления, владелец). */
    private static function defaultLang(): string
    {
        return I18n::normalize(Settings::get('telegram_staff_bot_lang'));
    }

    /**
     * Язык конкретного сотрудника: свой (users.language), а если не выбран
     * (NULL/пусто) — язык по умолчанию магазина. $default можно передать
     * готовым, чтобы не читать настройку из базы на каждого получателя.
     */
    private static function langFor(?string $userLang, ?string $default = null): string
    {
        return ($userLang === null || $userLang === '')
            ? ($default ?? self::defaultLang())
            : I18n::normalize($userLang);
    }

    /** Язык сотрудника по его id (нужен для приветствия сразу после привязки). */
    private static function langOfUser(int $userId): string
    {
        $stmt = Database::connection()->prepare('SELECT language FROM users WHERE id = :id');
        $stmt->execute(['id' => $userId]);
        $row = $stmt->fetch();
        return self::langFor($row['language'] ?? null);
    }

    /** Перевод на указанный язык; {cur} (валюта) подставляется сам — на том же языке. */
    private static function tr(string $lang, string $key, array $params = []): string
    {
        return I18n::tIn($lang, $key, $params + ['cur' => I18n::tIn($lang, 'common.currency')]);
    }

    /**
     * Рассылка всем привязанным сотрудникам филиала. Принимает КЛЮЧ перевода и
     * параметры, а не готовый текст: каждый получатель видит сообщение на своём
     * языке. В журнал пишется одна запись на уведомление — текст на языке по
     * умолчанию (получателей может быть несколько, строка на каждого не нужна).
     */
    private static function broadcastToStaff(int $branchId, string $key, array $params, ?int $clientId = null): void
    {
        $db = Database::connection();
        $stmt = $db->prepare(
            'SELECT telegram_chat_id, language FROM users WHERE branch_id = :b AND telegram_chat_id IS NOT NULL AND is_active = 1'
        );
        $stmt->execute(['b' => $branchId]);
        $staff = $stmt->fetchAll();

        $default = self::defaultLang();
        $anySent = false;
        foreach ($staff as $s) {
            $text = self::tr(self::langFor($s['language'], $default), $key, $params);
            if (TelegramNotifier::sendMessage(TelegramNotifier::STAFF, $s['telegram_chat_id'], $text)) {
                $anySent = true;
            }
        }

        $db->prepare(
            "INSERT INTO notifications_log (client_id, audience, channel, message, status, created_at)
             VALUES (:client_id, 'staff', 'telegram', :message, :status, NOW())"
        )->execute([
            'client_id' => $clientId,
            'message'   => self::tr($default, $key, $params),
            'status'    => $anySent ? 'sent' : 'failed',
        ]);
    }
}
