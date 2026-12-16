-- Схема данных стенда roll. Идемпотентна: psql -d <db> -f schema.sql
CREATE SCHEMA IF NOT EXISTS bench;
CREATE TABLE IF NOT EXISTS bench.items (
    item_id SERIAL PRIMARY KEY,
    title   TEXT NOT NULL,
    qty     INTEGER NOT NULL DEFAULT 0
);
TRUNCATE bench.items RESTART IDENTITY;
INSERT INTO bench.items (title, qty)
SELECT 'item ' || g || ' ' || md5(g::text), g % 1000 FROM generate_series(1, 10000) AS g;
ANALYZE bench.items;
