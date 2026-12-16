# PHPRoll — отчёт об исправлениях

Проверено на PHP 8.3 (E_ALL): `php -l` по всем файлам, запуск через встроенный сервер, точечные тесты.
До исправлений любой HTTP-запрос завершался `ArgumentCountError` (см. п. 1).

## Критические (приложение не работало)
1. **config.php** — замыкание `route` объявлено как `function($owner, $path)`, а вызывается `$this->cfg->route($opt)` с одним аргументом → `ArgumentCountError` на каждом запросе. Теперь `function(array $opt = [])` и по умолчанию рендерит `index.phtml` + вложенный шаблон по URL.
2. **Request/PHPRoll** — `#[AllowDynamicProperties]` без `\` внутри namespace указывает на несуществующий `Application\AllowDynamicProperties`, атрибут не действовал (PHP 8.2+: deprecation на динамических свойствах).
3. **Request** — свойство `$path` не заполнялось (код был закомментирован), из-за чего не работал выбор шаблона по URL.
4. **PHPRoll::context()** — `require_once` (повторно шаблон не выводился, например 404), `extract($options)` затирал локальную `$file` (ветка `xml` с ключом `file`), `++$depth` в цикле увеличивал глубину для каждого соседа, `$context` мог быть не определён. Шаблоны теперь исполняются в изолированной области видимости.
5. **Grinder/route-колбэки** вызывались через `call_user_func_array` со строковыми ключами — в PHP 8 это именованные аргументы → `Error: Unknown named parameter`.
6. **Jsonb** — в строгом режиме `get('key', $default)` бросал исключение вместо возврата значения по умолчанию (ломал `cfg->get('404', ...)`, `cfg->get('view', ...)`); `getParam` падал с TypeError на скалярах; `__sleep()` и `__debugInfo()` возвращали данные вместо списка свойств/массива; итерация по объекту через `reset()/next()` устарела в 8.1; `count()` для объектов всегда 0.
7. **CLI** — `new \Application\Socket()` (класса нет в репозитории) вызывался всегда → `fork()` падал; `launcher(int $opt = …, $timeout)` — необязательный параметр перед обязательным.

## Ошибки логики
- **PDA::where()** — `$vals[$k] ?? $source = [$k]` (присваивание вместо `$source[$k]`) в трёх местах: значения из `$source` никогда не использовались.
- **PDA::where()** — оператор `$^` с непустым значением генерировал SQL `x $^ :x`; `=<` (нет в PostgreSQL) → `<=`; `<=`/`<>` раньше молча заменялись на `=`.
- **PDA::addPrefix()** — результат `str_replace()` терялся, переменная `$v` затиралась.
- **PDA::insert()** (пакетная вставка) — `if ($returning) $returning[] = …` никогда не выполнялось, результат всегда пустой.
- **PDA::update()/delete()** — привязывались лишние параметры (PDOException «parameter was not defined»), `update()` без `$where` падал с TypeError.
- **PDA::param_wraper()** — `DateTime` без `\` (искался `Application\DateTime`) и `date()` от объекта.
- **PDA::query()** — `:id` портил `:id2`, `null` подставлялся пустой строкой (`WHERE x = `).
- **Parameter** — валидатор `float` без ограничителей (`Unknown modifier '?'`, любые дробные числа невалидны); строка `"0"` превращалась в `null`; `is_assoc([])` возвращал `true`; значение по умолчанию `'date'`/`'time'` вызывалось как функция (`bindTo() on string`); `?array`/`?json` не обрабатывались в `getValue()`; побитовые операции с массивом опций.
- **IO** — `decrypt()` разбирал ключ иначе, чем `crypt()` (не-ASCII ключи не расшифровывались); `replace()` падал при `$d = null` и использовал by-ref callback в `array_map`; `rest()` — ошибка при отсутствии заголовков ответа, пустой ответ считался ошибкой, регистр метода; `csv_open([])`, `file_stream()` без расширения; `unserialize()` с не-объектом JSON; `syslog()` без перевода строки.
- **CLI** — `error_log(msg, E_USER_WARNING)`; сравнение массива со строкой в `crontab()` (переустановка при каждом запуске); `exec()` проверялся по выводу, а не по коду возврата; `pcntl_wifexited() !== 0` всегда истинно; `global $argv` вне CLI.
- **Request::getallheaders()** (fallback) — `CONTENT_TYPE` превращался в `Nt-Type`; `initParams()` без `urldecode` и с Undefined index для параметров без `=`.
- **PHPRoll** — Undefined index `CONTENT_TYPE`/`Content-Type`; `$params['code']` на объекте → Error; неверный JSON в теле → `null` вместо массива; `crash()` проверял `is_a($this, 'View')` (всегда false).

## Безопасность
- **SQL-инъекция**: `limit`/`offset`/`page` из запроса подставлялись в SQL как есть (`5; DROP TABLE x`). Теперь `intval`.
- **SQL-инъекция**: строки в `query()` экранировались `addslashes()`, что не работает для PostgreSQL (`standard_conforming_strings`). Теперь удвоение кавычек.
- **Path traversal**: `extra/file.php` отдавал любой файл (`name=../../config.php`); сегменты `..` в URL при выборе шаблона.
- **XSS**: заголовок `Host` выводился в `index.phtml` без экранирования.
- `delete()` без условия теперь отказывается удалять всю таблицу.
- `IO::uuid()` — `random_int` вместо `mt_rand`.

## Шаблоны и фронтенд
- `index.phtml` — неопределённые `$self`, `$error`, `$json`; внутри heredoc были «PHP-комментарии» `<?php /* … */ ?>`, которые выводились в HTML как текст.
- `login.tmpl` — поле пароля заполнялось email-ом.
- Иконки с длинным тире `–` в именах распаковывались как `#U2013…` и не находились по `manifest.json` → переименованы в ASCII (`apple-touch-icon-180x180.png`).
- Опечатки в 403/404.

## Установка
- `post-install`: синтаксический мусор `'Darwin').`; `jq '... // "$dm"'` — переменная в одинарных кавычках не подставлялась; nginx искал `nginx.crt`, а скрипт создаёт `$DOMAIN.crt`; опечатка `$app_botstrap`; `md5` → `sha256` (OpenSSL 3).
- `post-update`: `jq` без `-r` давал значения в кавычках.
- `composer.json`: добавлен `ext-pdo_pgsql`, в `suggest` — `pcntl`/`posix`.

## Что осталось на усмотрение автора
- Классы `Application\WebSocket`, `Application\Socket`, `Application\Helper` отсутствуют — теперь при обращении выдаётся понятная ошибка вместо фатальной.
- `composer.json` запускает `vendor/bermud-ru/jsroll/post-install`, но пакет `jsroll` не указан в `require`.
- `Parameter::ize()` превращает числовые строки в числа (`"007"` → `7`) — потеря ведущих нулей у телефонов/индексов; не менял, т.к. это заложено в дизайн.

## Дополнение (второй проход, вместе с phpsocket/phprest/dashboard)
- **Jsonb**: добавлены `__isset`/`__unset` — без них `$jsonb->key ?? $default` и `isset()` всегда давали «нет значения» (в dashboard вкладка из `$this->params->tab ?? 1` никогда не читалась; в `Rest::arguments` параметры уровня метода игнорировались).
- **CLI::fork()**: `Application\Socket` берётся из пакета phpsocket, а без него используется встроенный минимальный вариант (раньше — фатальная ошибка на несуществующем классе). Для `FORK_EXCHANGE`: ожидание только чтения вместо `$write` (100% CPU), рассылка только целых сообщений (разделитель `"\n"`, настраивается `$exchange_delimiter`), обнаружение завершения потомков по EOF. Для `FORK_INFINITY`: блокирующее ожидание потомков вместо пустого цикла на 100% CPU, перезапуск упавших воркеров, учёт кода выхода `FORK_COMPLETE`, выход из цикла после завершения всех потомков. Потомок закрывает унаследованные сокеты соседей (иначе EOF не приходил), обработчики сигналов ставятся без `SA_RESTART` (иначе SIGHUP/SIGTERM не прерывали `pcntl_wait`).
- **PHPRoll::context()**: сохранена совместимость с шаблонами, читающими `$include[2]['app.phtml']` (результат вложенного уровня хранится на глубине `depth+1`), но без «ползущей» глубины для соседних ключей.
- Невалидный заголовок `Content-Encoding: utf-8` удалён; `Content-Type: application/json; charset=utf-8` без хвостового `;`.
- `tests/fork_exchange_test.php` — проверка обмена сообщениями между воркерами.


## Раунд 3 (аудит dashboard-web)

- `PDA::where()`: значения операторов `[]`, `&`, `&^` больше не подставляются в SQL сырыми (SQL-инъекция); добавлен `PDA::sqlLiteral()`. Оператор `++` остаётся raw по замыслу (задокументировано).
- `PDA::__construct()` принимает массив `['dsn','username','passwd','PDO']`: пароль не попадает в DSN (символы `; ' {` его не ломают).
- `Request::clientMessage()`: в prod клиент получает общий текст ошибки, настоящий — только при `APPLICATION_ENV` dev/test или `cfg debug`.
- `Request::corsOrigin()/corsHeaders()`: конфиг `cors` (`'*'` по умолчанию, строка или список origin); `Allow-Credentials` только для конкретного origin.
- `PHPRoll::tpl()`: имена шаблонов без `/`, `\`, `..`, NUL (имя берётся в т.ч. из ключей тела POST/PUT).
- `PHPRoll::$error` объявлено (ошибка БД во `View` больше не маскируется «property not found»).
- `tests/fork_exchange_test.php`: пути относительные (`PHPSOCKET_DIR` для режима with-socket).

## Раунд 4 (нагрузочные тесты)

- `PDA::queryParams()` игнорирует строковые литералы и приведения типов (`::text`): раньше ложно находил параметр `:text`.
- `PDA::stmt()` с пустым набором параметров выполняет запрос как обычно (после правки `is_assoc([])` он молча пропускался).
- Добавлен стенд нагрузочных тестов `bench/` (ab, pgbench, микробенчмарк ядра).
