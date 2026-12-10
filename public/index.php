<?php
/**
 * index.php
 *
 * @category RIA (Rich Internet Application) / SPA (Single-page Application)
 * @author Андрей Новиков <andrey@novikov.be>
 * @data 07/12/2015
 *
 */
namespace Application;

/**
 * Simple PHP backend script for RIA (Rich Internet Application) / SPA (Single-page Application) frontend
 */

$route2loader = '/../';
(require_once __DIR__ . $route2loader .'vendor/autoload.php')->add('Application\\', __DIR__ . $route2loader);

$app = null;
try {
    // __DIR__: путь к конфигу не должен зависеть от текущего каталога процесса
    $app = new \Application\PHPRoll(require(__DIR__ . '/../config.php'));
    echo $app->run();
} catch (\Throwable $e) {
    if ($app instanceof \Application\PHPRoll) {
        $app->crash($e);
    } else {
        error_log((string) $e);
        if (!headers_sent()) http_response_code(500);
        echo 'Internal Server Error';
    }
}
