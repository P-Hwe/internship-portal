<?php
declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Router;

final class RouterTest extends TestCase
{
    public function testEveryRouteResolvesBackToItself(): void
    {
        foreach (Router::ROUTES as $route => $template) {
            $params = str_contains($template, '{id}') ? ['id' => 42] : [];
            $path = Router::caminho($route, $params);
            self::assertNotNull($path, "Rota $route sem caminho");
            [$resolved, $resolvedParams] = Router::resolver($path);
            self::assertSame($route, $resolved, "O caminho /$path abriu $resolved em vez de $route");
            if (str_contains($template, '{id}')) self::assertSame(['id' => '42'], $resolvedParams);
        }
    }

    public function testEveryRouteExistsInTheFrontController(): void
    {
        $index = (string) file_get_contents(ROOT_PATH . '/index.php');
        foreach (array_keys(Router::ROUTES) as $route) {
            self::assertStringContainsString("'$route'", $index, "Rota $route não está em index.php");
        }
    }

    public function testIdMustBeNumeric(): void
    {
        $params = ['id' => '1 OR 1=1'];
        self::assertNull(Router::caminho('vaga', $params));
        self::assertNull(Router::resolver('vaga/abc'));
        self::assertNull(Router::resolver('vaga/1/../../admin'));
    }

    public function testExtraParamsStayInTheQueryString(): void
    {
        $params = ['id' => 7, 'pg' => 2];
        self::assertSame('admin/vagas/7', Router::caminho('admin-vaga', $params));
        self::assertSame(['pg' => 2], $params, 'O id sai dos parâmetros; o resto vira ?pg=2');
    }

    public function testUnknownPathIsNotFound(): void
    {
        self::assertNull(Router::resolver('nao-existe'));
        self::assertSame(['home', []], Router::resolver(''));
    }
}
