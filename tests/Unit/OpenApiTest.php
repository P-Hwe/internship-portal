<?php
declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Router;

/** O Swagger (docs/api/openapi.yaml) precisa descrever todas as rotas e só as que existem. */
final class OpenApiTest extends TestCase
{
    /** @return array<string, list<string>> caminho => nomes de rota (x-rota) declarados nele */
    private static function caminhos(): array
    {
        $yaml = str_replace("\r\n", "\n", (string) file_get_contents(ROOT_PATH . '/docs/api/openapi.yaml'));
        preg_match('/^paths:\n(.*?)^components:/ms', $yaml, $m);
        $paths = [];
        $atual = null;
        foreach (explode("\n", $m[1] ?? '') as $linha) {
            if (preg_match('#^  (/[^:]*):\s*$#', $linha, $p)) {
                $atual = $p[1];
                $paths[$atual] = [];
            } elseif ($atual && preg_match('/^\s+x-rota:\s*(\S+)/', $linha, $r)) {
                $paths[$atual][] = $r[1];
            }
        }
        return $paths;
    }

    public function testEveryRouteIsDocumentedWithItsPathAndName(): void
    {
        $paths = self::caminhos();
        foreach (Router::ROUTES as $route => $template) {
            $path = '/' . $template;
            self::assertArrayHasKey($path, $paths, "Rota $route ($path) não está no openapi.yaml");
            self::assertNotEmpty($paths[$path], "Caminho $path sem x-rota");
            self::assertSame([$route], array_values(array_unique($paths[$path])), "x-rota errado em $path");
        }
    }

    public function testNoUndocumentedOrStalePaths(): void
    {
        $esperados = array_map(fn($t) => '/' . $t, array_values(Router::ROUTES));
        self::assertEqualsCanonicalizing($esperados, array_keys(self::caminhos()));
    }

    public function testEveryControllerActionInIndexIsARoute(): void
    {
        preg_match_all("/^\s*'([a-z-]+)'\s*=>\s*\['\w+Controller'/m", (string) file_get_contents(ROOT_PATH . '/index.php'), $m);
        self::assertEqualsCanonicalizing(array_keys(Router::ROUTES), $m[1]);
    }
}
