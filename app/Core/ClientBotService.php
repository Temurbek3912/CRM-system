<?php

namespace App\Core;

/**
 * Клиентский бот умеет только одно: обработать /start <id_клиента> и
 * привязать Telegram-чат к карточке клиента. Никакого интерактивного
 * поиска здесь нет — это в боте для персонала (см. AdminBotService).
 */
class ClientBotService
{
    /** @return int Сколько новых клиентов подключилось за эту проверку. */
    public static function pollAndLink(): int
    {
        $updates = TelegramNotifier::getUpdates(TelegramNotifier::CLIENT);
        if (!$updates) {
            return 0;
        }

        $db = Database::connection();
        $linked = 0;

        foreach ($updates as $update) {
            $text = $update['message']['text'] ?? '';
            $chatId = $update['message']['chat']['id'] ?? null;

            if ($chatId && preg_match('/^\/start\s+(\d+)/', $text, $m)) {
                $clientId = (int) $m[1];
                $stmt = $db->prepare('UPDATE clients SET telegram_chat_id = :chat WHERE id = :id');
                $stmt->execute(['chat' => (string) $chatId, 'id' => $clientId]);
                if ($stmt->rowCount() > 0) {
                    $linked++;
                    TelegramNotifier::sendMessage(
                        TelegramNotifier::CLIENT,
                        (string) $chatId,
                        I18n::tIn(ReminderService::languageOf($clientId), 'tg.client.linked')
                    );
                }
            }
        }

        return $linked;
    }
}
