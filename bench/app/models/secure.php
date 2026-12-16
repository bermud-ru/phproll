<?php
/** GET /secure — проверка прав (groups -> ACL::in). Без БД. Без заголовка X-Token ответ «отказано». */
namespace Application;

return [
    'groups' => ['admin'],
    'get' => ['action' => function ($acl) { return ['result' => 'ok', 'user' => $acl->u()]; }],
];
