#!/usr/bin/env python3
"""
SQL-сценарии денежной логики возвратов — без PHP и без MySQL (достаточно Python и встроенного SQLite).

Запуск из корня проекта:   python3 tests/sql_scenarios.py [путь к ReturnController.php]

Что проверяется. Настоящие SQL-строки вытаскиваются регулярным выражением ПРЯМО из app/Controllers/ReturnController.php
(а не переписываются руками) и выполняются на SQLite с таблицами плана и платежей. Поэтому тест ломается, если в PHP
SQL изменили или убрали. Сам PHP-поток (условие «позиция была в долг», порядок двух UPDATE) воспроизведён в функции
process_return() — это копия логики, а не запуск контроллера; она короткая и помечена тем же номером строки.

Совместимость SQLite ↔ MySQL: единственная разница в проверяемых строках — GREATEST(a, b) в SQLite называется MAX(a, b);
тест подменяет её при чтении. Остальное (CASE, COALESCE, коррелированный подзапрос, IN) одинаково.

Суммы в схеме — DECIMAL (в MySQL точные), в SQLite — REAL; поэтому граничные сценарии 0,01 — на малых числах.
Чего тест НЕ покрывает: многотабличный UPDATE … JOIN в DebtMaintenance (синтаксис MySQL), блокировки FOR UPDATE и
параллельные запросы, всё, что в PHP-коде кроме двух SQL (нужны PHP и тестовая MySQL — см. docs/HANDOFF.md).
"""
import pathlib
import re
import sqlite3
import sys

SRC = pathlib.Path(sys.argv[1] if len(sys.argv) > 1 else 'app/Controllers/ReturnController.php')


def extract_sql() -> tuple[str, str]:
    """Возвращает (SQL уменьшения суммы плана, SQL закрытия плана) из исходника контроллера."""
    text = SRC.read_text(encoding='utf-8')
    m1 = re.search(r"'(UPDATE installment_plans SET total_amount = GREATEST\(total_amount - :v, 0\) WHERE sale_id = :id)'", text)
    m2 = re.search(r'prepare\(\s*"(UPDATE installment_plans\s+SET status = CASE.*?)"\s*\)', text, re.S)
    if not m1:
        sys.exit('НЕ НАЙДЕН SQL уменьшения суммы плана в ' + str(SRC))
    if not m2:
        sys.exit('НЕ НАЙДЕН SQL закрытия плана после возврата в ' + str(SRC))
    return m1.group(1).replace('GREATEST(', 'MAX('), m2.group(1)


REDUCE_SQL, CLOSE_SQL = extract_sql()


def new_db() -> sqlite3.Connection:
    db = sqlite3.connect(':memory:')
    db.executescript("""
        CREATE TABLE installment_plans (id INTEGER PRIMARY KEY, sale_id INTEGER, total_amount REAL, down_payment REAL,
                                        status TEXT CHECK (status IN ('active','paid','overdue','cancelled')));
        CREATE TABLE installment_payments (id INTEGER PRIMARY KEY, plan_id INTEGER, amount REAL);
    """)
    return db


def add_plan(db, sale_id, total, down=0.0, paid=(), status='active'):
    cur = db.execute('INSERT INTO installment_plans (sale_id, total_amount, down_payment, status) VALUES (?,?,?,?)', (sale_id, total, down, status))
    for a in paid:
        db.execute('INSERT INTO installment_payments (plan_id, amount) VALUES (?,?)', (cur.lastrowid, a))
    return cur.lastrowid


def process_return(db, sale_id, item_payment_method, value):
    """Копия потока ReturnController::store() для денежной части плана (см. docstring)."""
    if item_payment_method == 'installment':
        db.execute(REDUCE_SQL, {'v': value, 'id': sale_id})
        db.execute(CLOSE_SQL, {'id': sale_id})


def state(db, plan_id):
    total, status = db.execute('SELECT total_amount, status FROM installment_plans WHERE id = ?', (plan_id,)).fetchone()
    return total, status


FAILED = 0
PASSED = 0


def case(name, got, expected):
    global FAILED, PASSED
    if got == expected:
        PASSED += 1
        print(f'  ✓ {name}')
    else:
        FAILED += 1
        print(f'  ✗ {name}\n      ожидалось: {expected}\n      получено:  {got}')


def run():
    print(f'SQL из: {SRC}\n')

    db = new_db(); p = add_plan(db, 1, 1_000_000)
    process_return(db, 1, 'installment', 1_000_000)
    case('полный возврат единственной позиции «в долг», платежей нет → сумма 0, план «отменён»', state(db, p), (0, 'cancelled'))

    db = new_db(); p = add_plan(db, 1, 1_000_000, down=300_000, paid=[200_000])
    process_return(db, 1, 'installment', 300_000)
    case('частичный возврат, остаток ещё есть (700 − 300 − 200 = 200) → план остаётся «активным»', state(db, p), (700_000, 'active'))

    db = new_db(); p = add_plan(db, 1, 1_000_000, down=300_000, paid=[500_000])
    process_return(db, 1, 'installment', 600_000)
    case('клиент заплатил больше нового долга (400 − 300 − 500 < 0) → план «оплачен»', state(db, p), (400_000, 'paid'))

    db = new_db(); p = add_plan(db, 1, 1_000_000, down=300_000, paid=[500_000], status='overdue')
    process_return(db, 1, 'installment', 600_000)
    case('просроченный план тоже закрывается, когда остаток исчез', state(db, p), (400_000, 'paid'))

    db = new_db(); p = add_plan(db, 1, 1_000_000, down=300_000, paid=[500_000], status='overdue')
    process_return(db, 1, 'installment', 100_000)
    case('просроченный план с остатком (900 − 300 − 500 = 100) остаётся «просроченным»', state(db, p), (900_000, 'overdue'))

    db = new_db(); p = add_plan(db, 1, 500_000, status='paid')
    process_return(db, 1, 'installment', 200_000)
    case('уже «оплаченный» план статус не меняет', state(db, p), (300_000, 'paid'))

    db = new_db(); p = add_plan(db, 1, 0, status='cancelled')
    process_return(db, 1, 'installment', 0)
    case('уже «отменённый» план остаётся «отменённым»', state(db, p), (0, 'cancelled'))

    # Граница 0,01 — на малых суммах: у SQLite REAL погрешность (1e6 − 999999.99 = 0.0100000000093), у MySQL DECIMAL её нет.
    db = new_db(); p = add_plan(db, 1, 10.0, down=0, paid=[9.99])
    process_return(db, 1, 'installment', 0.0)
    case('граница: остаток 0,01 → закрывается как «оплачен»', state(db, p)[1], 'paid')

    db = new_db(); p = add_plan(db, 1, 10.0, down=0, paid=[9.98])
    process_return(db, 1, 'installment', 0.0)
    case('граница: остаток 0,02 → остаётся «активным»', state(db, p)[1], 'active')

    db = new_db(); p = add_plan(db, 1, 1_000_000, down=300_000)
    process_return(db, 1, 'cash', 500_000)
    case('возврат НАЛИЧНОЙ позиции смешанного чека план не трогает', state(db, p), (1_000_000, 'active'))

    db = new_db(); a = add_plan(db, 1, 1_000_000); b = add_plan(db, 2, 1_000_000)
    process_return(db, 1, 'installment', 1_000_000)
    case('возврат по чеку 1 не трогает план чека 2', (state(db, a), state(db, b)), ((0, 'cancelled'), (1_000_000, 'active')))

    # Чужой план сам подходит под условие закрытия (остаток 0, статус «активен» — как у «застрявших» планов старых версий):
    # без фильтра по чеку несвязанный возврат закрыл бы и его. Сценарий выше (чужой план с долгом) этого не доказывает.
    db = new_db(); a = add_plan(db, 1, 1_000_000); b = add_plan(db, 2, 500_000, down=500_000)
    process_return(db, 1, 'installment', 1_000_000)
    case('несвязанный возврат не закрывает чужой план, даже если у того остаток 0', (state(db, a), state(db, b)), ((0, 'cancelled'), (500_000, 'active')))

    db = new_db(); p = add_plan(db, 1, 3_000_000)
    process_return(db, 1, 'installment', 1_000_000)
    first = state(db, p)
    process_return(db, 1, 'installment', 2_000_000)
    case('смешанный план из двух позиций: после первого возврата активен (2 000 000), после второго — «отменён»',
         (first, state(db, p)), ((2_000_000, 'active'), (0, 'cancelled')))

    db = new_db(); p = add_plan(db, 1, 400_000)
    process_return(db, 1, 'installment', 1_000_000)
    case('возврат на сумму больше плана: сумма не уходит в минус (0), план «отменён»', state(db, p), (0, 'cancelled'))

    db = new_db(); p = add_plan(db, 1, 1_000_000, down=1_000_000)
    process_return(db, 1, 'installment', 1)
    case('взнос покрыл весь план (остаток 0) и товар частично вернули → «оплачен» (сумма 999 999)', state(db, p), (999_999, 'paid'))

    print(f'\nПройдено: {PASSED}, упало: {FAILED}')
    return 0 if FAILED == 0 else 1


if __name__ == '__main__':
    sys.exit(run())
