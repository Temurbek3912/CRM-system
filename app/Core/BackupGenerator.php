<?php

namespace App\Core;

/**
 * Генерирует полный дамп данных (без структуры — она в database/schema.sql
 * и не меняется при обычной работе). Общий код для ручного скачивания
 * («Настройки» → «Скачать резервную копию») и для автоматической
 * облачной копии (см. CloudBackup).
 */
class BackupGenerator
{
    private const TABLES = [
        'branches', 'users', 'categories', 'clients', 'products',
        'sales', 'sale_items', 'installment_plans', 'installment_payments',
        'returns', 'activity_log', 'notifications_log', 'app_settings',
    ];

    public static function generate(): string
    {
        $db = Database::connection();
        $out = [];

        $out[] = I18n::t('backup.sql_header', ['date' => date('Y-m-d H:i')]);
        $out[] = I18n::t('backup.sql_structure');
        $out[] = 'SET FOREIGN_KEY_CHECKS = 0;';
        $out[] = '';

        foreach (self::TABLES as $table) {
            $stmt = $db->query("SELECT * FROM `{$table}`");
            $rows = $stmt->fetchAll();
            if (!$rows) {
                continue;
            }

            $out[] = I18n::t('backup.sql_table', ['table' => $table]);
            $columns = array_keys($rows[0]);
            $columnList = implode(', ', array_map(fn($c) => "`{$c}`", $columns));

            foreach ($rows as $row) {
                $values = array_map(function ($v) use ($db) {
                    return $v === null ? 'NULL' : $db->quote((string) $v);
                }, $row);
                $out[] = "INSERT INTO `{$table}` ({$columnList}) VALUES (" . implode(', ', $values) . ');';
            }
            $out[] = '';
        }

        $out[] = 'SET FOREIGN_KEY_CHECKS = 1;';

        return implode("\n", $out);
    }
}
