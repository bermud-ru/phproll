<?php
/**
 * Конфиг стенда. БД: BENCH_DSN / BENCH_USER / BENCH_PASS (нужна только сценариям items*).
 * Авторизация — заголовок X-Token == BENCH_TOKEN (роль admin): измеряется стоимость самого ACL, а не поиска сессии в БД.
 */
namespace Application;

defined('APPLICATION_ENV') || define('APPLICATION_ENV', getenv('appenv') ?: 'prod');
defined('BENCH_TOKEN') || define('BENCH_TOKEN', getenv('BENCH_TOKEN') ?: 'bench-token');

return [
    'app' => 'http://127.0.0.1',
    'basedir' => __DIR__,
    'version' => 'bench',
    'view' => __DIR__ . '/view/',
    '404' => '404.phtml',
    'cors' => false,
    'db' => [
        'dsn' => getenv('BENCH_DSN') ?: 'pgsql:host=127.0.0.1;port=5432;dbname=dtest',
        'username' => getenv('BENCH_USER') ?: null,
        'passwd' => getenv('BENCH_PASS') ?: null,
        // BENCH_PERSISTENT=1 — постоянные соединения (в PDA::$opt опция закомментирована): показывает стоимость подключения к БД на каждый запрос
        'PDO' => [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION, \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC] + (getenv('BENCH_PERSISTENT') ? [\PDO::ATTR_PERSISTENT => true] : []),
    ],
    'roles' => ['group_idx' => 'role_id', 'groups' => ['nothing' => 1, 'admin' => 2, 'user' => 5]],
    'acl' => function ($opt) {
        if (isset($this->acl)) return $this->acl;
        $token = $this->header['X-Token'] ?? '';
        $user = ($token !== '' && hash_equals(BENCH_TOKEN, $token)) ? ['role_id' => 2, 'user_id' => 1, 'opt' => null] : [];
        return new \Application\ACL($this, $user, $opt);
    },
    'route' => function ($opt = []) {
        return $this->response('view', ['pattern' => $this->getPattern(['script' => 'index'])]);
    },
];
