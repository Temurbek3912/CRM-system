<?php

namespace App\Core;

/**
 * Планы рассрочки сами "не знают", что срок прошёл — кто-то должен это
 * проверить. Обычно для этого настраивают задачу cron на сервере, но
 * программа работает локально на одном компьютере магазина, и настраивать
 * планировщик задач ради этого — лишняя сложность для владельца.
 *
 * Вместо этого статус пересчитывается сам при каждом заходе на дашборд —
 * ничего вручную запускать не нужно, всё происходит незаметно и автоматически.
 */
class DebtMaintenance
{
    public static function refreshOverdueStatuses(): void
    {
        $db = Database::connection();

        $db->exec(
            "UPDATE installment_plans ip
             LEFT JOIN (
                 SELECT plan_id, SUM(amount) AS total_paid FROM installment_payments GROUP BY plan_id
             ) paid ON paid.plan_id = ip.id
             SET ip.status = 'overdue'
             WHERE ip.status = 'active'
               AND DATE_ADD(ip.start_date, INTERVAL ip.months MONTH) < CURDATE()
               AND (ip.total_amount - ip.down_payment - COALESCE(paid.total_paid,0)) > 0"
        );
    }
}
