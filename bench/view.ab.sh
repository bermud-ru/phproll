#!/usr/bin/env bash
# GET / — View: подбор шаблона (getPattern) и рендер phtml со 100 строками (HTML-страница, не REST)
#-- [ CONFIG ] ---------------------------------------------------------------------------------------------------------
source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
export ContentType="text/html"
export URL="$BASE_URL/"
#-- [ Benchmark ] ------------------------------------------------------------------------------------------------------
require_server "$BASE_URL/"
printf 'GET Request(%s) to %s \n\n' "$ContentType" "$URL"
ab_run view GET "$URL"
