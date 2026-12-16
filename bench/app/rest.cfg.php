<?php
/**
 * Маршрутизация REST стенда: /name -> models/name.php (тот же безопасный разбор, что и в dashboard-web).
 */
namespace Application;

return [
    'route' => function () {
        $notFound = ['result' => 'warn', 'code' => 404, 'message' => 'Not found'];
        $name = trim((string) $this->uri, '/');
        if ($name === '' || !preg_match('~^[A-Za-z0-9_-]+(?:/[A-Za-z0-9_-]+)*$~', $name)) return $notFound;
        $base = realpath(__DIR__ . '/models');
        $file = $base ? realpath($base . '/' . $name . '.php') : false;
        if ($file === false || strpos($file, $base . DIRECTORY_SEPARATOR) !== 0) return $notFound;
        return $this->model(require $file);
    },
];
