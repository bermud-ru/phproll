<?php
/**
 * Нагрузочный стенд roll (phproll + phprest): front controller.
 * Повторяет разделение REST/View из реальных приложений: заголовок Xhr-Version => Rest, иначе View.
 *
 * Классы берутся из исходников пакетов (без composer): PHPROLL_DIR / PHPREST_DIR переопределяют пути.
 */
namespace Application;

if (!function_exists('getallheaders')) {
    function getallheaders(): array
    {
        $headers = [];
        foreach ($_SERVER as $name => $value)
            if ((substr($name, 0, 5) == 'HTTP_') || ($name == 'CONTENT_TYPE') || ($name == 'CONTENT_LENGTH'))
                $headers[str_replace([' ', 'Http'], ['-', 'HTTP'], ucwords(strtolower(str_replace('_', ' ', substr($name, 5)))))] = $value;
        return $headers;
    }
}
$header = getallheaders();

$appRoot = dirname(__DIR__);
$phprollRoot = getenv('PHPROLL_DIR') ?: dirname($appRoot, 2);
$phprestRoot = getenv('PHPREST_DIR') ?: dirname($phprollRoot) . '/phprest-master';
spl_autoload_register(static function (string $class) use ($appRoot, $phprestRoot, $phprollRoot): void {
    if (strncmp($class, 'Application\\', 12) !== 0) return;
    $relative = str_replace('\\', '/', substr($class, 12)) . '.php';
    foreach ([$appRoot . '/Application', $phprestRoot . '/Application', $phprollRoot . '/Application'] as $root) {
        if (is_file($file = $root . '/' . $relative)) { require_once $file; return; }
    }
});

$app = null;
try {
    switch (isset($header['Xhr-Version']) ? (($header['Content-Type'] ?? '') === 'text/x-template' ? '#' : '@') : '') {
        case '@':
            $app = new Rest(require $appRoot . '/config.php', $header);
            echo $app->run(require $appRoot . '/rest.cfg.php');
            break;
        case '#': default:
            $app = new View(require $appRoot . '/config.php', $header);
            echo $app->run();
    }
} catch (\Throwable $e) {
    if ($app) { $app->crash($e); } else { error_log((string) $e); http_response_code(500); echo 'Internal Server Error'; }
}
