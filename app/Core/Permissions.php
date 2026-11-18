<?php

namespace App\Core;

/**
 * Матрица прав: кто из сотрудников что может. Одно место вместо разбросанных по контроллерам списков ролей —
 * и сервер (Auth::requirePermission), и шаблоны (что показывать в меню) спрашивают отсюда.
 *
 *   право                 владелец  менеджер  кассир
 *   sales.change_price       ✓         ✓        —     продажа не по цене из карточки (решение владельца)
 *   returns.manage           ✓         ✓        —     возвраты и их история
 *   categories.manage        ✓         ✓        —     справочник категорий
 *   products.manage          ✓         ✓        —     создание/правка/приход товара
 *   reports.view             ✓         ✓        —     «Доходы» и «Отчёты»
 *   clients.delete           ✓         ✓        —
 *   sales.exceed_limit       ✓         ✓        —     продажа в долг сверх лимита клиента (пишется в журнал)
 *   clients.credit_limit     ✓         ✓        —     задать клиенту лимит долга
 *   debts.mass_remind        ✓         ✓        —     массовое напоминание должникам в Telegram
 *   clients.broadcast        ✓         ✓        —     рассылка «новое поступление» / «акция»
 *   cash.pay_out             ✓         ✓        —     выдача из кассы (расход, инкассация, переплата)
 *   cash.history             ✓         ✓        —     история смен и чужие Z-отчёты
 *   clients.telegram_reset   ✓         —        —     перевыпустить ссылку клиента на бот (старый QR перестаёт работать)
 *   activity.view            ✓         —        —     журнал действий (решение владельца)
 *   staff.manage             ✓         —        —     сотрудники и их пароли
 *   settings.manage          ✓         —        —     Telegram, облачная папка
 *   backup.download          ✓         —        —
 *   backup.restore           ✓         —        —     восстановление из файла (с паролем и страховочной копией)
 *
 * Продажа, клиенты, приём платежей, поиск, открыть/закрыть смену, внести в кассу — всем вошедшим.
 */
final class Permissions
{
    private const MATRIX = [
        'sales.change_price' => ['owner', 'manager'],
        'returns.manage'     => ['owner', 'manager'],
        'categories.manage'  => ['owner', 'manager'],
        'products.manage'    => ['owner', 'manager'],
        'reports.view'       => ['owner', 'manager'],
        'clients.delete'     => ['owner', 'manager'],
        'cash.pay_out'       => ['owner', 'manager'],
        'debts.mass_remind'  => ['owner', 'manager'],
        'clients.broadcast'  => ['owner', 'manager'],
        'sales.exceed_limit' => ['owner', 'manager'],
        'clients.credit_limit' => ['owner', 'manager'],
        'cash.history'       => ['owner', 'manager'],
        'activity.view'      => ['owner'],
        'clients.telegram_reset' => ['owner'],
        'staff.manage'       => ['owner'],
        'settings.manage'    => ['owner'],
        'backup.download'    => ['owner'],
        'backup.restore'     => ['owner'],
    ];

    /** Неизвестное право — запрещено (опечатка в названии не должна открывать доступ). */
    public static function allows(?string $role, string $ability): bool
    {
        return $role !== null && in_array($role, self::MATRIX[$ability] ?? [], true);
    }

    /** @return string[] роли, которым дано право */
    public static function roles(string $ability): array
    {
        return self::MATRIX[$ability] ?? [];
    }

    /** @return array<string, string[]> вся матрица (для тестов) */
    public static function matrix(): array
    {
        return self::MATRIX;
    }
}
