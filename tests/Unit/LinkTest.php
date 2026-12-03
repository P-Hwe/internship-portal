<?php
declare(strict_types=1);

namespace Tests\Unit;

use Link;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Links externos de empresas e vagas: evita XSS por javascript:, phishing por credenciais e domínios falsos. */
final class LinkTest extends TestCase
{
    public function testAcceptsHttpAndHttps(): void
    {
        self::assertTrue(Link::isValid('https://empresa.com.br/vagas?id=1'));
        self::assertTrue(Link::isValid('http://empresa.com.br'));
    }

    public static function dangerous(): array
    {
        return [
            'javascript:' => ['javascript:alert(1)'],
            'data:' => ['data:text/html,<script>alert(1)</script>'],
            'ftp' => ['ftp://x.com/a'],
            'credenciais na URL' => ['https://user:pw@x.com'],
            'espaço' => ['https://a b.com'],
            'aspas' => ['https://x.com/"onmouseover="alert(1)'],
            'sem domínio de topo' => ['https://localhost'],
            'muito longo' => ['https://x.com/' . str_repeat('a', 250)],
        ];
    }

    #[DataProvider('dangerous')]
    public function testRejectsDangerousOrMalformedLinks(string $url): void
    {
        self::assertFalse(Link::isValid($url));
    }

    public function testPlatformLinksMustBeOnTheRealDomain(): void
    {
        self::assertTrue(Link::isValid('https://empresa.gupy.io/jobs/1', 'gupy'));
        self::assertFalse(Link::isValid('https://evil.com/gupy.io', 'gupy'));
        self::assertFalse(Link::isValid('https://gupy.io.evil.com/x', 'gupy'));
        self::assertTrue(Link::isValid('https://www.linkedin.com/company/x', 'linkedin'));
        self::assertFalse(Link::isValid('https://notlinkedin.com/x', 'linkedin'));
    }

    public function testNormalizeAddsHttpsOnlyWhenSchemeIsMissing(): void
    {
        self::assertSame('https://empresa.com.br', Link::normalize('empresa.com.br'));
        self::assertSame('http://empresa.com.br', Link::normalize('http://empresa.com.br'));
        self::assertSame('javascript:alert(1)', Link::normalize('javascript:alert(1)'), 'normalize não valida: isValid é quem bloqueia');
        self::assertNull(Link::normalize('   '));
    }
}
