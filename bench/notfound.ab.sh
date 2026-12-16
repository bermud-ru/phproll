#!/usr/bin/env bash
# GET /nope — путь отказа: неизвестная модель -> безопасный резолвер -> 404 (должен быть дешевле успешного запроса)
#-- [ CONFIG ] ---------------------------------------------------------------------------------------------------------
source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
export ContentType="application/json"
export URL="$BASE_URL/nope"
#-- [ Benchmark ] ------------------------------------------------------------------------------------------------------
require_server "$BASE_URL/"
printf 'GET Request(%s) to %s (ожидается 404 — столбец non2xx равен числу запросов) \n\n' "$ContentType" "$URL"
ab_run notfound GET "$URL" - "Xhr-Version: 1"
