<?php
/** /items — CRUD поверх PDA: фильтр + LIMIT, insert, update. Нужна схема bench (см. schema.sql). */
namespace Application;

return [
    'groups' => ['admin'],
    'get' => [
        'filter' => [
            ['name' => 'limit', 'type' => 'int', 'default' => 20, 'after' => function ($limit) { return max(1, min(100, (int) $limit)); }],
            ['name' => 'title', 'alias' => 'title~*', 'after' => function ($title) { return '%' . preg_replace('![\s,]+!', '%', $title) . '%'; }],
        ],
        'action' => function ($db, $filter) {
            try {
                $rs = $db->filter('SELECT item_id, title, qty FROM bench.items', $filter(true), ['order' => 'ORDER BY item_id DESC'])->fetchall();
                return ['result' => 'ok', 'data' => $rs];
            } catch (\Exception $e) {
                error_log(get_class($e) . ': ' . $e->getMessage());
                return ['result' => 'error', 'message' => $this->clientMessage($e, 'Ошибка при выполнении запроса')];
            }
        },
    ],
    'post' => [
        'params' => [
            ['name' => 'title', 'required' => true, 'message' => 'Нет названия'],
            ['name' => 'qty', 'type' => 'int', 'required' => true, 'validator' => '/^\d{1,6}$/', 'message' => 'Неверное количество: {value}'],
        ],
        'action' => function ($db, $params) {
            $p = $params(true);
            try {
                $db->beginTransaction();
                $db->insert('bench.items', $p);
                $id = $db->lastInsertId('bench.items_item_id_seq');
                $db->commit();
                return ['result' => 'ok', 'item_id' => $id];
            } catch (\Exception $e) {
                $db->rollback();
                error_log(get_class($e) . ': ' . $e->getMessage());
                return ['result' => 'error', 'message' => $this->clientMessage($e, 'Ошибка при выполнении запроса')];
            }
        },
    ],
];
