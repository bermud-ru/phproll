<?php // Тест CLI::fork(FORK_INFINITY|FORK_EXCHANGE): php tests/fork_exchange_test.php [builtin|with-socket] (путь к phpsocket для режима with-socket: переменная PHPSOCKET_DIR)

// usage: php fork_test.php [with-socket|builtin]
error_reporting(-1); ini_set('display_errors', 1);
$mode = $argv[1] ?? 'builtin';
spl_autoload_register(function($c) use ($mode){
  $roots = [dirname(__DIR__)] + ($mode === 'with-socket' ? [1 => getenv('PHPSOCKET_DIR') ?: dirname(__DIR__, 2) . '/phpsocket-master'] : []);
  foreach ($roots as $r) { $p = $r.'/'.str_replace('\\','/',$c).'.php'; if (is_file($p)) { require $p; return; } }
});
use Application\CLI;
class T extends CLI {
    public function run() {
        $this->fork(3, CLI::FORK_INFINITY | CLI::FORK_EXCHANGE);
    }
    public function job($io = null): ?int {
        $me = getmypid();
        fwrite($io, "hello from $me\n");          // одно сообщение (с разделителем \n)
        stream_set_timeout($io, 3);
        $got = [];
        $start = microtime(true);
        while (count($got) < 2 && microtime(true) - $start < 3) {   // ждём сообщения двух других воркеров
            $line = fgets($io);
            if ($line === false) break;
            $got[] = trim($line);
        }
        file_put_contents("/tmp/fork_out_$me.txt", json_encode(['me'=>$me,'got'=>$got]));
        return CLI::FORK_COMPLETE;
    }
}
array_map('unlink', glob('/tmp/fork_out_*.txt'));
$t0 = microtime(true);
$t = new T([]);
echo "Socket class: ", class_exists('\Application\Socket') ? 'phpsocket' : 'built-in fallback', "\n";
$t->run();
printf("fork() returned in %.2fs\n", microtime(true) - $t0);
$ok = 0;
foreach (glob('/tmp/fork_out_*.txt') as $f) { $d = json_decode(file_get_contents($f), true); $others = array_filter($d['got'], fn($l) => strpos($l, (string)$d['me']) === false); echo "worker {$d['me']} received ", count($d['got']), " msgs from others: ", count($others) == 2 ? 'OK' : 'FAIL', "\n"; $ok += count($others) == 2; }
echo $ok === 3 ? "RESULT: PASS\n" : "RESULT: FAIL ($ok/3)\n";
