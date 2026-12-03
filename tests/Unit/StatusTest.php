<?php
declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Status;

/** Máquinas de estado de vaga e empresa e a situação calculada pelas datas. */
final class StatusTest extends TestCase
{
    public static function jobTransitions(): array
    {
        $all = [Status::V_AGUARDANDO, Status::V_APROVADA, Status::V_REJEITADA, Status::V_ENCERRADA];
        $allowed = [
            Status::V_AGUARDANDO . '>' . Status::V_APROVADA, Status::V_AGUARDANDO . '>' . Status::V_REJEITADA,
            Status::V_APROVADA . '>' . Status::V_ENCERRADA, Status::V_APROVADA . '>' . Status::V_AGUARDANDO,
            Status::V_REJEITADA . '>' . Status::V_AGUARDANDO,
        ];
        $cases = [];
        foreach ($all as $from) foreach ($all as $to) $cases["$from > $to"] = [$from, $to, in_array("$from>$to", $allowed, true)];
        return $cases;
    }

    #[DataProvider('jobTransitions')]
    public function testJobTransitionMatrix(string $from, string $to, bool $expected): void
    {
        self::assertSame($expected, Status::vagaPode($from, $to));
    }

    public static function companyTransitions(): array
    {
        $all = [Status::E_PENDENTE, Status::E_APROVADA, Status::E_REPROVADA, Status::E_BLOQUEADA, Status::E_ENCERRADA];
        $allowed = ['pendente>aprovada', 'pendente>reprovada', 'aprovada>bloqueada', 'bloqueada>aprovada', 'reprovada>pendente'];
        $cases = [];
        foreach ($all as $from) foreach ($all as $to) $cases["$from > $to"] = [$from, $to, in_array("$from>$to", $allowed, true)];
        return $cases;
    }

    #[DataProvider('companyTransitions')]
    public function testCompanyTransitionMatrix(string $from, string $to, bool $expected): void
    {
        self::assertSame($expected, Status::empresaPode($from, $to));
    }

    public function testApprovedJobSituationComesFromDates(): void
    {
        $today = '2026-06-15';
        $job = fn(string $pub, string $end) => ['status' => Status::V_APROVADA, 'data_publicacao' => $pub, 'data_limite' => $end];
        self::assertSame('agendada', Status::situacaoVaga($job('2026-06-16', '2026-07-01'), $today));
        self::assertSame('publicada', Status::situacaoVaga($job('2026-06-15', '2026-06-15'), $today), 'Último dia ainda está no ar');
        self::assertSame('expirada', Status::situacaoVaga($job('2026-06-01', '2026-06-14'), $today));
    }

    public function testPersistedStatesWinOverDates(): void
    {
        $base = ['data_publicacao' => '2000-01-01', 'data_limite' => '2999-01-01'];
        self::assertSame('aguardando', Status::situacaoVaga(['status' => Status::V_AGUARDANDO] + $base));
        self::assertSame('rejeitada', Status::situacaoVaga(['status' => Status::V_REJEITADA] + $base));
        self::assertSame('encerrada', Status::situacaoVaga(['status' => Status::V_ENCERRADA] + $base));
    }

    public function testEverySituationHasLabelAndSqlFilter(): void
    {
        foreach (Status::SITUACOES as $s) {
            self::assertNotSame($s, Status::rotuloSituacao($s), "Situação $s sem rótulo");
            [$sql] = Status::sqlSituacao($s);
            self::assertNotSame('1 = 1', $sql, "Situação $s sem filtro SQL");
        }
    }
}
