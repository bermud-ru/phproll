#!/usr/bin/env bash
# GET /secure — проверка прав: groups -> ACL::in() (роль берётся из заголовка X-Token, без обращения к БД)
#-- [ CONFIG ] ---------------------------------------------------------------------------------------------------------
source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
export ContentType="application/json"
export URL="$BASE_URL/secure"
export TOKEN="${BENCH_TOKEN:-bench-token}"
#-- [ Benchmark ] ------------------------------------------------------------------------------------------------------
require_server "$BASE_URL/"
printf 'GET Request(%s) to %s \n\n' "$ContentType" "$URL"
ab_run secure GET "$URL" - "Xhr-Version: 1" "X-Token: $TOKEN"
