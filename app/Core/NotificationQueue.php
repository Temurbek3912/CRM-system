<?php

namespace App\Core;

/**
 * Очередь сообщений клиентам (этап 4.4): массовые напоминания и рассылки не отправляются прямо в запросе
 * страницы (сотни сообщений — это минуты, а Telegram ограничивает скорость), а ставятся в notifications_log
 * со статусом 'queued'. Их понемногу отправляет фоновый процесс бота (scripts/bot_worker.php → BotScheduler);
 * если он не запущен — страница, поставившая сообщения, отправляет сколько успеет сама (drain()).
 *
 * Чат берётся из карточки клиента в момент отправки: клиент успел отключиться — сообщение помечается
 * неотправленным, а не уходит в старый чат.
 */
final class NotificationQueue
{
    /** Сколько сообщений за один проход: ~20 сообщений/с у Telegram, нам хватает и меньше. */
    public const BATCH = 20;

    public static function enqueue(int $clientId, string $text, string $kind, ?int $broadcastId = null): void
    {
        Database::connection()->prepare(
            "INSERT INTO notifications_log (client_id, audience, channel, kind, broadcast_id, message, status, created_at)
             VALUES (:c, 'client', 'telegram', :kind, :b, :m, 'queued', NOW())"
        )->execute(['c' => $clientId, 'kind' => $kind, 'b' => $broadcastId, 'm' => $text]);
    }

    /** Сколько сообщений ещё ждёт отправки. */
    public static function pending(): int
    {
        return (int) Database::connection()->query("SELECT COUNT(*) FROM notifications_log WHERE status = 'queued'")->fetchColumn();
    }

    /**
     * Отправить до $limit сообщений из очереди (старые первыми). Возвращает, сколько ушло.
     * Строку сначала «забираем» (queued → sent условно), чтобы два процесса не отправили её дважды.
     */
    public static function drain(int $limit = self::BATCH, float $pauseSeconds = 0.05): int
    {
        if (!TelegramNotifier::isConfigured(TelegramNotifier::CLIENT)) {
            return 0;
        }
        $db = Database::connection();
        $rows = $db->query(
            "SELECT n.id, n.message, c.telegram_chat_id
             FROM notifications_log n LEFT JOIN clients c ON c.id = n.client_id
             WHERE n.status = 'queued' ORDER BY n.id LIMIT " . max(1, $limit)
        )->fetchAll(\PDO::FETCH_ASSOC);

        $claim = $db->prepare("UPDATE notifications_log SET status = 'sent', created_at = NOW() WHERE id = :id AND status = 'queued'");
        $fail = $db->prepare("UPDATE notifications_log SET status = 'failed' WHERE id = :id");
        $sent = 0;
        foreach ($rows as $row) {
            $claim->execute(['id' => $row['id']]);
            if ($claim->rowCount() === 0) {
                continue; // уже забрал другой процесс
            }
            $ok = !empty($row['telegram_chat_id'])
                && TelegramNotifier::sendMessage(TelegramNotifier::CLIENT, (string) $row['telegram_chat_id'], (string) $row['message']);
            if ($ok) {
                $sent++;
            } else {
                $fail->execute(['id' => $row['id']]);
            }
            if ($pauseSeconds > 0) {
                usleep((int) ($pauseSeconds * 1_000_000));
            }
        }
        return $sent;
    }
}
