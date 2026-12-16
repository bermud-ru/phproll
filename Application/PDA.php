<?php
/**
 * PDA.php
 *
 * @category Intermedia class database PostgresSQL Data Access (PDA)
 * @category RIA (Rich Internet Application) / SPA (Single-page Application) Backend
 * @author Андрей Новиков <andrey@novikov.be>
 * @data 24/07/2017
 * @status beta
 * @version 0.1.2
 * @revision $Id: PDA.php 0004 2017-07-24 23:44:01Z $
 *
 */
namespace Application;

#[\AllowDynamicProperties]
class PDA
{
    const FILTER_DEFAULT = ['page'=>0,'limit'=>100];

    public const NULL_NATURAL = 0;
    public const NULL_EMPTY_STRING = 1;
    public const NULL_TO_STRING = 2;
    public const OBJECT_STRINGIFY = 4;
    public const ADDSLASHES = 8;
    public const QUERY_STRING_QUOTES = 16;
    public const QUERY_ARRAY_SEQUENCE = 32;
    public const ARRAY_STRINGIFY = 64;
    public const STRING_TO_OBJECT= 128;

    public $status = false;

    protected $pdo = null;
    protected $opt = [
        //\PDO::ATTR_PERSISTENT => true,
        \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
        \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC
    ];

    /**
     * PDA constructor
     *
     * @param 'dsn' = 'dbengin:dbname=...;host=...;port=...;user=...;password=...']
     * @param array $opt
     * @param boolean|null $attach if true \Application\PDA obeject will be attated to paretn object.
     */
    public function __construct($dsn, array $opt = [])
    {
     
        // $dsn: строка DSN либо ['dsn'=>..., 'username'=>..., 'passwd'=>..., 'PDO'=>[...]] — так пароль не попадает в строку DSN
        if (is_array($dsn)) { $opt = $dsn + $opt; $dsn = $dsn['dsn'] ?? null; }
        if (empty($dsn)) throw new \Exception('\Application\PDA - необходимо указать параметры подключения!');
      
        try {
            $this->pdo = new \PDO($dsn, $opt['username'] ?? null, $opt['passwd'] ?? null, $opt['PDO'] ?? $this->opt);
        } catch (\Exception $e) {
            throw new \Exception(__CLASS__.": ".$e->getMessage());
        }
    }

    /**
     * @function pg_escape_string
     * @param string $s
     * @return string|null
     *
     */
    public static function pg_escape_string(string $s, ?\PgSql\Connection $con = null): ?string
    {
       //return (function_exists('pg_escape_string')) ? pg_escape_string($con, $s) : str_replace( "'", "''" , $s);
       return str_replace( "'", "''" , $s);
    }

    /**
     * PDO Native property
     *
     * @param $name
     * @return mixed
     * @throws \Exception
     */
    public function __get ($name)
    {
        if ($this->pdo instanceof \PDO && property_exists($this->pdo, $name)) {
            return $this->pdo->{$name};
        }
        throw new \Exception(__CLASS__."->$name property not foudnd!");
    }

    /**
     * PDO Native method
     *
     * @param $name
     * @param $arguments
     * @return mixed
     */
    public function __call($name, $arguments)
    {
        if ($this->pdo instanceof \PDO && method_exists($this->pdo, $name)) return call_user_func_array([$this->pdo, $name], $arguments);
        throw new \Exception(__CLASS__."->$name(...) method not foudnd");
    }

    /**
     * @function field
     *
     * @param $key
     * @return string
     */
    final static function field(string $key): string
    {
        preg_match('/([a-zA-Z]+[a-zA-Z0-9\._,;]*)/', $key, $v);
        if ($v) return $v[1];
        return $key;
    }

    /**
     * @function queryParams
     *
     * @param string $query
     * @return array
     */
    final static function queryParams(string $query): array
    {
        // строковые литералы и приведения типов PostgreSQL (::text, ::int[]) именованными параметрами не являются:
        // раньше "g::text" давало ложный параметр :text, и stmt() молча не выполнял запрос
        $query = preg_replace("/'(?:[^']|'')*'/", "''", $query) ?? $query;
        preg_match_all('/(?<!:):([a-zA-Z][a-zA-Z0-9\._]*)/', $query, $v);
        if (isset($v[1])) return array_flip($v[1]);
        return [];
    }

    /**
     * @function addPrefix
     *
     * @param  string | array $query
     * @param string $prefix
     * @return array [oldKey => newKey, .....] | []
     */
    final static function addPrefix(&$query, string $prefix): array
    {
        $keys = [];
        if (is_array($query)) {
            foreach($query as $k=>$v){
                $query[$prefix.$k] = $v;
                $keys[$k] = $prefix.$k;
                unset($query[$k]);
            }
        } elseif ($query) {
            // результат str_replace() раньше терялся, а $v затирался внутри foreach
            $query = preg_replace_callback('/:([a-zA-Z]+[a-zA-Z0-9\._]*)/', function ($m) use ($prefix, &$keys) {
                $keys[$m[1]] = $prefix . $m[1];
                return ':' . $prefix . $m[1];
            }, $query);
        }
        return $keys;
    }

    /**
     * Безопасный SQL-литерал для значений, которые where() подставляет в текст запроса
     * (операторы [] , & , &^). Числа остаются числами, остальное — строка в кавычках
     * с удвоением кавычек, null -> NULL.
     *
     * @param mixed $v
     * @return string
     */
    final static function sqlLiteral($v): string
    {
        if ($v === null) return 'NULL';
        if (is_bool($v)) return $v ? '1' : '0';
        if (is_int($v)) return (string) $v;
        if (is_float($v)) return is_finite($v) ? rtrim(rtrim(sprintf('%.14F', $v), '0'), '.') : 'NULL';
        if (is_object($v) || is_array($v)) $v = json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $v = (string) $v;
        if (preg_match('/^-?\d{1,18}$/', $v)) return $v;
        return "'" . self::pg_escape_string($v) . "'";
    }

    /**
     * Helper - where
     * @function where
     *
     * @param $where
     * @param array $params
     * @param array $source
     * @return string
     */
    static function where(&$where, ?array &$params=null, ?array $source=null):string
    {
        if ($where === null || $where === '' || $where === []) return '';
        if (is_array($where)) {
            if ($is_assoc = \Application\Parameter::is_assoc($where)) {
                $keys = array_keys($where);
                $vals = $where;
            } else {
                $keys = $where;
                $vals = [];
            }

            return array_reduce($keys, function ($c, $k) use (&$where, $vals, $source, &$params) {
                    $key_original = self::field($k);
                    $exp = explode($key_original, $k);
                    $jsoned = FALSE;

                    if (in_array($exp[0], ['>>','#>','2>','4>','8>'])) {
                        $jsoned = TRUE;
                        $p = preg_replace('#(?<=>)([^>]*?)(?=(-|$))#', "'$1'", str_replace([',',';'], ['->','->>'], $key_original));
                        switch ($exp[0]) {
                            case '#>':  $key_original = "($p)::numeric"; break;
                            case '2>': $key_original = "($p)::int2"; break;
                            case '4>': $key_original = "($p)::int"; break;
                            case '8>': $key_original = "($p)::int8"; break;
                            default: case '>>': $key_original = $p;
                        }
                    }

                    $glue = !empty($c) ? 'AND' : '';
                    $key = $jsoned ? strtok($key_original, '-') : str_replace('.','_', $key_original);

                    if ($params == null) {
                        // было: $source = [$k] — присваивание вместо обращения к $source[$k]
                        $where[$key] =  $vals[$k] ?? $source[$k] ?? null;
                        if ($key != $k) unset($where[$k]);
                    } else {
//                        while (array_key_exists($key, $params)) { $key .= '_1'; }
                        $params[$key] = $vals[$k] ?? $source[$k] ?? $params[$k] ?? null;
                    }

                    switch ( trim($exp[1]) ) {
                        case '[]': ;
                            // значения попадают в текст запроса — каждый элемент экранируется (раньше шли как есть: SQL-инъекция)
                            if (array_key_exists($k, $vals)) {
                                $list = is_array($vals[$k]) ? $vals[$k] : explode(',', (string) $vals[$k]);
                                $list = array_values(array_filter($list, function ($x) { return $x !== null && $x !== ''; }));
                                $val = count($list) ? implode(',', array_map([self::class, 'sqlLiteral'], $list)) : 'NULL';
                            } else {
                                $val = ":$key";
                            }
                            return  "$c $glue $key_original IN ($val)";
                        case '!^': ;
                            if ($params == null) { unset( $where[$key]); } else { unset($params[$key]); }
                            return "$c $glue $key_original IS NOT NULL";
                        case '&^': ; // ( <параметр> == Parameter::ize(...) OR <параметр> is null )
                            $val = array_key_exists($k, $vals) ? self::sqlLiteral(\Application\Parameter::ize($vals[$k], \PDO::NULL_EMPTY_STRING  | self::OBJECT_STRINGIFY | self::ARRAY_STRINGIFY)) : '0';
                            return "$c $glue ($key_original = $val OR $key_original IS NULL)";
                        case '$^': ; // если пусто подставить <параметр> is null а если есть значение то значение
                            $val = array_key_exists($k, $vals) ? \Application\Parameter::ize($vals[$k], \PDO::NULL_EMPTY_STRING  | self::OBJECT_STRINGIFY | self::ARRAY_STRINGIFY) : null;
                            // есть значение — обычное сравнение (раньше в SQL попадал оператор '$^')
                            if (!empty($val)) { $exp[1] = '='; break; }
                        case '^': ;
                            if ($params == null) { unset( $where[$key]); } else { unset($params[$key]); }
                            return "$c $glue $key_original IS NULL";
                        case '!~': ;
                            return "$c $glue $key_original NOT LIKE :$key";
                        case '~': ;
                            return "$c $glue $key_original LIKE :$key";
                        case '!~*': ;
                            return "$c $glue $key_original NOT ILIKE :$key";
                        case '~*': ;
                            return "$c $glue $key_original ILIKE :$key";
                        case '&': ;
                            // битовая маска — только целое (раньше строка подставлялась в SQL как есть)
                            $val = array_key_exists($k, $vals) ? intval(\Application\Parameter::ize($vals[$k], \PDO::NULL_EMPTY_STRING | self::OBJECT_STRINGIFY | self::ARRAY_STRINGIFY)) : 0;
                            if ($params == null) { unset( $where[$key]); } else { unset($params[$key]); }
                            return "$c $glue $key_original & $val = $val";
                        case '==': ;
                            return "$c $glue LOWER($key_original) = LOWER(:$key)";
                        case '++': ; // ВНИМАНИЕ: значение — готовый SQL-фрагмент (raw), используйте только с доверенными данными
                            $val = array_key_exists($k, $vals) ? \Application\Parameter::ize($vals[$k], \PDO::NULL_EMPTY_STRING | self::OBJECT_STRINGIFY | self::ARRAY_STRINGIFY) : ":$key";
                            if ($params == null) { unset( $where[$key]); } else { unset($params[$key]); }
                            return "$c $glue $val";
                        case '@': ;
                            return "$c $glue similarity($key_original, :$key) > 0.5";
                        case '@@': ;
                            return "$c $glue to_tsvector('russian', $key_original::text) @@ to_tsquery(:$key)";
                        case '=<': // в PostgreSQL такого оператора нет
                            $exp[1] = '<=';
                            break;
                        case '>': case '>=': case '<': case '<=': case '=': case '!=': case '<>':
                            $exp[1] = trim($exp[1]);
                            break;
                        default:
                           $exp[1] = '=';
                    }

                    if ( in_array($exp[0], ['&&','||']) && isset($where[$key_original]) && is_object($where[$key_original])) {
                        $and = $exp[0] === '&&' ? 'AND' : 'OR';
                        return "$c $glue ({$where[$key_original]->name} {$exp[1]} :$key $and $key_original {$exp[1]} :$key)";
                    }

                    return "$c $glue $key_original {$exp[1]} :$key";
                }, ''
            );
        }

        $keys = self::queryParams($where);
        foreach ($keys as $k=>$v) {
            $key = str_replace('.','_', $k);
//            while (array_key_exists($key, $params)) { $key .= '_1'; }
            $params[$key] = $source[$k] ?? $params[$k] ?? null;
        }

        return $where;
    }

    /**
     * PDO stmt helper
     * @function stmt
     *
     * @param string $sql
     * @param array $params {is_assoc === TRUE for sing rowset, is_assoc === FALSE for BULK dataset }
     * @param array $opt
     * @return \PDOStatement
     */
    public function stmt(string $sql, array $params=[], array $opt = []): \PDOStatement
    {
        $stmt = $this->prepare($sql, $opt['PDO'] ?? $this->opt);
        // пустой набор параметров — обычный запрос: он обязан выполниться (раньше уходил в «пакетную» ветку без итераций и молча пропускался)
        if ($params !== [] && ($keys = self::queryParams($sql))) {
            if (\Application\Parameter::is_assoc($params)) {
                foreach (array_intersect_key($params, $keys) as $k => $v) {
                    $stmt->bindValue(':' . str_replace('.','_', $k), \Application\Parameter::ize($v, \PDO::NULL_EMPTY_STRING | self::OBJECT_STRINGIFY | self::ARRAY_STRINGIFY));
                }
            } else {
                $this->status = true;
                foreach ($params as $i=>$row) {
                    foreach (array_intersect_key($row, $keys) as $k => $v) {
                        $stmt->bindValue(':' . str_replace('.','_', $k), \Application\Parameter::ize($v, \PDO::NULL_EMPTY_STRING | self::OBJECT_STRINGIFY | self::ARRAY_STRINGIFY));
                    }
                    $this->status = $this->status && $stmt->execute();
                }
                return $stmt;
            }
        }

        $this->status = $stmt->execute();

        return $stmt;
    }

    /**
     * SQL builder - return complite SQL query string
     * @function query
     *
     * @param string $sql
     * @param array|null $params
     * @param array $opt
     * @return string
     */
    public function query(string $sql, array &$params, array $opt = []): string
    {
        $query = $sql;

        if (($fields = self::queryParams($sql)) && \Application\Parameter::is_assoc($params) ) {
            $values = [];
            foreach (array_intersect_key($params, $fields) as $k=>$v) {
                $r = \Application\Parameter::ize($v, \Application\PDA::QUERY_STRING_QUOTES);
                if ($r === null) $r = 'NULL';
                elseif (is_array($r) || is_object($r)) $r = "'" . self::pg_escape_string(json_encode($r, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) . "'";
                $values[str_replace('.','_', $k)] = (string) $r;
            }
            // одна замена по регулярке: ':id' больше не портит ':id2', а подставленные значения не обрабатываются повторно
            $query = preg_replace_callback('/:([a-zA-Z]+[a-zA-Z0-9\._]*)/', function ($m) use ($values) {
                $k = str_replace('.', '_', $m[1]);
                return array_key_exists($k, $values) ? $values[$k] : $m[0];
            }, $query);
        }
        return $query;
    }

    /**
     * @function query_paginator
     *
     * @param $params
     * @param bool $is_paginator
     * @return string
     */
    static function query_paginator (array &$params, $is_paginator = true): string
    {
        $offset = '';
        $limit = '';
        if ($is_paginator) {
            $params = array_merge(\Application\PDA::FILTER_DEFAULT, $params);
            $ltd = 0;
            if (isset($params['limit'])) {
                // только целые числа: значение приходит из запроса и подставляется в SQL напрямую
                $ltd = max(0, intval(\Application\Parameter::ize($params['limit'])));
//        $limit = " limit $ltd";
//        $limit = "FETCH NEXT $ltd ROWS ONLY";
                $limit = "FETCH FIRST $ltd ROW ONLY";
                unset($params['limit']);
            }

            if (isset($params['offset'])) {
                $offset = ' OFFSET ' . max(0, intval(\Application\Parameter::ize($params['offset']))) . ' ROWS ';
                unset($params['offset']);
                if (isset($params['page'])) unset($params['page']);
            } elseif (isset($params['page'])) {
                $offset = ' OFFSET ' . (max(0, intval(\Application\Parameter::ize($params['page']))) * $ltd) . ' ROWS ';
//        $offset = ' offset ' . (\Application\Parameter::ize($params['page']) * $ltd);
                unset($params['page']);
            }
        } else {
            if (array_key_exists('page', $params)) unset($params['page']);
            if (array_key_exists('offset', $params)) unset($params['offset']);
            if (array_key_exists('limit', $params)) unset($params['limit']);
        }

        return $offset . $limit;
    }

    /**
     * Part of query for huge data pagination
     * @function huge_paginator
     *
     * @param array $paginator
     * @param array $filter
     * @return string
     */
    static function huge_paginator ( array $paginator, array &$filter, $opt=[4,5,10]): string
    {
        $page = intval((string)($paginator['page'] ?? 0));
        $limit = intval((string)($paginator['limit'] ?? self::FILTER_DEFAULT['limit']));
        $total = isset($paginator['total']) ? intval("{$paginator['total']}") : ($limit * $opt[2] + 1);
        $offset = ($page > $opt[1]) ? ($page-$opt[1]) * $limit : 0;
        $filter['limit'] = $offset + $total;
        return ($page > $opt[1]) ? "(case when count(*) < {$filter['limit']} then count(*) else {$filter['limit']} end)" : 'count(*)';
    }

    /**
     * Prepare filter SQL query string
     * @function filtration
     *
     * @param string $sql
     * @param array $params
     * @param array $opt
     * @return string
     */
    protected function filtration(string $sql, array &$params, array $opt = []): string
    {
        $opt = array_merge(['wrap'=> false, 'paginator'=>true], $opt);

        if ($opt['wrap']) {
            $f = is_string($opt['wrap']) ? $opt['wrap'] : '*';
            $sql = "WITH raw_query_sql as ($sql) SELECT $f FROM raw_query_sql";
        }

        $swap = array_intersect_key($params, ['limit'=>0, 'page'=>1, 'offset'=>2]);
        $offset = $this->query_paginator($params, $opt['paginator']);

        $w = $this->where($params);
        $where = empty($w)  ? '' : " WHERE $w";
        if (isset($opt['where'])) $where .= empty($w) ? " WHERE {$opt['where']}": " AND ({$opt['where']}) ";
        $params = $params + $swap;
        return $sql . $where . (isset($opt['group']) ? ' '.$opt['group'].' ':'') . (isset($opt['having']) ? ' '.$opt['having'].' ':'') .(isset($opt['order']) ? ' '.$opt['order'].' ':'') . $offset;
    }

    /**
     * SQL filter builder - return complite SQL query string
     * @function filter_query
     *
     * @param string $sql
     * @param array $params
     * @param array $opt
     * @return string
     */
    public function filter_query(string $sql, array $params, array $opt = []): string
    {
        return $this->query( $this->filtration( $sql, $params, $opt ), $params, $opt );
    }

    /**
     * PDO select helper with paggination, limit and etc
     * @function filter
     *
     * @param string $sql
     * @param array $params
     * @param array $opt
     * @return \PDOStatement
     */
    public function filter(string $sql, array $params, array $opt = []): \PDOStatement
    {
        return $this->stmt( $this->filtration( $sql, $params, $opt ), $params, $opt );
    }

    /**
     * PDO insert helper
     * @function insert
     *
     * @param string $table
     * @param array | \Application\Parameter $fields  {is_assoc === TRUE for sing rowset, is_assoc === FALSE for $opt['params'] dataset }
     * @param array $opt,  $opt['params'] {is_assoc === TRUE for sing rowset, is_assoc === FALSE for BULK dataset }
     * @return bool
     */
    public function insert(string $table, $fields, $opt = [])
    {
        $self = $this;
        if ($fields instanceof \Application\Parameter) $fields = $fields->getValue();
        if ($opt instanceof \Application\Parameter) $opt = $opt->getValue();

        $prepare = function (array $keys, array $opt) use(&$self, $table): \PDOStatement
        {
            $ins = implode(',', array_map(function ($v) { return ':'.str_replace('.','_', $v); }, $keys));

            if (isset($opt['UPSERT'])) {
                $where = isset($opt['WHERE']) ? ' WHERE ' . $self->where($opt['WHERE']) : '';
                $ups = implode(',', array_filter(array_map(function ($v) use($opt) {
                    return in_array($v, $opt['UPSERT']) ? null : $v .' = :'. str_replace('.','_', $v);
                }, $keys)));
                $update = ' ON CONFLICT ('.implode(',', $opt['UPSERT']).") DO UPDATE SET $ups" . $where;
            } else {
                $update = '';
            }

            $query = "INSERT INTO $table (".implode(',', $keys).") VALUES ($ins)" . $update . " RETURNING *";
            return $self->prepare($query, $opt['PDO'] ?? $self->opt);
        };

        if (\Application\Parameter::is_assoc($fields)) {
            $keys = array_keys($fields);
            $stmt = $prepare($keys, $opt);
            foreach ($keys as $v) {
                $stmt->bindValue(':'.str_replace('.','_', $v), \Application\Parameter::ize($fields[$v], \PDO::NULL_EMPTY_STRING | self::OBJECT_STRINGIFY | self::ARRAY_STRINGIFY));
            }
            $this->status = $stmt->execute();
            return $this->status ? $stmt : null;
        } elseif (is_array($fields) && count($fields) && is_array($opt) && count($opt)) {
            $keys = array_values($fields);
            $stmt = $prepare($keys, $opt);
            if (\Application\Parameter::is_assoc($opt)) {
                $params = array_intersect_key($opt, array_flip($keys));
                foreach ($keys as $v) {
                    $stmt->bindValue(':'.str_replace('.','_', $v), \Application\Parameter::ize($params[$v] ?? null, \PDO::NULL_EMPTY_STRING | self::OBJECT_STRINGIFY | self::ARRAY_STRINGIFY));
                }
                $this->status = $stmt->execute();
                return $this->status ? $stmt : null;
            }
        } else  {
            trigger_error("Application\PDA::insert(table=$table) нет данных!", E_USER_WARNING);
            return false;
        }

        $this->status = true;
        $returning = [];
        foreach ($opt as $row){
            if (!is_array($row)) continue;
            $params = array_intersect_key($row, array_flip($keys));
            foreach ($keys as $field) {
                $stmt->bindValue(':'.str_replace('.','_', $field), \Application\Parameter::ize($params[$field] ?? null, \PDO::NULL_EMPTY_STRING | self::OBJECT_STRINGIFY | self::ARRAY_STRINGIFY));
            }
            $ok = $stmt->execute();
            $this->status = $this->status && $ok;
            // раньше условие if ($returning) никогда не выполнялось и результат всегда был пустым
            if ($ok) foreach ($stmt->fetchAll() as $r) $returning[] = $r;
        }

        return $this->status ? $returning : null;
    }

    /**
     * PDO update helper
     * @function update
     *
     * @param string $table
     * @param array $fields
     * @param string | array $where
     * @param array $opt
     * @return \PDOStatement | null
     */
    public function update(string $table, $fields, $where = null, $opt = []): ?\PDOStatement
    {
        if ($fields instanceof \Application\Parameter) $fields = $fields->getValue();
        if ($opt instanceof \Application\Parameter) $opt = $opt->getValue();
        if (\Application\Parameter::is_assoc($fields)) {
            $keys = array_keys($fields);
            $params = $fields;
        } elseif ($opt) {
            $keys = array_values($fields);
            $params = array_intersect_key($opt, array_flip($keys));
        } else {
            trigger_error("Application\PDA::update(table=$table) нет данных!", E_USER_WARNING);
            return null;
        }
        $f = implode(',', array_map(function ($v) { return $v .' = :'. str_replace('.','_', $v); }, $keys));

        if (!is_array($opt)) $opt = [];
        $w = '';
        if (is_string($where)) {
            $w = $this->where($where, $params, $opt);
        } elseif (is_array($where) && \Application\Parameter::is_assoc($where)) {
            $w = $this->where($where,$params);
        } elseif ($where) {
            $a = []; foreach ((array)$where as $k=>$v) { $a[$v] = array_key_exists($v, $opt) ? $opt[$v] : (array_key_exists($v,$params) ? $params[$v] : null); }
            $w = $this->where($a,$params);
        }

        if (!empty($w)) $w = " WHERE $w";
        $sql = "UPDATE $table SET $f $w RETURNING *";
        $stmt = $this->prepare($sql, $this->opt);
        $this->bindQueryParams($stmt, $sql, $params);

        $this->status = $stmt->execute();
        return $this->status ? $stmt : null;
    }

    /**
     * PDO delete helper
     * @function delete
     *
     * @param string $table
     * @param string | array $where
     * @param array $opt
     * @return \PDOStatement | null
     */
    public function delete(string $table, $where = null, $opt = []): ?\PDOStatement
    {
        if ($where instanceof \Application\Parameter) $where = $where->getValue();
        if ($opt instanceof \Application\Parameter) $opt = $opt->getValue();
        if (!is_array($opt)) $opt = [];
        if (empty($where)) {
            // DELETE без условия удалил бы всю таблицу
            trigger_error("Application\PDA::delete(table=$table) условие WHERE не задано!", E_USER_WARNING);
            return null;
        }
        $w = $this->where($where, $opt);
        if (!empty($w)) $w = " WHERE $w";
        $sql = "DELETE FROM $table $w RETURNING *";
        $stmt = $this->prepare($sql, $this->opt);
        $this->bindQueryParams($stmt, $sql, is_array($where) ? $where : [], $opt);

        $this->status = $stmt->execute();
        return $this->status ? $stmt : null;
    }

    /**
     * @function bindQueryParams
     * Привязывает только те параметры, которые реально есть в SQL
     * (лишний bindValue приводит к PDOException "parameter was not defined")
     *
     * @param \PDOStatement $stmt
     * @param string $sql
     * @param array ...$sources
     */
    protected function bindQueryParams(\PDOStatement $stmt, string $sql, array ...$sources): void
    {
        foreach (array_keys(self::queryParams($sql)) as $name) {
            $value = null;
            foreach ($sources as $src) {
                if (array_key_exists($name, $src)) { $value = $src[$name]; break; }
                $alt = str_replace('_', '.', $name);
                if (array_key_exists($alt, $src)) { $value = $src[$alt]; break; }
            }
            $stmt->bindValue(':' . $name, \Application\Parameter::ize($value, \PDO::NULL_EMPTY_STRING | self::OBJECT_STRINGIFY | self::ARRAY_STRINGIFY));
        }
    }

    /**
     * @function upsert
     * CAUTION first stap is insert rise SQLSTATE[23502]: Not null violation: ERROR:  null value in column
     * Not null violation - field must exist in params
     *
     * @param string $table
     * @param array $fields
     * @param array $idx
     * @param array $opt
     * @return \PDOStatement | null
     */
//    public function upsert(string $table, $fields, array $idx = [], $opt = []): ?\PDOStatement
//    {
//        $self = $this;
//        if ($fields instanceof \Application\Parameter) $fields = $fields->getValue();
//        if ($opt instanceof \Application\Parameter) $opt = $opt->getValue();
//        $keys = array_keys($fields);
//
//        $prepare = function (array $keys, array $opt) use(&$self, $table, $idx, $opt): \PDOStatement
//        {
//            $ins = implode(',', array_map(function ($v) { return ':'.str_replace('.','_', $v); }, $keys));
//
//            if (count($idx)) {
//                $where = isset($opt['WHERE']) ? ' WHERE ' . $self->where($opt['WHERE']) : '';
//                $ups = implode(',', array_filter(array_map(function ($v) use($idx) {
//                    return in_array($v, $idx) ? null : $v .' = :'. str_replace('.','_', $v);
//                }, $keys)));
//                $update = ' ON CONFLICT ('.implode(',', $idx).") DO UPDATE SET $ups" . $where;
//            } else {
//                $update = '';
//            }
//
//            $query = "INSERT INTO $table (".implode(',', $keys).") VALUES ($ins)" . $update . " RETURNING *";
//            return $self->prepare($query, $opt['PDO'] ?? $self->opt);
//        };
//
//        $stmt = $prepare($keys, $opt);
//        foreach ($keys as $v) {
//            $stmt->bindValue(':'.str_replace('.','_', $v), \Application\Parameter::ize($fields[$v], \PDO::NULL_EMPTY_STRING | self::OBJECT_STRINGIFY | self::ARRAY_STRINGIFY));
//        }
//        $this->status = $stmt->execute();
//        return $this->status ? $stmt : null;
//    }

    /**
     * @function ObjectId
     *
     * @param $timestamp
     * @param $hostname
     * @param $processId
     * @param $id
     * @return string value. The 12-byte ObjectId value consists of:
     * 4-byte timestamp value, representing the ObjectId’s creation, measured in seconds since the Unix epoch
     * 5-byte random value
     * 3-byte incrementing counter, initialized to a random value
     *
     * @example \Application\PDA::ObjectId(time(), php_uname('n'), getmypid(), $id);
     */
    static function ObjectId($timestamp, $hostname, $processId, $id): string
    {
        // Building binary data.
        $bin = sprintf("%s%s%s%s",
            pack('N', $timestamp),
            substr(md5($hostname), 0, 3),
            pack('n', $processId),
            substr(pack('N', $id), 1, 3)
        );

        // Convert binary to hex.
        $result = '';
        for ($i = 0; $i < 12; $i++) {
            $result .= sprintf("%02x", ord($bin[$i]));
        }

        return $result;
    }

    /**
     * fields_diff
     *
     * @param array | \Application\Parameter $row
     * @param array | \Application\Parameter $idx
     * @return array
     */
    final static function fields_diff($row, $idx, $fields = false): array
    {
        if ($row instanceof \Application\Parameter) $row = $row->getValue();
        if ($idx instanceof \Application\Parameter) $idx = $idx->getValue();
        if ($fields) return array_values(array_diff(array_keys($row), $idx));
        return array_diff_key($row, \Application\Parameter::is_assoc($idx) ? $idx : array_flip($idx));
    }

    /**
     * @function param_wraper
     *
     * @param $v - Value
     * @param $i - Index
     * @param $a - Array
     * @return float|int|string
     */
    final static function param_wraper($v) {
        switch (gettype($v)) {
            case 'object':
                // было: DateTime без '\' (искался Application\DateTime) и date() от объекта
                if ($v instanceof \DateTimeInterface) {
                    $val = "'" . $v->format('Y-m-d H:i:s') . "'" ;
                    break;
                }
            case 'array':
                $val = "'" . self::pg_escape_string((string) json_encode($v, JSON_BIGINT_AS_STRING | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_NUMERIC_CHECK)) . "'";
                break;
            case 'NULL':
                $val = null; // 'null'; // JSON NULL CHECK QOUTER
                break;
            case 'boolean':
                $val = $v ? 1 : 0;
                break;
            case 'float':
            case 'double':
                $val = floatval($v);
                break;
            case 'integer':
                $val = intval($v);
                break;
            case 'string':
            default:
            if ( is_numeric($v) ) {
                $folat = floatval($v); $val = $folat != intval($folat) ? $folat : intval($v);
            } else {
                $val = "'".self::pg_escape_string((string)$v)."'";
            }
        }
        return $val;
    }

    /**
     * @function array2insert
     * Array to Sting for greate sql insert query or vlues pattern
     *
     * @param array $a
     * @param array $fiels
     * @param bool $keys
     * @return string
     */
    final static function array2insert(array $a, array $fiels = [], bool $keys = true):string
    {
        $query = '';
        $ds = \Application\Parameter::is_assoc($a) ? [$a] : $a;

        if ($keys) $query = ' (' . ( count($fiels) ? implode(',', array_keys(array_intersect_key($ds[0], array_flip($fiels)))) : implode(',', array_keys($ds[0]))) . ') ';

        $items = [];
        foreach ($ds as $idx => $row) {
            $items[] ='(' . implode(',', array_map( function ($v) { return \Application\PDA::param_wraper($v);}, array_values(count($fiels) ? array_intersect_key($row, array_flip($fiels)) : $row))) . ')';
        }
        $query .= 'values ' . implode(',', $items);

        return $query;
    }

    /**
     * @function array2update
     *
     * @param array $a - Key Value
     * @return string
     */
    final static function array2update(array $a, array $exclude = []): string
    {
        $p = array_diff_key($a, array_flip($exclude));
        return implode(',', array_map(function ($k, $v) { return "$k = " . \Application\PDA::param_wraper($v); }, array_keys($p), $p));
    }
}

?>