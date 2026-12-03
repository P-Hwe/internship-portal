<?php
declare(strict_types=1);

namespace Tests\Feature;

use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Browser;
use Tests\Support\FeatureTestCase;
use Tests\Support\Factory;

/** Proteções de borda: arquivos privados, cabeçalhos, CSRF e entradas malformadas. */
final class SecurityTest extends FeatureTestCase
{
    public static function privatePaths(): array
    {
        return [
            ['/.env'], ['/.env.example'], ['/.git/config'], ['/config.php'], ['/composer.json'], ['/composer.lock'],
            ['/database/seed.php'], ['/database/demo.php'], ['/database/mysql.sql'], ['/storage/erro.log'],
            ['/app/Auth.php'], ['/Models/Company.php'], ['/vendor/autoload.php'], ['/tests/bootstrap.php'],
            ['/docs/README.md'], ['/cron/rotina.php'], ['/phpunit.xml.dist'], ['/README.md'],
        ];
    }

    #[DataProvider('privatePaths')]
    public function testPrivateFilesAreNotServed(string $path): void
    {
        $res = (new Browser())->get($path);
        self::assertContains($res->status, [403, 404], "$path respondeu {$res->status}");
        self::assertStringNotContainsString('DB_PASSWORD', $res->body);
        self::assertStringNotContainsString('<?php', $res->body);
    }

    public function testSecurityHeaders(): void
    {
        $res = (new Browser())->get('/admin/login');
        self::assertSame('SAMEORIGIN', $res->header('x-frame-options'));
        self::assertSame('nosniff', $res->header('x-content-type-options'));
        self::assertStringContainsString("frame-ancestors 'self'", (string) $res->header('content-security-policy'));
        self::assertStringContainsString("object-src 'none'", (string) $res->header('content-security-policy'));
    }

    public function testSessionCookieIsHttpOnly(): void
    {
        $b = new Browser();
        $ch = curl_init(\Tests\Support\Server::url() . '/empresa/login');
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true]);
        $raw = (string) curl_exec($ch);
        self::assertMatchesRegularExpression('/Set-Cookie: vagas_sid=[^;]+;.*HttpOnly/i', $raw);
        self::assertMatchesRegularExpression('/Set-Cookie: vagas_sid=[^;]+;.*SameSite=Lax/i', $raw);
    }

    public function testPostWithoutCsrfIsRejected(): void
    {
        $company = Factory::company(['email' => 'rh@alfa.test']);
        $res = (new Browser())->postRaw('/empresa/login', ['email' => 'rh@alfa.test', 'senha' => Factory::PASSWORD]);
        self::assertSame(419, $res->status);
        $res = (new Browser())->postRaw('/empresa/login', ['_csrf' => str_repeat('a', 64), 'email' => 'rh@alfa.test', 'senha' => Factory::PASSWORD]);
        self::assertSame(419, $res->status, 'Token inventado também é recusado');
        self::assertNull($this->row('empresas', (int) $company['id'])['ultimo_acesso']);
    }

    public function testSqlInjectionAttemptsAreHarmless(): void
    {
        $admin = Factory::admin();
        $b = new Browser();
        $b->loginAdmin($admin['email']);
        $c = Factory::company();
        Factory::job((int) $c['id']);
        self::assertSame(200, $b->get('/admin/vagas?q=' . rawurlencode("'; DROP TABLE vagas; --") . '&ord=' . rawurlencode('x;DROP'))->status);
        self::assertSame(200, (new Browser())->get('/?busca=' . rawurlencode("' OR 1=1 --"))->status);
        self::assertSame(1, (int) \Database::val('SELECT COUNT(*) FROM vagas'));
    }

    public function testMalformedIdsReturnNotFound(): void
    {
        foreach (['/vaga/999999', '/vaga/abc', '/?p=vaga&id=1%27', '/?p=vaga&id=-1'] as $path) {
            self::assertContains((new Browser())->get($path)->status, [404, 410], $path);
        }
    }

    public function testStoredXssIsEscaped(): void
    {
        $c = Factory::company(['nome' => '<script>alert(1)</script>Empresa']);
        $job = Factory::job((int) $c['id'], ['titulo' => '<img src=x onerror=alert(1)> Vaga']);
        $html = (new Browser())->get('/vaga/' . $job['id'])->body;
        self::assertStringNotContainsString('<script>alert(1)', $html);
        self::assertStringNotContainsString('<img src=x onerror', $html);
        self::assertStringContainsString('&lt;img src=x onerror=alert(1)&gt;', $html);
    }

    public function testExternalRedirectOnlyUsesTheSavedLink(): void
    {
        $c = Factory::company(['site' => 'https://alfa.example']);
        $html = (new Browser())->get('/externo/' . $c['id'] . '?url=https://evil.example')->body;
        self::assertStringContainsString('https://alfa.example', $html);
        self::assertStringNotContainsString('evil.example', $html);
    }
}
