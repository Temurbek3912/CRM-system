#!/usr/bin/env bash
# Тест мастера первого запуска на ЧИСТОЙ базе (без демо-данных):
#   docker compose down -v && QARZ_SEED_DEMO=0 docker compose up -d && bash tests/setup_wizard.sh
# Пароль владельца генерируется случайно и нигде не печатается.
set -u
BASE="${1:-http://localhost:8080}"
JAR="$(mktemp)"; JAR2="$(mktemp)"
trap 'rm -f "$JAR" "$JAR2"' EXIT
FAIL=0
ok()  { echo "  [OK]  $*"; }
bad() { echo "  [FAIL] $*"; FAIL=1; }
csrf() { curl -s -b "$1" -c "$1" "$BASE$2" | grep -o 'name="_csrf" value="[^"]*"' | head -1 | sed 's/.*value="//;s/"$//'; }
PASS="$(head -c 18 /dev/urandom | base64 | tr -dc 'a-zA-Z0-9' | head -c 16)"

loc=$(curl -s -o /dev/null -w '%{redirect_url}' -c "$JAR" "$BASE/login")
[[ "$loc" == */setup ]] && ok "пустая база: /login ведёт на /setup" || bad "/login → $loc"

T="$(csrf "$JAR" /setup)"
loc=$(curl -s -o /dev/null -w '%{redirect_url}' -b "$JAR" -c "$JAR" --data-urlencode "_csrf=$T" \
  --data-urlencode "full_name=Test Owner" --data-urlencode "username=owner.test" \
  --data-urlencode "password=$PASS" --data-urlencode "password_confirm=${PASS}x" "$BASE/setup")
body="$(curl -s -b "$JAR" -c "$JAR" "$BASE/setup")"
[[ "$loc" == */setup ]] && grep -q 'role="alert"' <<<"$body" && grep -q 'owner.test' <<<"$body" \
  && ok "разные пароли: ошибка, введённый логин сохранён" || bad "разные пароли: $loc"

T="$(csrf "$JAR" /setup)"
loc=$(curl -s -o /dev/null -w '%{redirect_url}' -b "$JAR" -c "$JAR" --data-urlencode "_csrf=$T" \
  --data-urlencode "full_name=Test" --data-urlencode "username=owner.test" \
  --data-urlencode "password=short" --data-urlencode "password_confirm=short" "$BASE/setup")
[[ "$loc" == */setup ]] && ok "короткий пароль отклонён" || bad "короткий пароль: $loc"

T="$(csrf "$JAR" /setup)"
loc=$(curl -s -o /dev/null -w '%{redirect_url}' -b "$JAR" -c "$JAR" --data-urlencode "_csrf=$T" \
  --data-urlencode "full_name=Test Owner" --data-urlencode "username=owner.test" \
  --data-urlencode "password=$PASS" --data-urlencode "password_confirm=$PASS" "$BASE/setup")
[[ "$loc" == */dashboard ]] && ok "владелец создан, сразу вход" || bad "создание: $loc"
code=$(curl -s -o /dev/null -w '%{http_code}' -b "$JAR" "$BASE/settings")
[ "$code" = "200" ] && ok "владелец открывает настройки (роль owner)" || bad "/settings → $code"

loc=$(curl -s -o /dev/null -w '%{redirect_url}' -c "$JAR2" "$BASE/setup")
[[ "$loc" == */login ]] && ok "после создания /setup закрыт" || bad "повторный /setup → $loc"
T="$(csrf "$JAR2" /login)"
loc=$(curl -s -o /dev/null -w '%{redirect_url}' -b "$JAR2" -c "$JAR2" --data-urlencode "_csrf=$T" \
  --data-urlencode "full_name=Intruder" --data-urlencode "username=hacker" \
  --data-urlencode "password=$PASS" --data-urlencode "password_confirm=$PASS" "$BASE/setup")
[[ "$loc" == */login ]] && ok "POST /setup при существующем владельце ничего не создаёт" || bad "повторный POST /setup → $loc"
T="$(csrf "$JAR2" /login)"
loc=$(curl -s -o /dev/null -w '%{redirect_url}' -b "$JAR2" -c "$JAR2" --data-urlencode "_csrf=$T" \
  --data-urlencode "username=owner.test" --data-urlencode "password=$PASS" "$BASE/login")
[[ "$loc" == */dashboard ]] && ok "обычный вход новым паролем" || bad "вход: $loc"
n=$(docker compose exec -T db mariadb -uqarz -pqarz qarz_pro -N -e "SELECT COUNT(*) FROM users" 2>/dev/null | tr -d '\r')
[ "$n" = "1" ] && ok "в базе ровно один сотрудник" || bad "сотрудников в базе: $n"

echo; [ $FAIL -eq 0 ] && echo "ИТОГ: всё прошло" || echo "ИТОГ: есть проблемы"; exit $FAIL
