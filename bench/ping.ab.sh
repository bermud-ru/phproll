#!/usr/bin/env bash
# GET /ping — накладные расходы самого фреймворка: разбор запроса, роутинг, model(), JSON-ответ (без БД и ACL)
#-- [ CONFIG ] ---------------------------------------------------------------------------------------------------------
source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
export ContentType="application/json"
export URL="$BASE_URL/ping"
#-- [ Benchmark ] ------------------------------------------------------------------------------------------------------
require_server "$BASE_URL/"
printf 'GET Request(%s) to %s \n\n' "$ContentType" "$URL"
ab_run ping GET "$URL" - "Xhr-Version: 1"
