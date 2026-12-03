<?php
declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Vaga;

/** Regras de vaga que não dependem do banco. */
final class JobRulesTest extends TestCase
{
    public function testWorkloadText(): void
    {
        self::assertSame('6h/dia · Seg a Sex · Manhã', Vaga::cargaTexto(6, 'seg,ter,qua,qui,sex', 'manha'));
        self::assertSame('4h/dia · Seg, Qua · Tarde', Vaga::cargaTexto(4, 'qua,seg', 'tarde'), 'Dias saem na ordem da semana');
        self::assertSame('Seg, Ter', Vaga::cargaTexto(null, 'seg,ter', null), 'Dois dias seguidos não viram intervalo');
        self::assertSame('5h/dia', Vaga::cargaTexto(5, 'xyz', 'turno-inexistente'), 'Valores desconhecidos são ignorados');
    }

    public function testListNormalizationRemovesDuplicatesAndLimitsSize(): void
    {
        self::assertSame("PHP\nGit", Vaga::normalizarLista("PHP\n\nphp\n Git \nPHP"));
        $many = implode("\n", array_map(fn($i) => "Item $i", range(1, 30)));
        self::assertCount(20, explode("\n", Vaga::normalizarLista($many)));
        self::assertSame(120, mb_strlen(Vaga::normalizarLista(str_repeat('á', 300))));
    }

    /** Base de uma vaga aprovada como vem do banco (listas já quebradas em linhas). */
    private function current(): array
    {
        return [
            'titulo' => 'Estágio TI', 'tipo' => 'Estágio', 'area' => 'TI', 'modalidade' => 'Remoto', 'local' => 'SP', 'bolsa' => '9000.00',
            'carga_horas_dia' => 6, 'carga_dias' => 'seg,ter', 'carga_turno' => 'manha', 'descricao' => "Linha 1\nLinha 2",
            'atividades' => [], 'requisitos' => ['ADS', 'Git'], 'requisitos_desejaveis' => [], 'beneficios' => [],
            'data_publicacao' => '2026-01-01', 'data_limite' => '2026-02-01', 'contato' => 'a@b.com', 'imagem' => null,
            'link_site' => null, 'link_linkedin' => null, 'link_candidatura' => null, 'link_plataforma' => null,
        ];
    }

    private function asSubmitted(array $over = []): array
    {
        $c = $this->current();
        return $over + ['requisitos' => "ADS\nGit", 'atividades' => '', 'requisitos_desejaveis' => '', 'beneficios' => '', 'bolsa' => 9000] + $c;
    }

    public function testUnchangedFormIsNotAChange(): void
    {
        self::assertSame([], Vaga::camposAlterados($this->current(), $this->asSubmitted()));
    }

    public function testBrowserLineEndingsAreNotAChange(): void
    {
        self::assertSame([], Vaga::camposAlterados($this->current(), $this->asSubmitted(['descricao' => "Linha 1\r\nLinha 2", 'requisitos' => "ADS\r\nGit"])));
    }

    public function testRealChangesAreDetected(): void
    {
        $diff = Vaga::camposAlterados($this->current(), $this->asSubmitted(['titulo' => 'Estágio Dev', 'bolsa' => 9500]));
        self::assertSame(['titulo', 'bolsa'], $diff);
    }
}
