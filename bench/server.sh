#!/usr/bin/env bash
# server.sh start|stop|status — стенд на встроенном сервере PHP (PHP_CLI_SERVER_WORKERS процессов, opcache включён).
# Это НЕ php-fpm: цифры годятся для сравнения версий фреймворка между собой, но не как прогноз для прода.
source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
PIDFILE="$OUT_DIR/server.pid"
case "${1:-}" in
  start)
    [ -f "$PIDFILE" ] && kill -0 "$(cat "$PIDFILE")" 2>/dev/null && { echo "уже запущен (pid $(cat "$PIDFILE"))"; exit 0; }
    PHP_CLI_SERVER_WORKERS="${WORKERS:-4}" setsid nohup php \
        -d opcache.enable_cli=1 -d opcache.validate_timestamps=0 -d display_errors=0 -d log_errors=1 -d error_log="$OUT_DIR/server.err.log" \
        -S "$HOST:$PORT" -t "$BENCH_ROOT/app/public" "$BENCH_ROOT/app/public/index.php" > "$OUT_DIR/server.log" 2>&1 &
    echo $! > "$PIDFILE"
    for _ in $(seq 1 50); do curl -s -o /dev/null --max-time 1 "$BASE_URL/" && { echo "стенд запущен: $BASE_URL (workers=${WORKERS:-4}, pid $(cat "$PIDFILE"))"; exit 0; }; sleep 0.2; done
    echo "стенд не поднялся, см. $OUT_DIR/server.log" >&2; exit 1 ;;
  stop)
    [ -f "$PIDFILE" ] && { kill -- "-$(cat "$PIDFILE")" 2>/dev/null || kill "$(cat "$PIDFILE")" 2>/dev/null; rm -f "$PIDFILE"; echo "остановлен"; } || echo "не запущен" ;;
  status)
    [ -f "$PIDFILE" ] && kill -0 "$(cat "$PIDFILE")" 2>/dev/null && echo "работает (pid $(cat "$PIDFILE"))" || echo "не запущен" ;;
  *) echo "usage: $0 start|stop|status" >&2; exit 64 ;;
esac
