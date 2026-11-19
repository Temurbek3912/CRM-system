# ShopBase

Программа учёта для магазина с продажами в рассрочку: клиенты, товары и штрихкоды, касса со сменами и Z-отчётом,
долги и графики платежей, договор, отчёты по прибыли, Telegram-боты для клиентов и сотрудников, печать на ленте 58/80 мм
и A4. Работает локально, на одном компьютере магазина, интернет нужен только ботам и облачной копии.

**Своё название и логотип у каждого магазина:** мастер первого запуска спрашивает название, логотип, валюта и часовой
пояс задаются в «Настройки → Магазин». Они показываются в окне программы, на чеке, договоре, графике, Z-отчёте и в
сообщениях ботов. (До этапа 6 программа называлась Qarz Pro; во внутренних именах — база `qarz_db`, переменные `QARZ_*` —
это название осталось.)

- **Установка на компьютер магазина** (один файл `ShopBase-Setup-<версия>.exe`, значок → клик → работает):
  `docs/INSTALLER.md`
- Ручная установка (XAMPP/MySQL) и доступ из сети: `docs/SETUP.md`
- Ход работ, решения и оценки: `docs/AUDIT_PLAN.md`; ручные проверки: `docs/TESTING_CHECKLIST.md`
- Если работа продолжается в новом чате с Claude: сначала `docs/START_HERE.md`, затем (при необходимости) `docs/HANDOFF.md`

Пароля по умолчанию нет: при первом открытии программа сама попросит создать владельца (мастер «Первый запуск»:
название магазина, имя, логин, пароль от 8 символов).

## Разработка

`docker compose up -d --build` → http://localhost:8080 (PHP 8.3 + MariaDB 10.11, с демо-данными).
Демо-данные (`database/seed_demo.sql`, необязательно) — магазин одежды «Made in Moda» с логотипом: демо-владелец
`nishonova` / `543210` и ещё два сотрудника — `dilnoza` и `sardor`, пароль `demo1234` у обоих, товары, клиенты и
история продаж, чтобы сразу посмотреть программу в деле.

Проверки:

```
docker compose exec -T app php scripts/migrate.php
docker compose exec -T app php tests/finance_test.php      # деньги на живой MariaDB
docker compose exec -T app php tests/security_test.php     # права, бэкап, white-label, загрузка логотипа
docker compose exec -T app php tests/migrator_test.php
docker compose exec -T app php tests/run.php
bash tests/smoke.sh                                        # все страницы и формы через HTTP
cd tests/e2e && npm install && node browser_test.mjs       # браузер (установленный Edge): JavaScript и экраны
```

Установщик: `installer\make_installer.cmd` (скачает PHP, MariaDB, Visual C++ и Inno Setup и соберёт
`installer\output\ShopBase-Setup-<версия>.exe`), подробно — `docs/INSTALLER.md` §2 и §9.
