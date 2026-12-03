<?php
declare(strict_types=1);

namespace Tests\Support;

/** Sobe o servidor embutido do PHP (php -S + router.php) uma vez por execução da suíte. */
final class Server
{
    public const HOST = '127.0.0.1';
    public const PORT = 8765;
    /** @var resource|null */
    private static $process = null;

    public static function url(): string
    {
        return 'http://' . self::HOST . ':' . self::PORT;
    }

    public static function start(): void
    {
        if (self::$process) return;
        $cmd = [PHP_BINARY];
        if ($ini = php_ini_loaded_file()) array_push($cmd, '-c', $ini);
        array_push($cmd, '-S', self::HOST . ':' . self::PORT, 'router.php');
        $log = sys_get_temp_dir() . '/estagia-test-server.log';
        $proc = proc_open($cmd, [0 => ['pipe', 'r'], 1 => ['file', $log, 'a'], 2 => ['file', $log, 'a']], $pipes, ROOT_PATH, getenv());
        if (!is_resource($proc)) throw new \RuntimeException('Não foi possível iniciar o servidor de testes.');
        self::$process = $proc;
        register_shutdown_function([self::class, 'stop']);
        for ($i = 0; $i < 100; $i++) {
            $s = @fsockopen(self::HOST, self::PORT, $errno, $errstr, 0.2);
            if ($s) { fclose($s); return; }
            usleep(100000);
        }
        throw new \RuntimeException('O servidor de testes não respondeu. Veja ' . $log);
    }

    public static function stop(): void
    {
        if (self::$process) {
            proc_terminate(self::$process);
            proc_close(self::$process);
            self::$process = null;
        }
    }
}
