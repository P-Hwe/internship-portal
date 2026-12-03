<?php
declare(strict_types=1);

namespace Tests\Feature;

use CompanyMember;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Browser;
use Tests\Support\FeatureTestCase;
use Tests\Support\Factory;

/** Bugs encontrados na auditoria de dezembro/2026. Cada teste falhava antes da correção. */
final class RegressionTest extends FeatureTestCase
{
    public static function publicArrayParams(): array
    {
        return [['/?busca[]=x'], ['/?ord[]=x'], ['/?tipo[]=x&area[]=y&modalidade[]=z'], ['/?pg[]=2'], ['/?vista[]=lista'], ['/empresas?pg[]=1'], ['/vaga/1?id[]=1']];
    }

    /** Parâmetro de busca enviado como lista (?busca[]=x) derrubava a página com erro 500. */
    #[DataProvider('publicArrayParams')]
    public function testArrayQueryParamsDoNotCrashPublicPages(string $path): void
    {
        self::assertNotSame(500, (new Browser())->get($path)->status);
    }

    public function testArrayQueryParamsDoNotCrashPanels(): void
    {
        $root = Factory::admin();
        $admin = new Browser();
        $admin->loginAdmin($root['email']);
        foreach (['/admin?periodo[]=x', '/admin/desempenho?periodo[]=x', '/admin/vagas?aba[]=x&q[]=x&tipo[]=x&ord[]=x&vista[]=x',
                  '/admin/empresas?aba[]=x&q[]=x', '/admin/atividade?filtro[]=dia&desde[]=x', '/admin/exportar?tipo[]=x&periodo[]=x'] as $path) {
            self::assertNotSame(500, $admin->get($path)->status, $path);
        }
        $c = Factory::company(['email' => 'rh@alfa.test']);
        $company = new Browser();
        $company->loginCompany('rh@alfa.test');
        foreach (['/painel/desempenho?periodo[]=x', '/painel/vagas?aba[]=x&q[]=x', '/painel/convenio/arquivo?via[]=x'] as $path) {
            self::assertNotSame(500, $company->get($path)->status, $path);
        }
    }

    /** A busca da home diferenciava maiúsculas acentuadas e exigia o acento exato. */
    public function testHomeSearchIgnoresCaseAndAccents(): void
    {
        $c = Factory::company(['nome' => 'Construtora Ágil']);
        Factory::job((int) $c['id'], ['titulo' => 'Estágio em Engenharia Civil']);
        foreach (['ESTÁGIO', 'estagio', 'ENGENHARIA', 'construtora agil'] as $term) {
            $html = (new Browser())->get('/?busca=' . rawurlencode($term))->body;
            self::assertStringContainsString('Estágio em Engenharia Civil', $html, "Busca por '$term'");
        }
        self::assertStringNotContainsString('Estágio em Engenharia Civil', (new Browser())->get('/?busca=marketing')->body);
    }

    /** O fputcsv() sem $escape gera aviso de depreciação no PHP 8.4 que saía dentro do arquivo. */
    public function testEveryCsvExportIsCleanForAllTypes(): void
    {
        $root = Factory::admin();
        $c = Factory::company();
        Factory::member((int) $c['id'], CompanyMember::MEMBER);
        Factory::job((int) $c['id']);
        $admin = new Browser();
        $admin->loginAdmin($root['email']);
        foreach (['vagas' => 'Código;Título', 'empresas' => 'CNPJ;"Razão social"', 'usuarios' => 'Empresa;CNPJ;Nome'] as $type => $header) {
            $csv = $admin->get('/admin/exportar?tipo=' . $type)->body;
            self::assertStringStartsWith("\xEF\xBB\xBF" . $header, $csv, $type);
            self::assertStringNotContainsString('Deprecated', $csv, $type);
            self::assertStringNotContainsString('<br />', $csv, $type);
        }
    }
}
