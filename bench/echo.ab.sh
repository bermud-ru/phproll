#!/usr/bin/env bash
# POST /echo — разбор JSON-тела + валидация/приведение трёх параметров (Parameter, Jsonb)
#-- [ CONFIG ] ---------------------------------------------------------------------------------------------------------
source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
export ContentType="application/json"
export URL="$BASE_URL/echo"
#-- [ PARAMS ] ---------------------------------------------------------------------------------------------------------
# ab отправляет один и тот же файл во всех запросах; для уникальных значений используйте items.pg.sh (pgbench)
export QTY=$(head /dev/urandom | tr -dc 0-9 | head -c 4)
BODY="{\"name\":\"Иван Петров\",\"qty\":${QTY:-1234},\"email\":\"user@example.com\"}"
#-- [ Benchmark ] ------------------------------------------------------------------------------------------------------
require_server "$BASE_URL/"
printf 'POST Request(%s) to %s \n\n' "$ContentType" "$URL"
ab_run echo POST "$URL" "$BODY" "Xhr-Version: 1"
