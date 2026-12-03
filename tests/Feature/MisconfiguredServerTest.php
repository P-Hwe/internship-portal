<?php
declare(strict_types=1);

namespace Tests\Feature;

use Tests\Support\DatabaseTestCase;
use Tests\Support\Factory;

/**
 * Defesa em profundidade: se o .htaccess deixar de valer (AllowOverride desligado, troca de servidor),
 * os scripts de manutenção em database/ e cron/ não podem rodar pela web.
 * Sobe um php -S SEM o router.php, como um servidor que serve qualquer .php.
 */
final class MisconfiguredServerTest extends DatabaseTestCase
{
    private const PORT = 8766;
    /** @var resource|null */
    private static $proc = null;

    public static function setUpBeforeClass(): void
    {
        $cmd = [PHP_BINARY];
        if ($ini = php_ini_loaded_file()) array_push($cmd, '-c', $ini);
        array_push($cmd, '-S', '127.0.0.1:' . self::PORT, '-t', ROOT_PATH);
        $log = sys_get_temp_dir() . '/estagia-test-raw.log';
        self::$proc = proc_open($cmd, [0 => ['pipe', 'r'], 1 => ['file', $log, 'a'], 2 => ['file', $log, 'a']], $pipes, ROOT_PATH, getenv());
        for ($i = 0; $i < 100; $i++) {
            if ($s = @fsockopen('127.0.0.1', self::PORT, $e, $m, 0.2)) { fclose($s); return; }
            usleep(100000);
        }
    }

    public static function tearDownAfterClass(): void
    {
        if (self::$proc) { proc_terminate(self::$proc); proc_close(self::$proc); }
    }

    private function fetch(string $path): array
    {
        $ch = curl_init('http://127.0.0.1:' . self::PORT . $path);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30]);
        $body = (string) curl_exec($ch);
        return [(int) curl_getinfo($ch, CURLINFO_HTTP_CODE), $body];
    }

    public function testSeedDoesNotRunOverHttp(): void
    {
        [$code, $body] = $this->fetch('/database/seed.php');
        self::assertSame(404, $code);
        self::assertStringNotContainsString('Senha provisória', $body);
        self::assertSame(0, (int) \Database::val('SELECT COUNT(*) FROM admins'), 'Nenhum administrador criado pela web');
    }

    public function testDemoDataDoesNotRunOverHttp(): void
    {
        [$code] = $this->fetch('/database/demo.php');
        self::assertSame(404, $code);
        self::assertSame(0, (int) \Database::val('SELECT COUNT(*) FROM empresas'));
    }

    public function testOtherMaintenanceScriptsDoNotRunOverHttp(): void
    {
        Factory::admin();
        foreach (['/database/migrate.php?down', '/database/gerar_sql.php', '/database/schema.php', '/cron/rotina.php'] as $path) {
            [$code, $body] = $this->fetch($path);
            self::assertContains($code, [403, 404], $path);
            self::assertStringNotContainsString('CREATE TABLE', $body, $path);
        }
        self::assertGreaterThan(5, (int) \Database::val('SELECT COUNT(*) FROM migracoes'), 'Nenhuma migration foi desfeita');
    }
}
