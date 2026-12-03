<?php
declare(strict_types=1);

namespace Tests\Integration;

use JobForm;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\DatabaseTestCase;
use Tests\Support\Factory;

/** Validação do formulário de vaga (a mesma usada no painel da empresa). */
final class JobFormTest extends DatabaseTestCase
{
    public function testValidFormProducesStructuredData(): void
    {
        [$data, $errors] = JobForm::validate(Factory::jobForm(), []);
        self::assertSame([], $errors);
        self::assertSame(1800.0, $data['bolsa']);
        self::assertSame(6, $data['carga_horas_dia']);
        self::assertSame('seg,ter,qua,qui,sex', $data['carga_dias']);
        self::assertSame("Cursando ADS\nLógica de programação", $data['requisitos']);
    }

    public static function invalid(): array
    {
        $today = date('Y-m-d');
        return [
            'título curto' => [['titulo' => 'Dev'], 'titulo'],
            'tipo inexistente' => [['tipo' => 'Freela'], 'tipo'],
            'sem requisito' => [['requisitos' => "\n \n"], 'requisitos'],
            'bolsa em texto' => [['bolsa' => 'abc'], 'bolsa'],
            'bolsa zero' => [['bolsa' => '0'], 'bolsa'],
            'horas demais' => [['carga_horas_dia' => '13'], 'carga_horas_dia'],
            'nenhum dia' => [['dias' => []], 'dias'],
            'dia inválido' => [['dias' => ['domingo']], 'dias'],
            'turno inválido' => [['carga_turno' => 'madrugada'], 'carga_turno'],
            'publicação no passado' => [['data_publicacao' => date('Y-m-d', strtotime('-1 day'))], 'data_publicacao'],
            'fim igual ao início' => [['data_limite' => $today], 'data_limite'],
            'mais de um ano' => [['data_limite' => date('Y-m-d', strtotime('+400 days'))], 'data_limite'],
            'data impossível' => [['data_limite' => '2026-02-30'], 'data_limite'],
            'link javascript' => [['link_candidatura' => 'javascript:alert(1)', 'link_plataforma' => 'outro'], 'link_candidatura'],
            'gupy fora do gupy.io' => [['link_candidatura' => 'https://evil.example/x', 'link_plataforma' => 'gupy'], 'link_candidatura'],
            'link sem plataforma' => [['link_candidatura' => 'https://empresa.test/vaga', 'link_plataforma' => ''], 'link_plataforma'],
            'sem e-mail nem link' => [['contato' => ''], 'contato'],
            'e-mail inválido' => [['contato' => 'nao-e-email'], 'contato'],
            'outra área sem nome' => [['area' => AREA_OUTRA, 'area_outra' => ''], 'area'],
        ];
    }

    #[DataProvider('invalid')]
    public function testInvalidFieldIsReported(array $override, string $field): void
    {
        [, $errors] = JobForm::validate(Factory::jobForm($override), []);
        self::assertArrayHasKey($field, $errors);
    }

    public function testSalaryModes(): void
    {
        [$d] = JobForm::validate(Factory::jobForm(['remuneracao_tipo' => 'combinar', 'bolsa' => '']), []);
        self::assertNull($d['bolsa'], 'A combinar');
        [$d] = JobForm::validate(Factory::jobForm(['remuneracao_tipo' => 'ocultar', 'bolsa' => '']), []);
        self::assertSame(0, $d['bolsa'], 'A divulgar');
    }

    public function testEditingKeepsAPastPublicationDate(): void
    {
        $c = Factory::company();
        $job = Factory::job((int) $c['id'], ['data_publicacao' => date('Y-m-d', strtotime('-5 days'))]);
        [, $errors] = JobForm::validate(Factory::jobForm(['data_publicacao' => $job['data_publicacao']]), [], $job);
        self::assertArrayNotHasKey('data_publicacao', $errors);
    }
}
