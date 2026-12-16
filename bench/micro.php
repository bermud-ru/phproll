<?php
/**
 * micro.php — микробенчмарк ядра roll внутри одного процесса, без HTTP и без php-fpm.
 * Измеряет стоимость «одного запроса» в самом фреймворке: создание Rest + Jsonb + ACL, model(), валидация параметров.
 * Результаты стабильны и годятся для сравнения версий (до/после правки), в отличие от сетевых замеров.
 *
 *   php micro.php [итераций=20000]
 * БД-сценарии включаются, если доступна схема bench (BENCH_DSN / BENCH_USER / BENCH_PASS, см. app/config.php).
 */
namespace Application;

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$n = (int) ($argv[1] ?? 20000);
$appRoot = __DIR__ . '/app';
$phprollRoot = dirname(__DIR__);
$phprestRoot = getenv('PHPREST_DIR') ?: dirname($phprollRoot) . '/phprest-master';
spl_autoload_register(static function (string $class) use ($phprestRoot, $phprollRoot): void {
    if (strncmp($class, 'Application\\', 12) !== 0) return;
    $rel = str_replace('\\', '/', substr($class, 12)) . '.php';
    foreach ([$phprestRoot . '/Application', $phprollRoot . '/Application'] as $root) {
        if (is_file($f = $root . '/' . $rel)) { require_once $f; return; }
    }
});

const ROLES = ['group_idx' => 'role_id', 'groups' => ['nothing' => 1, 'admin' => 2, 'user' => 5]];

/** Один «запрос» к модели: те же шаги, что делает front controller после разбора HTTP. */
function call(string $uri, string $method, array $params = [], ?array $user = ['user_id' => 1, 'role_id' => 2], $db = null)
{
    global $appRoot;
    $_SERVER['REQUEST_METHOD'] = $method;
    $_SERVER['REQUEST_URI'] = $uri;
    $_SERVER['CONTENT_TYPE'] = 'application/json';
    $rest = new Rest(['db' => 'unused'], []);
    if ($db) $rest->db = $db;
    new ACL($rest, $user ?? [], ROLES);
    $rest->params = new Jsonb($params, ['owner' => $rest, 'assoc' => true, 'mode' => Jsonb::JSON_ALWAYS]);
    $dispatch = function () use ($uri, $appRoot) { return $this->model(require "$appRoot/models$uri.php"); };
    return call_user_func($dispatch->bindTo($rest, $rest));
}

function bench(string $name, callable $fn, int $n): array
{
    for ($i = 0, $w = max(50, intdiv($n, 20)); $i < $w; $i++) $fn($i);     // прогрев
    gc_collect_cycles();
    $t = hrtime(true);
    for ($i = 0; $i < $n; $i++) $fn($i);
    $dt = (hrtime(true) - $t) / 1e9;
    return [$name, $n / $dt, $dt / $n * 1e6, memory_get_peak_usage(true) / 1048576];
}

$cases = [
    'Rest::model  ping (без параметров)'            => fn() => call('/ping', 'GET'),
    'Rest::model  echo (3 параметра, валидация)'    => fn($i) => call('/echo', 'POST', ['name' => 'Иван Петров', 'qty' => 1000 + $i % 9000, 'email' => 'user@example.com']),
    'Rest::model  echo (невалидный ввод)'           => fn() => call('/echo', 'POST', ['name' => '<x>', 'qty' => 'abc', 'email' => 'bad']),
    'Rest::model  secure (ACL, роль admin)'         => fn() => call('/secure', 'GET'),
    'Rest::model  secure (ACL, отказ)'              => fn() => call('/secure', 'GET', [], []),
    'PDA::where   3 условия (ILIKE, =, IN)'         => function ($i) { $w = ['title~*' => '%item%', 'qty' => 5, 'item_id[]' => [1, 2, 3, $i]]; $p = []; return PDA::where($w, $p); },
    'PDA::sqlLiteral  строка с кавычками'           => fn($i) => PDA::sqlLiteral("o'brien $i"),
    'IO::uuid     токен сессии (CSPRNG)'            => fn() => IO::uuid(),
];

try {
    $db = new PDA(['dsn' => getenv('BENCH_DSN') ?: 'pgsql:host=127.0.0.1;port=5432;dbname=dtest', 'username' => getenv('BENCH_USER') ?: null, 'passwd' => getenv('BENCH_PASS') ?: null, 'PDO' => [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION, \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC]]);
    $db->stmt('SELECT 1 FROM bench.items LIMIT 1');
    $nDb = max(500, intdiv($n, 20));
    $cases['PDA + PG  /items список (ILIKE, LIMIT 20)'] = [fn($i) => call('/items', 'GET', ['limit' => 20, 'title' => 'item 5'], ['user_id' => 1, 'role_id' => 2], $db), $nDb];
    $cases['PDA + PG  /items вставка (транзакция)']     = [fn($i) => call('/items', 'POST', ['title' => "micro $i", 'qty' => $i % 1000], ['user_id' => 1, 'role_id' => 2], $db), $nDb];
} catch (\Throwable $e) {
    fwrite(STDERR, "(БД-сценарии пропущены: " . strtok($e->getMessage(), "\n") . ")\n");
}

printf("PHP %s, opcache.enable_cli=%s, итераций=%d\n\n", PHP_VERSION, ini_get('opcache.enable_cli') ?: '0', $n);
printf("%-46s %12s %10s %8s\n", 'сценарий', 'операций/с', 'мкс/опер', 'пик MB');
$tsv = [];
foreach ($cases as $name => $fn) {
    [$f, $count] = is_array($fn) ? $fn : [$fn, $n];
    [$name, $ops, $us, $mem] = bench($name, $f, $count);
    printf("%-46s %12s %10.1f %8.1f\n", $name, number_format($ops, 0, '.', ' '), $us, $mem);
    $tsv[] = implode("\t", [$name, round($ops), round($us, 1), round($mem, 1)]);
}
$out = (getenv('OUT_DIR') ?: __DIR__ . '/results');
@mkdir($out, 0775, true);
file_put_contents("$out/micro.tsv", implode("\n", $tsv) . "\n");
