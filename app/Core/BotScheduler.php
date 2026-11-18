<?php

namespace App\Core;

/**
 * Периодические задачи ботов — их выполняет фоновый процесс scripts/bot_worker.php (этап 4.3).
 * Каждая задача сама помнит, когда выполнялась (app_settings), поэтому перезапуск процесса не
 * приводит к повторной рассылке, а у самих рассылок свои ограничения «не чаще раза в сутки».
 */
final class BotScheduler
{
    /** Задача => как часто, в секундах. */
    private const JOBS = [
        'overdue_reminders' => 600,
    ];

    /** @return array<string,int> что выполнено в этот раз: задача => результат (сколько отправлено) */
    public static function tick(): array
    {
        $done = [];
        foreach (self::JOBS as $job => $every) {
            $key = 'bot_job_' . $job . '_at';
            if (time() - (int) Settings::get($key, '0') < $every) {
                continue;
            }
            Settings::set($key, (string) time());
            try {
                $done[$job] = self::run($job);
            } catch (\Throwable $e) {
                AppLog::write("Bot job {$job} failed: " . $e->getMessage());
                $done[$job] = -1;
            }
        }
        return $done;
    }

    private static function run(string $job): int
    {
        $n = 0;
        foreach (self::branchIds() as $branchId) {
            switch ($job) {
                case 'overdue_reminders':
                    if (TelegramNotifier::isConfigured(TelegramNotifier::CLIENT)) {
                        $n += ReminderService::sendDueReminders($branchId);
                    }
                    if (TelegramNotifier::isConfigured(TelegramNotifier::STAFF)) {
                        $n += AdminBotService::notifyLongOverdue($branchId);
                    }
                    break;
            }
        }
        return $n;
    }

    /** @return int[] */
    private static function branchIds(): array
    {
        return array_map('intval', Database::connection()->query('SELECT id FROM branches ORDER BY id')->fetchAll(\PDO::FETCH_COLUMN));
    }
}
