<?php
/**
 * Jsonb.php
 *
 * @category JSON helper, PHPRoll Framework (Backend RESTfull)
 * @author Андрей Новиков <andrey (at) novikov (dot) be>
 * @data 15/07/2019
 * @status beta
 * @version 0.0.1
 * @revision $Id: Jsonb.php 0004 2019-07-15 03:44:01Z $
 *
 */

namespace Application;

#[\AllowDynamicProperties]
class Jsonb implements \JsonSerializable, \Countable, \Iterator
{
    const JSON_ALWAYS = 0;
    const JSON_STRICT = 1;
    const JSON_STRINGIFY = 2;
    const JSON_EXCLUDE_EMPTY = true;

    protected $__json = null;
    protected $__error = JSON_ERROR_NONE;
    protected $__assoc = false;
    protected $__depth = 512;
    protected $__options = 0;
    protected $__mode = self::JSON_STRICT;
    protected $__owner = null;
    protected $__keys = [];
    protected $__pos = 0;

    public $is_decoded = false;

    /**
     * @constructor
     *
     * @param array $source
     * @param array $opt
     */

    public function __construct( $source, $opt = [] )
    {
        foreach ($opt as $k => $v) {
            switch (strtolower($k)) {
                case 'owner':
                    $this->__owner = is_null($v) ? $this : $v;
                    break;
                case 'assoc':
                    $this->__assoc = boolval($v);
                    break;
                case 'depth': case 'options': case 'mode':
                    $this->{'__'.strtolower($k)} = intval($v);
                    break;
                default:
                    if (property_exists($this, $k)) $this->{$k} = $v;
            }
        }

        if ( is_null($source) ) {
            // json_decode(null) устарел в PHP 8.1 и всегда давал синтаксическую ошибку
            $this->__json = $this->__assoc ? [] : new \stdClass();
        } elseif ( is_string($source) ) {
            $this->__json = json_decode($source, $this->__assoc, $this->__depth, $this->__options);
            $this->__error = json_last_error();
            $this->is_decoded = $this->__error === JSON_ERROR_NONE;
        } elseif ( is_object($source) ) {
            $this->__assoc = false;
            $this->__json = $source;
        } elseif ( is_array($source) ) {
            $this->__assoc = true;
            $this->__json = $source;
        } else {
            $this->__error = JSON_ERROR_SYNTAX;
        }

        if ($this->__error !== JSON_ERROR_NONE) if ( $this->__mode & self::JSON_STRICT ) {
            throw new \Exception(__CLASS__." " . (is_scalar($source) ? $source : gettype($source)) . " can't build JSON " . ($this->__assoc ? "assoc array!" : "object!"));
        } else {
            $this->__json = $this->__assoc ? [] : new \stdClass();
        }

    }

    /**
     * @method \Countable
     * @return mixed
     */
    public function count(): int
    {
        if (is_array($this->__json)) return count($this->__json);
        if (is_object($this->__json)) return count(get_object_vars($this->__json));
        return 0;
    }

    /**
     * Итерация по снимку ключей: reset()/next() для объектов устарели в PHP 8.1
     * @method \Iterator
     */
    public function rewind(): void 
    {
        $this->__keys = is_array($this->__json) ? array_keys($this->__json)
            : (is_object($this->__json) ? array_keys(get_object_vars($this->__json)) : []);
        $this->__pos = 0;
    }

    /**
     * @method \Iterator
     * @return mixed
     */
    public function current(): mixed
    {
        $k = $this->__keys[$this->__pos] ?? null;
        if ($k === null) return null;
        $v = is_array($this->__json) ? $this->__json[$k] : $this->__json->{$k};
        return \Application\Parameter::ize($v, \PDO::NULL_EMPTY_STRING);
    }

    /**
     * @method \Iterator
     * @return mixed
     */
    public function key(): mixed
    {
        return (string) ($this->__keys[$this->__pos] ?? '');
    }

    public function next(): void 
    {
        $this->__pos++;
    }

    /**
     * @method \Iterator
     * @return mixed
     */
    public function valid(): bool 
    {
        return isset($this->__keys[$this->__pos]);
    }

    /**
     * Есть ли поле в контейнере (безопасно для любых типов)
     */
    protected static function has($src, $field): bool
    {
        if (is_array($src)) return array_key_exists($field, $src);
        if (is_object($src)) return property_exists($src, (string)$field);
        return false;
    }

    /**
     * @method getParam
     * Get value by recusion name
     *
     * @param $fields
     * @param object $obj
     * @param null $default
     * @return array|mixed|\stdClass|string|null
     * @throws \Exception
     */
    protected function getParam ($fields, $src, $default=null, ?bool $strict=null)
    {
        $strict = $strict ?? (bool)($this->__mode & self::JSON_STRICT);
        $fx = is_array($fields) ? $fields : explode(\Application\Parameter::KEY_SEPARATOR, (string)$fields);

        if (count($fx) > 1) {
            $field = array_shift($fx);
            if ( self::has($src, $field) ) {
                return $this->getParam($fx, is_array($src) ? $src[$field] : $src->{$field}, $default, $strict);
            } elseif ( $strict ) {
                throw new \Exception("\Application\Jsonb param($field) not found!");
            }
            return $default;
        }
       
        if ( self::has($src, $fx[0]) ) {
            return is_array($src) ? $src[$fx[0]] : $src->{$fx[0]};
        } elseif ( $strict ) {
            throw new \Exception("\Application\Jsonb param ({$fx[0]}) not found!");
        }
        return $default;
    }

    /**
     * @method get
     *
     * @param array|string|null $fields
     * @param mixed|null $default
     * @param bool $excludeEmpty
     * @return mixed
     */
    public function get ($fields=null, $default=null, $excludeEmpty=false)
    {
        // Явно переданное значение по умолчанию отключает исключение строгого режима
        $strict = func_num_args() > 1 ? false : null;
        if (is_string($fields)) {
            return $this->getParam($fields, $this->__json, $default, $strict);
        } elseif (is_array($fields)) {
            $fields = array_flip($fields);
            foreach ($fields as $k => $v) {
                $fields[$k] = $this->getParam($k, $this->__json, is_array($default) ? ($default[$k] ?? null) : null, $strict);
                if ($excludeEmpty && (is_null($f=\Application\Parameter::ize($fields[$k], \PDO::NULL_EMPTY_STRING)) || $f === '')) unset($fields[$k]);
            }
            return $fields;
        }

        return boolval($excludeEmpty) && $this->__assoc ? array_filter($this->__json, function($v, $k) use($excludeEmpty) {
            $p = \Application\Parameter::ize($v,\PDO::NULL_EMPTY_STRING);
            return !is_null($p) && $p !== '' ? true : (is_array($excludeEmpty) ? in_array($k, $excludeEmpty) : false);
        }, \ARRAY_FILTER_USE_BOTH) : $this->__json;
    }

    /**
     * @method find
     *
     * @param string $pattern
     * @param string|null $with
     * @return mixed|null
     */
    public function find (string $pattern, ?string $with = null)
    {
        if ( $this->__assoc ) {
            $a = $with && array_key_exists($with, $this->__json) ? $this->__json[$with] : $this->__json;
            $found = null;
            array_walk_recursive($a, function ($item, $key) use ($pattern, &$found) { if ($pattern === $key) $found = $item; });
            return $found;
        } else {
            return $this->get(($with ? "$with." : '').$pattern);
        }
    }

    /**
     * @method merge
     *
     * @param array $a
     * @return $this
     */
    public function merge(array $a)
    {
        if ( $this->__assoc ) {
            $this->__json = array_merge($this->__json, $a);
        } else {
            foreach ($a as $k=> $v) $this->__json->{$k} = $v;
        }
        return $this;
    }

    /**
     * @method assign
     *
     * @param array $a
     * @return \Application\Jsonb
     */
    public function assign(array $a, array $opt = [])
    {
        if ( $this->__assoc ) {
            $res = array_merge($this->__json, $a);
        } else {
            $res = clone $this->__json;
            foreach ($a as $k=> $v) $res->{$k} = $v;
        }
        return new \Application\Jsonb($res, $opt);
    }

    /**
     * @method delete
     *
     * @param $key
     */
    public function delete ($key)
    {
        if ( $this->__assoc ) {
            if (array_key_exists($key, $this->__json)) unset($this->__json[$key]);
        } else if (property_exists($this->__json, $key) || method_exists($this->__json, $key)) {
            unset($this->__json->{$key});
        }
    }

    /**
     * @magicmethod __invoke
     *
     * @param null $excludeEmpty
     * @param null $fields
     * @param null $default
     * @return array|callable|\stdClass|string|null
     */
    public function &__invoke($excludeEmpty=false, $fields=null, $default=null )
    {
        $result = $this->get($fields, $default, $excludeEmpty);
        return $result;
    }

    /**
     * @magicmethod __set Native property
     *
     * @param $name
     * @return mixed
     * @throws \Exception
     */
    public function __set ($name, $value)
    {
        if ($this->__assoc) $this->__json[$name] = $value; else $this->__json->{$name} = $value;
    }

    /**
     * @magicmethod __isset — без него `$jsonb->key ?? $default` и isset($jsonb->key) ВСЕГДА давали false
     * (так, например, вкладка из `$this->params->tab ?? 1` никогда не читалась)
     *
     * @param string $name
     * @return bool
     */
    public function __isset($name): bool
    {
        return self::has($this->__json, $name) && (is_array($this->__json) ? $this->__json[$name] : $this->__json->{$name}) !== null;
    }

    /**
     * @magicmethod __unset
     * @param string $name
     */
    public function __unset($name): void
    {
        $this->delete($name);
    }

    /**
     * @magicmethod __get Native property
     *
     * @param $name
     * @return mixed
     * @throws \Exception
     */
    public function __get ( $name )
    {
        return \Application\Parameter::ize($this->get($name));
    }

    /**
     * @magicmethod __call Native method
     *
     * @param $name
     * @param $arguments
     * @return mixed
     */
    public function __call($name, $arguments)
    {
        $fn = $this->get($name);

        if ( $fn instanceof \Closure ) {
            return is_null($this->__owner) ? call_user_func_array($fn, $arguments) : call_user_func_array($fn->bindTo($this->__owner), $arguments);
        } elseif ( is_object($fn) && is_callable($fn) ) {
            return call_user_func_array($fn, $arguments);
        }

        throw new \Exception("\Application\Jsonb->$name() method not foudnd!");
    }

    /**
     * @method __toString
     *
     * @return string | null
     */
    public function __toString(): string
    {
        return (string) json_encode($this->__json,
            JSON_BIGINT_AS_STRING | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /**
     * @method jsonSerialize
     * \JsonSerializable interface release
     *
     * @return mixed|null
     */
    public function jsonSerialize():mixed
    {
        return $this->__json;
    }

    /**
     * @method __sleep
     * serialize rule
     *
     * @return array
     */
    public function __sleep(): array
    {
        // __sleep() обязан вернуть список ИМЁН свойств, а не данные
        return ['__json', '__error', '__assoc', '__depth', '__options', '__mode', 'is_decoded'];
    }

    /**
     * @method __debugInfo
     * Prepare for vardump() resutl;
     *
     * @return array
     */
    public function __debugInfo() {
        return is_array($this->__json) ? $this->__json : (is_object($this->__json) ? get_object_vars($this->__json) : ['value' => $this->__json]);
    }

}