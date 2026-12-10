<?php
/**
 * config.php
 *
 * @category SPA
 * @author Андрей Новиков <andrey@novikov.be>
 * @data 07/12/2015
 *
 */
namespace Application;

return array(
    'basedir' => __DIR__,
    'view' => __DIR__.'/Application/view/',
    '404' => '404.phtml',

    /**
     * Маршрутизатор. Замыкание привязывается к объекту PHPRoll ($this)
     * и вызывается как $this->cfg->route($opt) — с ОДНИМ аргументом.
     * Прежняя сигнатура function($owner, $path) приводила к ArgumentCountError.
     */
    'route' => function(array $opt = [])
    {
//        if (isset($this->path[0])) {
//            switch ($this->path[0]) {
//                case 'login':
//                    return $this->response('json', ['result'=>'ok', 'data'=>$this->params->get('login', null)]);
//            }
//        }
        // По умолчанию: мастер-шаблон index.phtml + вложенный шаблон по пути запроса
        return $this->response('view', ['pattern' => $this->getPattern(['script' => 'index'])]);
    }
);
