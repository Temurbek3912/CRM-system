#!/usr/bin/env bash
# Дымовой тест на живой программе (Docker-среда, демо-данные):
#   bash tests/smoke.sh [адрес]      по умолчанию http://localhost:8080
# Входит под демо-владельцем, открывает все страницы, проводит продажу в долг, платёж и возврат
# через настоящие формы (с CSRF-токеном) и проверяет, что в логе PHP нет предупреждений.
set -u
BASE="${1:-http://localhost:8080}"
USER_LOGIN="${QARZ_SMOKE_USER:-nishonova}"
USER_PASS="${QARZ_SMOKE_PASS:-543210}"
JAR="$(mktemp)"
FAIL=0
trap 'rm -f "$JAR"' EXIT

ok()   { echo "  [OK]  $*"; }
bad()  { echo "  [FAIL] $*"; FAIL=1; }
csrf() { curl -s -b "$JAR" -c "$JAR" "$BASE$1" | grep -o 'name="_csrf" value="[^"]*"' | head -1 | sed 's/.*value="//;s/"$//'; }

echo "== Вход"
TOKEN="$(csrf /login)"
code=$(curl -s -o /dev/null -w '%{http_code} %{redirect_url}' -b "$JAR" -c "$JAR" \
  --data-urlencode "_csrf=$TOKEN" --data-urlencode "username=$USER_LOGIN" --data-urlencode "password=$USER_PASS" "$BASE/login")
case "$code" in *dashboard*) ok "вход: $code";; *) bad "вход: $code";; esac

echo "== Страницы"
for p in /dashboard /dashboard/overview "/dashboard/chart-data?period=month" /clients /clients/1 /clients/create /clients/1/edit \
         /products /products/create /products/1/edit /products/1/receive /products/1/barcode "/products/search?q=a" \
         /categories /sales /sales/create /sales/1/receipt /sales/1/return /returns /debts "/debts?status=overdue" \
         "/debts?status=paid" /reports "/reports/export.csv" /settings "/clients/search?q=a"; do
  body="$(curl -s -b "$JAR" -c "$JAR" -w '\n%{http_code}' "$BASE$p")"
  code="${body##*$'\n'}"
  if [ "$code" != "200" ]; then bad "$p → $code"; continue; fi
  if grep -qiE '(Fatal error|Warning:|Notice:|Deprecated:|Uncaught)' <<<"$body"; then bad "$p → PHP-ошибка в ответе"; else ok "$p"; fi
done

echo "== Продажа в долг (клиент 1, товар 1, 1 шт.)"
TOKEN="$(csrf /sales/create)"
PRICE="$(curl -s -b "$JAR" "$BASE/products/search?q=" | grep -o '"id":1,[^}]*' | grep -o '"sale_price":"[0-9.]*"' | head -1 | grep -o '[0-9.]*')"
[ -z "$PRICE" ] && PRICE=100000
loc=$(curl -s -o /dev/null -w '%{redirect_url}' -b "$JAR" -c "$JAR" \
  --data-urlencode "_csrf=$TOKEN" --data-urlencode "client_id=1" --data-urlencode "months=3" --data-urlencode "down_payment=0" \
  --data-urlencode "cart_json=[{\"product_id\":1,\"quantity\":1,\"unit_price\":\"$PRICE\",\"payment_method\":\"installment\"}]" "$BASE/sales")
SALE_ID="$(grep -o 'sales/[0-9]*' <<<"$loc" | grep -o '[0-9]*')"
if [ -n "$SALE_ID" ]; then ok "продажа №$SALE_ID на $PRICE"; else bad "продажа не создана (ответ: $loc)"; fi

if [ -n "$SALE_ID" ]; then
  PLAN_ID="$(docker compose exec -T db mariadb -uqarz -pqarz qarz_pro -N -e "SELECT id FROM installment_plans WHERE sale_id=$SALE_ID" 2>/dev/null | tr -d '\r')"
  echo "== Платёж 10 000 по плану №$PLAN_ID"
  TOKEN="$(csrf /debts)"
  loc=$(curl -s -o /dev/null -w '%{redirect_url}' -b "$JAR" -c "$JAR" \
    --data-urlencode "_csrf=$TOKEN" --data-urlencode "amount=10 000" --data-urlencode "payment_method=cash" --data-urlencode "redirect=/debts" "$BASE/debts/$PLAN_ID/pay")
  case "$loc" in *paid_plan=$PLAN_ID*) ok "платёж принят";; *) bad "платёж: $loc";; esac
  paid="$(docker compose exec -T db mariadb -uqarz -pqarz qarz_pro -N -e "SELECT COALESCE(SUM(amount),0) FROM installment_payments WHERE plan_id=$PLAN_ID" 2>/dev/null | tr -d '\r')"
  [ "${paid%.*}" = "10000" ] && ok "в базе платёж 10000" || bad "в базе платежей: $paid"

  echo "== Возврат товара"
  ITEM_ID="$(docker compose exec -T db mariadb -uqarz -pqarz qarz_pro -N -e "SELECT id FROM sale_items WHERE sale_id=$SALE_ID" 2>/dev/null | tr -d '\r')"
  TOKEN="$(csrf "/sales/$SALE_ID/return")"
  loc=$(curl -s -o /dev/null -w '%{redirect_url}' -b "$JAR" -c "$JAR" \
    --data-urlencode "_csrf=$TOKEN" --data-urlencode "sale_item_id=$ITEM_ID" --data-urlencode "quantity=1" --data-urlencode "reason=smoke" "$BASE/sales/$SALE_ID/return")
  case "$loc" in *receipt*) ok "возврат оформлен";; *) bad "возврат: $loc";; esac
  status="$(docker compose exec -T db mariadb -uqarz -pqarz qarz_pro -N -e "SELECT status FROM installment_plans WHERE id=$PLAN_ID" 2>/dev/null | tr -d '\r')"
  # Вернули всё, что было «в долг» → план «cancelled»; уже уплаченные 10 000 выдаются клиенту из кассы.
  [ "$status" = "cancelled" ] && ok "план закрыт после возврата (cancelled)" || bad "статус плана после возврата: $status"
  sql() { docker compose exec -T db mariadb -uqarz -pqarz qarz_pro -N -e "$1" 2>/dev/null | tr -d '\r'; }
  refund="$(sql "SELECT CONCAT(FLOOR(r.refund_amount), ' ', r.refund_method) FROM returns r WHERE r.sale_item_id=$ITEM_ID")"
  [ "$refund" = "10000 cash" ] && ok "переплата 10 000 выдана клиенту наличными (returns)" || bad "returns.refund: $refund"
  moved="$(sql "SELECT FLOOR(SUM(amount)) FROM cash_movements WHERE sale_id=$SALE_ID")"
  [ "$moved" = "0" ] && ok "журнал денег по чеку: +10 000 платёж − 10 000 выдача = 0" || bad "журнал денег по чеку: $moved"
  total="$(sql "SELECT FLOOR(total_amount) FROM sales WHERE id=$SALE_ID")"
  [ "$total" = "${PRICE%.*}" ] && ok "исходная продажа не переписана ($total)" || bad "sales.total_amount после возврата: $total (ожидалось ${PRICE%.*})"
  rows="$(sql "SELECT COUNT(*) FROM installment_schedule WHERE plan_id=$PLAN_ID")"
  [ "$rows" = "3" ] && ok "у плана был график из 3 платежей" || bad "строк графика: $rows"
fi

echo "== Лог PHP"
if docker compose logs app 2>&1 | grep -qiE 'PHP (Warning|Notice|Deprecated|Fatal)'; then
  bad "в логе есть предупреждения PHP:"; docker compose logs app 2>&1 | grep -iE 'PHP (Warning|Notice|Deprecated|Fatal)' | sort | uniq -c | head -20
else ok "предупреждений нет"; fi

echo
[ $FAIL -eq 0 ] && echo "ИТОГ: всё прошло" || echo "ИТОГ: есть проблемы"
exit $FAIL
