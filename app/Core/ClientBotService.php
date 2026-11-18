<?php

namespace App\Core;

/**
 * Клиентский бот: принимает сообщения клиентов. Сейчас — привязка Telegram-чата к карточке клиента
 * по ссылке из QR (/start <ключ>, см. BotLinks). Ключ случайный, поэтому привязать чужую карточку,
 * перебирая номера, нельзя; старые ссылки с номером карточки бот вежливо отклоняет.
 *
 * Опрос — фоновым процессом scripts/bot_worker.php (запускает лаунчер), а если он не запущен —
 * по-старому при открытии главной.
 */
class ClientBotService
{
    /** @return int Сколько новых клиентов подключилось за эту проверку. */
    public static function pollAndLink(): int
    {
        $linked = 0;
        foreach (TelegramNotifier::getUpdates(TelegramNotifier::CLIENT) as $update) {
            try {
                if (self::handleUpdate($update)) {
                    $linked++;
                }
            } catch (\Throwable $e) {
                AppLog::write('Client bot update failed: ' . $e->getMessage());
            }
        }
        return $linked;
    }

    /** Обработать одно сообщение клиента. true — чат только что привязан к карточке. */
    public static function handleUpdate(array $update): bool
    {
        $text = trim((string) ($update['message']['text'] ?? ''));
        $chatId = $update['message']['chat']['id'] ?? null;
        if (!$chatId || $text === '') {
            return false;
        }
        $chatId = (string) $chatId;

        $start = BotLinks::parseStart($text);
        if ($start !== null) {
            return self::link($chatId, $start);
        }
        return false;
    }

    /** @param array{key?:string, legacy?:bool} $start */
    private static function link(string $chatId, array $start): bool
    {
        if (!empty($start['legacy'])) {
            self::sendBoth($chatId, 'tg.client.link_outdated');
            return false;
        }
        $db = Database::connection();
        $stmt = $db->prepare('SELECT id FROM clients WHERE telegram_key = :k');
        $stmt->execute(['k' => (string) ($start['key'] ?? '')]);
        $clientId = (int) $stmt->fetchColumn();
        if ($clientId <= 0 || ($start['key'] ?? '') === '') {
            self::sendBoth($chatId, 'tg.client.link_invalid');
            return false;
        }
        $db->prepare('UPDATE clients SET telegram_chat_id = :chat WHERE id = :id')->execute(['chat' => $chatId, 'id' => $clientId]);
        TelegramNotifier::sendMessage(
            TelegramNotifier::CLIENT,
            $chatId,
            I18n::tIn(ReminderService::languageOf($clientId), 'tg.client.linked')
        );
        return true;
    }

    /** Язык собеседника ещё неизвестен (чат не привязан) — пишем на обоих языках. */
    private static function sendBoth(string $chatId, string $key): void
    {
        TelegramNotifier::sendMessage(TelegramNotifier::CLIENT, $chatId, I18n::tIn('ru', $key) . "\n\n" . I18n::tIn('uz', $key));
    }
}
