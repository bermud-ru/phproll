#!/usr/bin/env bash
# lib.sh — общие функции нагрузочных сценариев (подключается через `source`).
# Сценарии *.ab.sh / *.pg.sh повторяют стиль исходных скриптов (CONFIG / PARAMS / Benchmark),
# но: адрес берётся из BASE_URL (по умолчанию локальный стенд, не боевой сервер), перед замером есть прогрев,
# результат ab разбирается в строку таблицы, а тело запроса — валидный JSON во временном файле.

BENCH_ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
: "${HOST:=127.0.0.1}" "${PORT:=8099}"
: "${BASE_URL:=http://$HOST:$PORT}"
: "${ConcurrentClients:=10}"      # ab -c
: "${NumberOfRequests:=2000}"     # ab -n (в исходных скриптах было 100 — для оценки процентилей мало)
: "${WARMUP:=100}"                # прогрев: opcache, соединение с БД, кэши
: "${OUT_DIR:=$BENCH_ROOT/results}"
mkdir -p "$OUT_DIR"
export SUMMARY_FILE="${SUMMARY_FILE:-$OUT_DIR/summary.tsv}"

require_tools() { for t in "$@"; do command -v "$t" >/dev/null 2>&1 || { echo "Нужна утилита: $t" >&2; exit 127; }; done; }

# require_server URL — сервер должен отвечать (любой HTTP-код)
require_server() {
    curl -s -o /dev/null --max-time 3 "$1" || { echo "Сервер $1 недоступен. Запустите: ${SERVER_HINT:-./server.sh start}" >&2; exit 2; }
}

# ab_run NAME METHOD URL [BODY|-] [HEADER ...]
#   Печатает одну строку сводки и дописывает её в $SUMMARY_FILE.
#   Столбцы: name rps mean_ms p50 p95 p99 max failed/non2xx
ab_run() {
    require_tools ab awk
    local name="$1${SCENARIO_SUFFIX:-}" method=$2 url=$3 body=${4:--}
    shift $(( $# < 4 ? $# : 4 ))
    local -a hdr=() opt=(-l -c "$ConcurrentClients")
    local h; for h in "$@"; do hdr+=(-H "$h"); done
    [ -n "${KEEPALIVE:-}" ] && opt+=(-k)
    local pf=""
    if [ "$method" = POST ] || [ "$method" = PUT ]; then
        pf=$(mktemp); printf '%s' "$body" > "$pf"
        opt+=(-T "${ContentType:-application/json}")
        if [ "$method" = POST ]; then opt+=(-p "$pf"); else opt+=(-u "$pf"); fi
    else
        opt+=(-H "Content-Type: ${ContentType:-application/json}")
    fi
    ab -q -n "$WARMUP" "${opt[@]}" "${hdr[@]}" "$url" >/dev/null 2>&1
    local raw="$OUT_DIR/$name.ab.txt"
    ab -n "$NumberOfRequests" "${opt[@]}" "${hdr[@]}" "$url" > "$raw" 2>&1
    [ -n "$pf" ] && rm -f "$pf"
    if ! grep -q '^Requests per second' "$raw"; then
        echo "FAIL  $name: ab не завершился (см. $raw)"; tail -3 "$raw"; return 1
    fi
    local row
    row=$(awk -v name="$name" '
        /^Requests per second:/ {rps=$4}
        /^Time per request:.*\(mean\)$/ && !m {mean=$4; m=1}
        /^ +50%/ {p50=$2} /^ +95%/ {p95=$2} /^ +99%/ {p99=$2} /^ +100%/ {mx=$2}
        /^Failed requests:/ {f=$3} /^Non-2xx responses:/ {n=$3}
        END {printf "%s\t%s\t%s\t%s\t%s\t%s\t%s\t%d/%d\n", name, rps, mean, p50, p95, p99, mx, f, n}' "$raw")
    printf '%s\n' "$row" >> "$SUMMARY_FILE"
    printf '%s\n' "$row" | awk -F'\t' '{printf "%-18s %9.1f req/s  mean %7.2f ms  p50 %4s  p95 %4s  p99 %4s  max %4s ms  failed/non2xx %s\n",$1,$2,$3,$4,$5,$6,$7,$8}'
}

# reset_db — вернуть bench.items к исходным 10 000 строк (записывающие сценарии иначе меняют данные и ломают воспроизводимость:
# новые строки попадают в начало ORDER BY item_id DESC, и чтение сканирует тысячи несовпадающих строк)
reset_db() {
    command -v psql >/dev/null 2>&1 || { echo "нужен psql для сброса данных" >&2; return 1; }
    psql -q -v ON_ERROR_STOP=1 -h "${PGHOST:-127.0.0.1}" -U "${PGUSER:-postgres}" -d "${PGDATABASE:-dtest}" -f "$BENCH_ROOT/app/schema.sql" >/dev/null
}

# print_summary — таблица из $SUMMARY_FILE (без внешней утилиты column)
print_summary() {
    [ -s "$SUMMARY_FILE" ] || return 0
    awk -F'\t' 'BEGIN {printf "%-20s %10s %9s %6s %6s %6s %6s  %s\n","scenario","req/s","mean,ms","p50","p95","p99","max","failed/non2xx"}
        {printf "%-20s %10.1f %9.2f %6s %6s %6s %6s  %s\n",$1,$2,$3,$4,$5,$6,$7,$8}' "$SUMMARY_FILE"
}
