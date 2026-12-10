<?php
/**
 * ContextException.php
 *
 * @category Exception
 * @author Андрей Новиков <andrey@novikov.be>
 * @data 16/05/2018
 * @status beta
 * @version 0.1.3
 * @revision $Id: ContextException.php 0013 2018-05-16 1:04:01Z $
 *
 */

namespace Application;

class ContextException extends \Exception {
    protected $owner = null;
    protected $option = null;

    /**
     * ContextException constructor.
     * @param $owner
     * @param $pattern
     * @param $options
     */
    public function __construct($owner, $pattern, $options) {
        $this->owner = $owner;
        $this->option = $options;
        $p = is_array($pattern) ? implode(', ', $pattern) : $pattern;
        parent::__construct(get_class($owner) . " contex $p not exist!", (int)($options['code'] ?? 404), null);
    }

    /**
     * @function context
     *
     * @return mixed
     */
    public function context($tmpl=null) {
        $context = '';
        if ( $tmpl || isset($this->option['404']) )  {
            $context = $this->owner->context($tmpl??$this->option['404'], $this->option);
        } else {
            trigger_error("Application\ContextException::context() template or config['404'] not exist!", E_USER_WARNING);
        }

        if (isset($this->option['grinder']) && $this->option['grinder'] instanceof \Closure) {
            // позиционные аргументы: в PHP 8 строковые ключи стали бы именованными аргументами
            $context = call_user_func_array($this->option['grinder']->bindTo($this->owner), [$tmpl, $context]);
        }

        return $context;
    }
}

?>