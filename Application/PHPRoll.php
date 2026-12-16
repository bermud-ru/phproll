<?php
/**
 * PHPRoll.php
 *
 * @category RIA (Rich Internet Application) / SPA (Single-page Application) Backend
 * @author Андрей Новиков <andrey@novikov.be>
 * @data 23/06/2019
 * @status beta
 * @version 2.1.12b
 * @revision $Id: PHPRoll.php 2.1.1b 2019-06-23 1:04:01Z $
 *
 */

namespace Application;

/**
 * Simple PHP backend script for RIA (Rich Internet Application) / SPA (Single-page Application) frontend
 */

/**
 * Class PHPRoll
 *
 * @package Application
 */
#[\AllowDynamicProperties]
class PHPRoll extends \Application\Request
{
    const FRAMEWORK = 'PHPRoll';
    const VERSION = '2.1.2b';
    // https://developer.mozilla.org/ru/docs/Web/HTTP/Status
    const HTTP_RESPONSE_CODE = [
        100 => 'Continue', 101 => 'Switching Protocol', 102 => 'Processing',
        200 => 'OK', 201 => 'Created', 202 => 'Accepted', 203 => 'Non-Authoritative Information', 204 => 'No Content', 205 => 'Reset Content', 206 => 'Partial Content',
        300 => 'Multiple Choice', 301 => 'Moved Permanently', 302 => 'Found', 303 => 'See Other', 304 => 'Not Modified', 305 => 'Use Proxy', 306 => 'Switch Proxy', 307 => 'Temporary Redirect', 308 => 'Permanent Redirect',
        400 => 'Bad Request', 401 => 'Unauthorized', 402 => 'Payment Required', 403 => 'Forbidden', 404 => 'Not Found', 405 => 'Method Not Allowed', 406 => 'Not Acceptable', 407 => 'Proxy Authentication Required',
        408 => 'Request Timeout', 409 => 'Conflict', 410 => 'Gone', 411 => 'Length Required', 412 => 'Precondition Failed', 413 => 'Request Entity Too Large',
        414 => 'Request-URI Too Long', 415 => 'Unsupported Media Type', 416 => 'Requested Range Not Satisfiable', 417 => 'Expectation Failed',
        500 => 'Internal Server Error', 501 => 'Not Implemented', 502 => 'Bad Gateway', 503 => 'Service Unavailable', 504 => 'Gateway Timeout', 505 => 'HTTP Version Not Supported'
    ];

    public $query_type = '';
    public $ACL = null;
    public $error = [];

    protected $file = null;

    /**
     * Конструктор
     *
     * @param $config данные из файла конфигурации
     */
    public function __construct($params, ?array $header = null)
    {
        parent::__construct($params, $header);
        $this->file = pathinfo(__FILE__, PATHINFO_BASENAME);
        $this->query_type = isset($this->header['Xhr-Version']) ? (($this->header['Content-Type'] ?? '') === 'text/x-template' ? '#': '@') : '';
    }

    /**
     * Маршрутизатор позволяет переопределить обработку урлов
     *
     * @param $params
     * @return mixed
     */
    protected function route(array $opt = [])
    {
        if (isset($opt['route']) && $opt['route'] instanceof \Closure)
            return call_user_func_array($opt['route']->bindTo($this), isset($opt['params']) && is_array($opt['params']) ? array_values($opt['params']) : []);

        return $this->cfg->route($opt);
    }

    /**
     * Получаем значение параменных в запросе
     *
     */
    protected function initParams()
    {
        $type = $_SERVER['CONTENT_TYPE'] ?? '';
        if (strpos($type, 'multipart/form-data') !== FALSE) {
            $params = $_POST;
        } else if (strpos($type, 'json') !== FALSE) {
            $params = json_decode((string) $this->RAWRequet(), true);
            if (!is_array($params)) $params = [];
        } else {
            $params = [];
            mb_parse_str((string) $this->RAWRequet(), $params);
        }

        $this->params = new \Application\Jsonb($params, ['owner'=> $this, 'assoc'=>true, 'mode'=>\Application\Jsonb::JSON_ALWAYS]);
    }

    /**
     * Алгоритм формирования последовательносит шаблонов,
     * использование скрипта мастера $script
     * или если передана строка использовать как название скрипта
     *
     * @param array|string $param
     * @param array $opt
     * @return array|string
     */
    protected function tpl($param, array $opt)
    {
        $ext = $opt['ext'] ?? '.phtml';
        $script = $opt['script'] ?? null;
        $prefix = '';
        $name = [];
        $path = $this->cfg->get('view',__DIR__ . DIRECTORY_SEPARATOR );

        $param = array_values(array_filter(is_array($param) ? $param : [$param], function ($v) {
            // имя шаблона берётся в т.ч. из ключей тела запроса: допустимы только безопасные сегменты (без слэшей, '..', NUL)
            return is_scalar($v) && $v !== '' && $v !== '.' && $v !== '..' && !preg_match('~[\\\\/\x00]|\.\.~', (string) $v);
        }));
        if (!count($param)) return $script !== null ? [$script . $ext] : [];
        if (count($param) ) {
            foreach ($param as $k => $v) {
                $tmpl = $prefix . $v . (str_ends_with((string)$v, $ext) ? '' : $ext);
                if (file_exists($path . $tmpl)) $name[] = $tmpl;
                $prefix .= $v . DIRECTORY_SEPARATOR;
            }
            $uri = implode(DIRECTORY_SEPARATOR, $param);
            if (is_dir($path . DIRECTORY_SEPARATOR . $uri) && file_exists($path . DIRECTORY_SEPARATOR . $uri . DIRECTORY_SEPARATOR . $script . $ext)) {
                $name[] = $uri . DIRECTORY_SEPARATOR . $script . $ext;
            } elseif (strtolower($v) === $script . $ext && file_exists($path . $uri)) {
                return [$uri];
            }
            if ($script && !in_array($script, $param)) array_unshift($name, $script . $ext); elseif ($script !== null) $name[] = $script . $ext;
        }

        return $name;
    }

    /**
     * Получаем название шаблона | последовательности вложенных вдруг в друга шаблонов
     *
     * @param $inc boolean шаблон в шаблоне
     * @return string
     */
    public function getPattern(array $opt)
    {
        switch ($_SERVER['REQUEST_METHOD'] ?? 'GET')
        {
            case 'PUT': case 'POST':
                $p = $this->params instanceof \Application\Jsonb ? $this->params->get() : $this->params;
                $result = $this->tpl(is_array($p) ? key($p) : null, $opt);
                break;
            case 'GET': case 'DELETE': default:
                $result = $this->tpl($this->path, $opt);
        }

        return $result;
    }

    /**
     * Герерация html котента
     *
     * @param $pattern
     * @param array $options
     * @param bool $assoc_index
     * @return false|mixed|null|string
     * @throws ContextException
     */
    public function context($pattern, array &$options = [], &$assoc_index = false, $depth = 0)
    {
        $path = isset($options['path']) ? $options['path'] : $this->cfg->get('view',__DIR__ . DIRECTORY_SEPARATOR );
        $is_set = is_array($pattern);
        $is_assoc = $is_set ? \Application\Parameter::is_assoc($pattern) : false;
        if (!isset($options['include'][$depth])) $options['include'][$depth] = [];

        if ($is_assoc) {
            $bound = range(0, count($pattern) - 1);
            $keys = [];
            foreach ($pattern as $x => $y) {
                $keys[] = $key = isset($bound[$x]) ? $y : $x;
                // Результат вложенного уровня хранится на глубине depth+1 (шаблоны читают его как
                // $include[2]['app.phtml']). Исходный код делал это неявно через `++$depth` в правой части присваивания
                // (индекс слева читается уже ПОСЛЕ инкремента), из-за чего каждый следующий ключ-сосед уезжал ещё глубже.
                $child = $depth + 1;
                $options['include'][$child][$key] = $this->context($y, $options, $x, $child);
            }
            return count($keys) ? $this->context($keys, $options) : null;
        } else {
            $p = array_reverse($is_set ? $pattern : [$pattern]);
        }

        $context = null;
        $count = count($p) - 1;
        foreach ($p as $k => $f) {
            $file = (preg_match('/^\\' . DIRECTORY_SEPARATOR . '.+$/i', $f)) ? $f : $path . $f;

            if (!is_file($file)) {
                $file = ($is_set) && ($k != $count) ? ((!$k) ? (isset($options['404']) ? $path . $options['404'] : null) : null) : (isset($options['404']) ? $path . $options['404'] : null);
            }

            $context = null;
            if ($file && is_file($file)) {
                // Шаблон исполняется в изолированной области видимости: ключи $options
                // (например 'file' в ветке xml) больше не затирают локальные $file/$path метода.
                // require, а не require_once: один и тот же шаблон может понадобиться несколько раз (например, 404)
                $context = (function ($__file, $__options) {
                    $self = $this;
                    extract($__options);
                    ob_start();
                    require($__file);
                    return ob_get_clean();
                })($file, $options);
                if (isset($options['grinder']) && $options['grinder'] instanceof \Closure) {
                    $context = call_user_func_array($options['grinder']->bindTo($this), [$f, $context, $depth, $assoc_index]);
                }
            } else {
                // Transformatin wiews
                if (!$assoc_index && $is_set) throw new \Application\ContextException($this, $f, $options+['code'=>404]);
                else trigger_error("VIEW: $f not found!", E_USER_WARNING);
            }

            if ($assoc_index) {
                if (!isset($options[$assoc_index])) $options[$assoc_index] = [];
                $options[$assoc_index][$f] = $context;
            } else {
                if ($is_set && $k < $count) {
                    $options['include'][$depth][$f] = $context;
                } else {
                    return $context;
                }
            }
        }
        
        return $assoc_index ? $options[$assoc_index] : $context;
    }

    /**
     * @function wring
     *
     * @param array|null $a
     * @param string|null $brench
     * @param bool $build
     * @return array|string|null
     */
    public function wring(?array $a, ?string $brench = null, bool $context = true)
    {
        $res = null;
        if ($a) {
            if ($brench) {
                $recursive = function (&$z, $b, &$r) use (&$recursive) {
                    if (is_array($z)) {
                        if (array_key_exists($b, $z)) $r[] = $z[$b];
                        foreach ($z as &$sub) $recursive($sub, $b, $r);
                    }
                };
                $res = []; $recursive($a, $brench,$res);
                $a = $res;
            }
            if ($context) {
                $res = ''; $counter = 0;
                array_walk_recursive($a, function ($cnx, $key, $counter) use (&$res) {
                    $counter++;  $res .= $cnx;
                }, $counter);
            }
        }

        return $res;
    }

    /**
     * Генерация заголовка ответа и форматирование кода ответа
     * @param $type
     * @param $params
     * @return mixed
     */
    public function response(string $type, $params = null)
    {
        $code = is_array($params) ? ($params['code'] ?? 200) : 200;
        if (array_key_exists($code, \Application\PHPRoll::HTTP_RESPONSE_CODE))  {
            header("HTTP/1.1 {$code} " . \Application\PHPRoll::HTTP_RESPONSE_CODE[$code], false);
        }
        http_response_code(intval($code));
        header('Expires: '. date('r'), false);
        header('X-Powered-By: Roll FW '.\Application\PHPRoll::VERSION,true);
//        header("Content-Security-Policy: default-src *; connect-src *; script-src *; object-src *;", false);
//        header("X-Content-Security-Policy: default-src *; connect-src *; script-src *; object-src *;", false);
//        header("X-Webkit-CSP: default-src *; connect-src *; script-src 'unsafe-inline' 'unsafe-eval' *; object-src *;", false);

        if (isset($_SERVER['HTTP_USER_AGENT']) && strstr($_SERVER['HTTP_USER_AGENT'], 'MSIE') == false) {
            header('Cache-Control: no-cache', false);
            header('Pragma: no-cache', false);
        } else {
            header('Cache-Control: must-revalidate, post-check=0, pre-check=0', false);
            header('Pragma: public', false);
        }

        $context = null;  
        switch ($type)
        {
            case 'websocket':
                header('Access-Control-Max-Age: 0', false);
                header('Sec-WebSocket-Origin:', false);
                header('Sec-WebSocket-Location:', false);
                header('Upgrade: websocket', false);
                header('Connection: Upgrade', false);
                if (!class_exists('\\Application\\WebSocket')) throw new \RuntimeException('Application\\WebSocket class not found!');
                header('Sec-WebSocket-Accept: ' . \Application\WebSocket::accept($this->header['Sec-Websocket-Key'] ?? ''), false);
                if(isset($params['Sec-WebSocket-Protocol']) || isset($this->header['Sec-WebSocket-Protocol']) && !empty($this->header['Sec-WebSocket-Protocol'])) {
                    header('Sec-WebSocket-Protocol: ' . ($params['Sec-WebSocket-Protocol'] ?? $this->header['Sec-WebSocket-Protocol']));
                }
                header('Sec-WebSocket-Version: 13', false);
                $this->set_response_header();
                break;

            case 'json':
                header('Content-Description: json data container');
                header('Content-Type: application/json; charset=utf-8');
                header('Access-Control-Max-Age: 0', false);
                $this->corsHeaders();
                header('Access-Control-Allow-Methods: GET, POST, PUT, PATCH, HEAD, OPTIONS, DELETE', false);
                header('Access-Control-Allow-Headers: Access-Control-Allow-Headers, Origin, Accept, X-Requested-With, Content-Type, Access-Control-Request-Method, Access-Control-Request-Headers, Xhr-Version', false);
                $this->set_response_header();
                
                switch (gettype($params)) {
                    case 'object':
                    case 'array':
                        $context = json_encode($params,JSON_BIGINT_AS_STRING | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_NUMERIC_CHECK);
                        break;
                    case 'string':
                    default:
                        $context = $params;
                }
                break;

            case 'file':
                header('Access-Control-Max-Age: 0', false);
                header('Content-Description: File Transfer');
                header('Content-Transfer-Encoding: binary',false);
                header('Connection: Keep-Alive', false);
                header('Cache-Control: must-revalidate');
                $this->set_response_header();

                if ( is_array($params) && isset($params['file']) && is_resource($params['file']) ) {
                    fseek($params['file'], 0);
                    fpassthru($params['file']);
                    fclose($params['file']);
                    exit;
                }
                break;

            case 'view':
                header('Content-Description: html view');
//                header('Content-Security-Policy: default-src "self"; frame-ancestors "self"');
                header('Strict-Transport-Security: max-age=86400; includeSubDomains');
                header('X-XSS-Protection: 1; mode=block');
                header('X-Content-Type-Options: nosniff');
                header('Content-Type: text/html; charset=utf-8');

                if (!is_array($params)) $params = [];
                $pattern = isset($params['pattern']) ? $params['pattern'] : 'index.phtml';
                if ( $pattern ) {
                    try {
                        $context = $this->context($pattern, $params);
                    } catch (\Application\ContextException $e) {
                        http_response_code(404);
                        $params['error'] = $e->getMessage();
                        $context = $this->context($this->cfg->get('404','404.phtml'), $params);
                    }
                    $this->set_response_header();
                }
                break;

            case 'xml':
            default:
//                header('Content-Description: ' . \Application\PHPRoll::FRAMEWORK . ' '. \Application\PHPRoll::VERSION, false);
                header('Content-Type: text/xml; charset=utf-8');
                header('Access-Control-Allow-Origin: *');
                header('Referer-Policy: origin-when-cross-origin');
                header('Strict-Transport-Security: max-age=86400');
                header('X-XSS-Protection: 1; mode=block');
                header('X-Content-Type-Options: nosniff');
                header('Timing-Allow-Origin: *');
                if (!is_array($params)) $params = [];
                $pattern = $params['file'] ?? $params['pattern'] ?? null;
                if ( $pattern ) {
                    try {
                        $context = $this->context($pattern, $params);
                    } catch (\Application\ContextException $e) {
                        http_response_code(404);
                        $params['error'] = $e->getMessage();
                        $context = $this->context($this->cfg->get('404','404.phtml'), $params);
                    }
                }
                $this->set_response_header();
        }

        return $context;
    }

    /**
     * @function crash
     * Crash handler
     *
     * @param \Throwable $e
     *
     */
    function crash(\Throwable $e){
        error_log(get_class($e) . ': ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
        if ($this->query_type === '@') {
            // XHR-запрос: отвечаем JSON
            echo $this->response('json', ['result' => 'error', 'code' => 500, 'message' => $this->clientMessage($e)]);
            exit;
        } else {
            $is_view = $this->query_type === '#' ? 2 : 1;
            $this->response_header['Action-Status'] = 'SYSTEM ERROR';
            if (!headers_sent()) http_response_code(500);
            \Application\IO::console_error($e, [1=>['<script>','</script>'],2=>['{%','%}'],3=>['<%','%>']][$is_view]);
        }
    }

//    /**
//     * @function exceptionInfo
//     *
//     * @param \Exception $e
//     * @param false|int $is_view
//     *
//     */
//    public function exceptionInfo(\Exception $e, $is_view = 0)
//    {
//
//    }

    /**
     * Сборка и генерация контента
     *
     * @param array $opt
     * @return mixed
     */
    public function run(array $opt=[])
    {
        return $this->route($opt) ?? $this->response('unknown', $opt);
    }
}
?>