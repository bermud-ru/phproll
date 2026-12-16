#!/usr/bin/env bash
# run-all.sh — полный прогон стенда roll: поднимает сервер, гоняет все сценарии, печатает таблицу, останавливает сервер.
#   BENCH_PASS=... BENCH_USER=... ./run-all.sh        (параметры: ConcurrentClients, NumberOfRequests, WORKERS, BENCH_DSN)
# БД: перед первым запуском  psql -d <db> -f app/schema.sql
source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
cd "$BENCH_ROOT"
: > "$SUMMARY_FILE"
./server.sh start || exit 1
trap './server.sh stop >/dev/null' EXIT
echo; echo "== HTTP (ab: c=$ConcurrentClients, n=$NumberOfRequests, workers=${WORKERS:-4}) =="
for s in ping echo secure notfound view; do ./$s.ab.sh | tail -1; done
for s in items items-write; do reset_db; ./$s.ab.sh | tail -1; done
echo; echo "== То же с постоянными соединениями PDO (BENCH_PERSISTENT=1) =="
./server.sh stop >/dev/null; BENCH_PERSISTENT=1 ./server.sh start >/dev/null
for s in items items-write; do reset_db; SCENARIO_SUFFIX=.persist ./$s.ab.sh | tail -1; done
echo; echo "== PostgreSQL (pgbench, без PHP) =="; reset_db; MIX=read ./items.pg.sh | grep -E "^tps"; reset_db; ./items.pg.sh | grep -E "^tps"; reset_db; echo
echo "== Ядро в одном процессе =="; php -d opcache.enable_cli=1 micro.php "${MICRO_N:-20000}"
echo; echo "== Сводка HTTP/SQL =="; print_summary
