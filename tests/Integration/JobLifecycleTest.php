<?php
declare(strict_types=1);

namespace Tests\Integration;

use Database;
use JobForm;
use Status;
use Tests\Support\DatabaseTestCase;
use Tests\Support\Factory;
use Tests\Support\TestDatabase;
use Vaga;

/** Ciclo de vida da vaga: criação, aprovação, edição (reaprovação), encerramento e rotina diária. */
final class JobLifecycleTest extends DatabaseTestCase
{
    private function newJob(int $companyId, array $form = []): int
    {
        [$data, $errors] = JobForm::validate(Factory::jobForm($form), []);
        self::assertSame([], $errors);
        return Vaga::criar($data, $companyId);
    }

    public function testNewJobWaitsForApprovalAndIsNotPublic(): void
    {
        $c = Factory::company();
        $id = $this->newJob((int) $c['id']);
        $job = Vaga::porId($id);
        self::assertSame(Status::V_AGUARDANDO, $job['status']);
        self::assertMatchesRegularExpression('/^VG-\d{4}-\d{4}$/', $job['codigo']);
        self::assertNull(Vaga::visivelPorId($id));
        self::assertSame([], Vaga::publicas());
        self::assertSame(1, TestDatabase::count('historico', "entidade = 'vaga' AND acao = 'criada' AND entidade_id = :i", ['i' => $id]));
    }

    public function testApprovedJobGoesLiveOnlyForApprovedCompanies(): void
    {
        $c = Factory::company();
        $id = $this->newJob((int) $c['id']);
        self::assertTrue(Vaga::mudarStatus($id, Status::V_APROVADA, null, 'admin', 1));
        self::assertSame([$id], array_column(Vaga::publicas(), 'id'));

        Database::update('empresas', (int) $c['id'], ['status' => Status::E_BLOQUEADA]);
        self::assertSame([], Vaga::publicas(), 'Empresa bloqueada tira as vagas do ar');
        self::assertNull(Vaga::visivelPorId($id));
    }

    public function testInvalidTransitionsAreRefused(): void
    {
        $c = Factory::company();
        $id = $this->newJob((int) $c['id']);
        self::assertFalse(Vaga::mudarStatus($id, Status::V_ENCERRADA, null, 'empresa', 1), 'Não encerra vaga em análise');
        Vaga::mudarStatus($id, Status::V_REJEITADA, 'Faltam dados', 'admin', 1);
        self::assertFalse(Vaga::mudarStatus($id, Status::V_APROVADA, null, 'admin', 1), 'Rejeitada não volta direto para aprovada');
        self::assertSame('Faltam dados', Vaga::porId($id)['motivo']);
    }

    public function testEditingAnApprovedJobSendsItBackToReview(): void
    {
        $c = Factory::company();
        $id = $this->newJob((int) $c['id']);
        Vaga::mudarStatus($id, Status::V_APROVADA, null, 'admin', 1);

        [$data] = JobForm::validate(Factory::jobForm(), [], Vaga::porId($id));
        [$changed] = Vaga::atualizar($id, $data, (int) $c['id']);
        self::assertFalse($changed, 'Salvar sem mudar nada não pede reaprovação');
        self::assertSame(Status::V_APROVADA, Vaga::porId($id)['status']);

        [$data] = JobForm::validate(Factory::jobForm(['titulo' => 'Estágio em Back-end PHP']), [], Vaga::porId($id));
        [$changed, $to] = Vaga::atualizar($id, $data, (int) $c['id']);
        $job = Vaga::porId($id);
        self::assertTrue($changed);
        self::assertSame(Status::V_AGUARDANDO, $to);
        self::assertSame(2, (int) $job['versao']);
        self::assertSame([], Vaga::publicas(), 'Sai do ar até nova aprovação');
    }

    public function testCompanyCannotEditAnotherCompanysJob(): void
    {
        $a = Factory::company();
        $b = Factory::company();
        $id = $this->newJob((int) $a['id']);
        [$data] = JobForm::validate(Factory::jobForm(['titulo' => 'Sequestrada pela B']), []);
        $this->expectException(\RuntimeException::class);
        Vaga::atualizar($id, $data, (int) $b['id']);
    }

    public function testClosedJobCannotBeEdited(): void
    {
        $c = Factory::company();
        $job = Factory::job((int) $c['id'], ['status' => Status::V_ENCERRADA]);
        [$data] = JobForm::validate(Factory::jobForm(), []);
        $this->expectException(\RuntimeException::class);
        Vaga::atualizar((int) $job['id'], $data, (int) $c['id']);
    }

    public function testScheduledJobAppearsOnItsPublicationDate(): void
    {
        $c = Factory::company();
        $job = Factory::job((int) $c['id'], ['data_publicacao' => date('Y-m-d', strtotime('+3 days'))]);
        self::assertSame('agendada', $job['situacao']);
        self::assertSame([], Vaga::publicas());
        Database::update('vagas', (int) $job['id'], ['data_publicacao' => date('Y-m-d')]);
        self::assertCount(1, Vaga::publicas());
    }

    public function testCountsAddUpToTheTotal(): void
    {
        $c = Factory::company();
        foreach ([[], ['status' => Status::V_AGUARDANDO], ['status' => Status::V_REJEITADA], ['status' => Status::V_ENCERRADA],
                  ['data_publicacao' => date('Y-m-d', strtotime('+2 days'))], ['data_publicacao' => '2020-01-01', 'data_limite' => '2020-02-01']] as $o) {
            Factory::job((int) $c['id'], $o);
        }
        $n = Vaga::contagens();
        self::assertSame(6, $n['todas']);
        self::assertSame($n['todas'], $n['aguardando'] + $n['agendada'] + $n['publicada'] + $n['expirada'] + $n['encerrada'] + $n['rejeitada']);
    }

    public function testDailyRoutineOnlyNotifiesAndNeverChangesStatus(): void
    {
        $c = Factory::company();
        $expired = Factory::job((int) $c['id'], ['data_publicacao' => date('Y-m-d', strtotime('-20 days')), 'data_limite' => date('Y-m-d', strtotime('-1 day'))]);
        $ending = Factory::job((int) $c['id'], ['data_limite' => date('Y-m-d', strtotime('+2 days'))]);
        self::assertSame([1, 1], Vaga::rotina());
        self::assertSame([0, 0], Vaga::rotina(), 'Rodar de novo não repete os avisos');
        self::assertSame(Status::V_APROVADA, Vaga::porId((int) $expired['id'])['status']);
        self::assertSame('expirada', Vaga::porId((int) $expired['id'])['situacao']);
        self::assertSame(1, (int) Vaga::porId((int) $ending['id'])['aviso_vencendo']);
    }

    public function testNewAreaIsCreatedOnceIgnoringAccentsAndCase(): void
    {
        [$a] = Vaga::resolverArea(AREA_OUTRA, 'moda sustentável');
        [$b] = Vaga::resolverArea(AREA_OUTRA, 'MODA SUSTENTAVEL');
        self::assertSame('Moda sustentável', $a);
        self::assertSame($a, $b);
        self::assertSame(1, TestDatabase::count('areas', "nome LIKE 'Moda%'"));
        self::assertSame([null, 'Escolha uma área.'], Vaga::resolverArea('Área que não existe', ''));
    }
}
