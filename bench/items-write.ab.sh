#!/usr/bin/env bash
# POST /items — запись: транзакция + INSERT ... RETURNING через PDA::insert
#-- [ CONFIG ] ---------------------------------------------------------------------------------------------------------
source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
export ContentType="application/json"
export URL="$BASE_URL/items"
export TOKEN="${BENCH_TOKEN:-bench-token}"
#-- [ Benchmark ] ------------------------------------------------------------------------------------------------------
require_server "$BASE_URL/"
printf 'POST Request(%s) to %s \n\n' "$ContentType" "$URL"
ab_run items-write POST "$URL" '{"title":"load test item","qty":7}' "Xhr-Version: 1" "X-Token: $TOKEN"
