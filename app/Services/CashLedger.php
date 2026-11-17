<?php

declare(strict_types=1);

namespace App\Services;

use PDO;

/**
 * Журнал денег (таблица cash_movements): каждое поступление в кассу и каждая выдача из неё.
 * Сумма со знаком: поступление > 0, выдача < 0. Касса одна на филиал (решение владельца, 17.11.2026),
 * поэтому отдельного поля «касса» нет — разрез по филиалу и способу оплаты (нал / карта).
 *
 * Записи только добавляются: ошибку исправляют встречной записью (kind = 'adjustment'), а не правкой старой.
 */
final class CashLedger
{
    public const KINDS = ['sale', 'down_payment', 'payment', 'refund', 'adjustment'];

    public function __construct(private PDO $db)
    {
    }

    /**
     * @param array{sale_id?:int|null,plan_id?:int|null,payment_id?:int|null,return_id?:int|null,user_id?:int|null,note?:string,occurred_at?:string} $refs
     */
    public function record(int $branchId, string $kind, string $method, float $amount, array $refs = []): int
    {
        if (!in_array($kind, self::KINDS, true)) {
            throw new \InvalidArgumentException("Unknown cash movement kind: {$kind}");
        }
        $method = $method === 'card' ? 'card' : 'cash';
        $stmt = $this->db->prepare(
            'INSERT INTO cash_movements (branch_id, occurred_at, kind, method, amount, sale_id, plan_id, payment_id, return_id, user_id, note)
             VALUES (:b, COALESCE(:at, NOW()), :kind, :method, :amount, :sale, :plan, :payment, :ret, :user, :note)'
        );
        $stmt->execute([
            'b'       => $branchId,
            'at'      => $refs['occurred_at'] ?? null,
            'kind'    => $kind,
            'method'  => $method,
            'amount'  => Amount::round($amount),
            'sale'    => $refs['sale_id'] ?? null,
            'plan'    => $refs['plan_id'] ?? null,
            'payment' => $refs['payment_id'] ?? null,
            'ret'     => $refs['return_id'] ?? null,
            'user'    => $refs['user_id'] ?? null,
            'note'    => mb_substr((string) ($refs['note'] ?? ''), 0, 255),
        ]);
        return (int) $this->db->lastInsertId();
    }
}
