#!/usr/bin/env bash
# GET /items — чтение через PDA::filter: WHERE ILIKE + ORDER BY + LIMIT (10 000 строк в bench.items)
#-- [ CONFIG ] ---------------------------------------------------------------------------------------------------------
source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
export ContentType="application/json"
export TOKEN="${BENCH_TOKEN:-bench-token}"
#-- [ PARAMS ] ---------------------------------------------------------------------------------------------------------
export URL="$BASE_URL/items?limit=20&title=item%205"
#-- [ Benchmark ] ------------------------------------------------------------------------------------------------------
require_server "$BASE_URL/"
printf 'GET Request(%s) to %s \n\n' "$ContentType" "$URL"
ab_run items GET "$URL" - "Xhr-Version: 1" "X-Token: $TOKEN"
