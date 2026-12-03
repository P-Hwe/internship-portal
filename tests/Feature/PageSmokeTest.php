<?php
declare(strict_types=1);

namespace Tests\Feature;

use CompanyMember;
use Database;
use Notifier;
use Status;
use Tests\Support\Browser;
use Tests\Support\FeatureTestCase;
use Tests\Support\Factory;
use Tests\Support\Response;

/** Abre todas as telas com dados reais e falha em qualquer erro, aviso ou depreciação do PHP. */
final class PageSmokeTest extends FeatureTestCase
{
    private static function assertCleanPage(Response $res, string $path): void
    {
        self::assertSame(200, $res->status, "$path respondeu {$res->status}");
        foreach (['Fatal error', 'Warning:', 'Notice:', 'Deprecated:', 'Uncaught', 'Erro interno'] as $bad) {
            self::assertStringNotContainsString($bad, $res->body, "$path mostrou '$bad'");
        }
    }

    /** @return array{0: array, 1: array, 2: array} [empresa, vaga, admin] */
    private function scenario(): array
    {
        $admin = Factory::admin();
        $c = Factory::company(['email' => 'rh@alfa.test', 'site' => 'https://alfa.example', 'termo_arquivo' => 'termo.pdf']);
        Factory::member((int) $c['id'], CompanyMember::MANAGER);
        $job = Factory::job((int) $c['id'], ['destaque' => 1]);
        Factory::job((int) $c['id'], ['status' => Status::V_AGUARDANDO]);
        Factory::job((int) $c['id'], ['status' => Status::V_REJEITADA]);
        Factory::job((int) $c['id'], ['data_publicacao' => '2020-01-01', 'data_limite' => '2020-02-01']);
        $pending = Factory::company(['status' => Status::E_PENDENTE]);
        Notifier::interna('empresa', (int) $pending['id'], 'Nova empresa para aprovar');
        \AuditLog::record('vaga', (int) $job['id'], 'aprovada', 'aguardando_aprovacao', 'aprovada', 'admin', (int) $admin['id']);
        Database::insert('visitas', ['tipo' => 'vaga', 'ref_id' => $job['id'], 'visitante' => str_repeat('a', 24), 'criado_em' => Database::now()]);
        return [$c, $job, $admin];
    }

    public function testPublicPages(): void
    {
        [$c, $job] = $this->scenario();
        $b = new Browser();
        foreach (['/', '/?ord=salario', '/?ord=prazo', '/?ord=encerradas', '/?ord=expiradas', '/?vista=lista', '/encerradas', '/tv', '/empresas',
                  '/empresa/' . $c['id'], '/externo/' . $c['id'], '/sobre', '/vaga/' . $job['id'], '/empresa/login', '/admin/login',
                  '/empresa/cadastro', '/empresa/login?esqueci=1'] as $path) {
            self::assertCleanPage($b->get($path), $path);
        }
    }

    public function testAdminPages(): void
    {
        [$c, $job, $admin] = $this->scenario();
        $b = new Browser();
        $b->loginAdmin($admin['email']);
        foreach (['/admin', '/admin?periodo=mes', '/admin?periodo=ano', '/admin/vagas', '/admin/vagas?vista=lista', '/admin/vagas?aba=destaque',
                  '/admin/vagas/' . $job['id'], '/admin/empresas', '/admin/empresas?aba=todas', '/admin/empresas/' . $c['id'], '/admin/aprovacoes',
                  '/admin/usuarios', '/admin/desempenho', '/admin/relatorios', '/admin/atividade', '/admin/atividade?filtro=semana'] as $path) {
            self::assertCleanPage($b->get($path), $path);
        }
    }

    public function testCompanyPages(): void
    {
        [, $job] = $this->scenario();
        $b = new Browser();
        $b->loginCompany('rh@alfa.test');
        foreach (['/painel', '/painel/vagas', '/painel/vagas?vista=lista', '/painel/vagas/' . $job['id'], '/painel/vagas/' . $job['id'] . '/editar',
                  '/painel/vagas/nova', '/painel/perfil', '/painel/usuarios', '/painel/desempenho', '/painel/desempenho?periodo=ano',
                  '/painel/convenio', '/painel/encerrar-parceria'] as $path) {
            self::assertCleanPage($b->get($path), $path);
        }
    }

    public function testNotFoundPage(): void
    {
        $res = (new Browser())->get('/pagina-que-nao-existe');
        self::assertSame(404, $res->status);
        self::assertStringNotContainsString('Warning:', $res->body);
    }
}
