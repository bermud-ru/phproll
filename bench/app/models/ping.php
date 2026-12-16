<?php
/** GET /ping — чистая диспетчеризация: разбор запроса, роутинг, model(), JSON-ответ. Без БД и ACL. */
namespace Application;

return [
    'get' => ['action' => function () { return ['result' => 'ok', 'pong' => true]; }],
];
