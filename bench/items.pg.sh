#!/usr/bin/env bash
# items.pg.sh — SQL, который строит PDA для /items (список с ILIKE + LIMIT, INSERT, UPDATE), напрямую в PostgreSQL.
# Отделяет стоимость БД от стоимости PHP: сравните tps здесь с req/s у items.ab.sh / items-write.ab.sh.
#-- [ CONFIG ] ---------------------------------------------------------------------------------------------------------
source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
export pgbench="${pgbench:-$(command -v pgbench || ls /usr/lib/postgresql/*/bin/pgbench 2>/dev/null | tail -1)}"
# -c number of concurrent database clients
export clients="${clients:-10}"
# -j = number of threads (the clients are evenly distributed among this number of threads)
export threads="${threads:-2}"
# -T = длительность, секунд (вместо -t: результат не зависит от скорости машины)
export duration="${duration:-10}"
export username="${PGUSER:-${username:-postgres}}"
export database="${PGDATABASE:-${database:-dtest}}"
export host="${PGHOST:-127.0.0.1}"
#-- --------------------------------------------------------------------------------------------------------------------
[ -x "$pgbench" ] || { echo "pgbench не найден (postgresql-contrib)" >&2; exit 127; }
printf "\033[32mRuning [ \033[36m`basename "$0"`\033[32m ] PostgreSQL benchmark.\033[0m\n\n"
T=$(mktemp -d); trap 'rm -rf "$T"' EXIT
#-- [ SQL bench task ] -------------------------------------------------------------------------------------------------
cat > "$T/list.sql" <<'SQL'
\set d random(1, 9)
-- тот же вид условия, что строит PDA для /items?title=item%20<d>:  %item%<d>%
SELECT item_id, title, qty FROM bench.items WHERE title ILIKE '%item%' || :d || '%' ORDER BY item_id DESC LIMIT 20;
SQL
cat > "$T/insert.sql" <<'SQL'
\set q random(0, 999999)
BEGIN;
INSERT INTO bench.items (title, qty) VALUES ('pgbench ' || :q, :q) RETURNING item_id;
END;
SQL
cat > "$T/update.sql" <<'SQL'
\set id random(1, 10000)
\set q random(0, 999999)
UPDATE bench.items SET qty = :q WHERE item_id = :id;
SQL
#-- --------------------------------------------------------------------------------------------------------------------
# MIX=mixed (по умолчанию): 80% чтение / 10% вставка / 10% обновление;  MIX=read: только чтение
if [ "${MIX:-mixed}" = read ]; then NAME=items.pg.read; FILES=(-f "$T/list.sql"); else NAME=items.pg.mixed; FILES=(-f "$T/list.sql@8" -f "$T/insert.sql@1" -f "$T/update.sql@1"); fi
OUT="$OUT_DIR/$NAME.txt"
"$pgbench" -n -c "$clients" -j "$threads" -T "$duration" -h "$host" -U "$username" "${FILES[@]}" "$database" | tee "$OUT"
awk -v n="$NAME" '/^tps/ {tps=$3} /^latency average/ {lat=$4} /failed transactions/ {f=$5} END {printf "%s\t%s\t%s\t-\t-\t-\t-\t%d/0\n", n, tps, lat, f}' "$OUT" >> "$SUMMARY_FILE"
