<?php
/** POST /echo — разбор JSON-тела, валидация и приведение параметров (Parameter/Jsonb). Без БД. */
namespace Application;

return [
    'post' => [
        'params' => [
            ['name' => 'name', 'required' => true, 'validator' => '/^[\p{L}\d _.-]{1,64}$/u', 'message' => 'Неверное имя: {value}'],
            ['name' => 'qty', 'type' => 'int', 'required' => true, 'validator' => '/^\d{1,6}$/', 'message' => 'Неверное количество: {value}'],
            ['name' => 'email', // имя аргумента замыкания должно совпадать с именем параметра: иначе значение придёт как null
             'validator' => function ($email) { return filter_var($email, FILTER_VALIDATE_EMAIL); }, 'message' => 'Неверный email: {value}'],
        ],
        'action' => function ($params) {
            $p = $params();
            return ['result' => 'ok', 'name' => (string) $p['name'], 'qty' => (int) (string) $p['qty']];
        },
    ],
];
