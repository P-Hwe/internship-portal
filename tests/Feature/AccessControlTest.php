<?php
declare(strict_types=1);

namespace Tests\Feature;

use CompanyMember;
use PHPUnit\Framework\Attributes\DataProvider;
use Status;
use Tests\Support\Browser;
use Tests\Support\FeatureTestCase;
use Tests\Support\Factory;

/** Quem pode ver e fazer o quê: anônimo, empresa (por cargo) e administração. */
final class AccessControlTest extends FeatureTestCase
{
    public static function adminPages(): array
    {
        return [['/admin'], ['/admin/vagas'], ['/admin/empresas'], ['/admin/aprovacoes'], ['/admin/usuarios'], ['/admin/desempenho'],
            ['/admin/relatorios'], ['/admin/atividade'], ['/admin/exportar?tipo=vagas'], ['/admin/termo/1'], ['/admin/empresas/1/convenio']];
    }

    public static function companyPages(): array
    {
        return [['/painel'], ['/painel/vagas'], ['/painel/perfil'], ['/painel/vagas/nova'], ['/painel/usuarios'], ['/painel/desempenho'],
            ['/painel/convenio'], ['/painel/convenio/arquivo'], ['/painel/encerrar-parceria']];
    }

    #[DataProvider('adminPages')]
    public function testAnonymousIsSentToAdminLogin(string $path): void
    {
        $res = (new Browser())->get($path);
        self::assertSame(302, $res->status);
        self::assertSame('/admin/login', $res->location());
    }

    #[DataProvider('companyPages')]
    public function testAnonymousIsSentToCompanyLogin(string $path): void
    {
        $res = (new Browser())->get($path);
        self::assertSame(302, $res->status);
        self::assertStringStartsWith('/empresa/login', (string) $res->location());
    }

    #[DataProvider('adminPages')]
    public function testCompanyCannotOpenAdminPages(string $path): void
    {
        Factory::company(['email' => 'rh@alfa.test']);
        $b = new Browser();
        $b->loginCompany('rh@alfa.test');
        $res = $b->get($path);
        self::assertSame(302, $res->status);
        self::assertSame('/admin/login', $res->location());
        self::assertSame(1, (int) \Database::val("SELECT COUNT(*) FROM acessos_log WHERE evento = 'negado'"), 'Tentativa fica registrada');
    }

    public function testAdminActionsAreRefusedForCompanies(): void
    {
        $pending = Factory::company(['status' => Status::E_PENDENTE, 'convenio_arquivo' => 'x.pdf']);
        Factory::company(['email' => 'rh@alfa.test']);
        $b = new Browser();
        $b->loginCompany('rh@alfa.test');
        $res = $b->post('/admin/acao', ['tipo' => 'empresa', 'acao' => 'aprovar', 'id' => $pending['id']], '/painel');
        self::assertSame(302, $res->status);
        self::assertSame(Status::E_PENDENTE, $this->row('empresas', (int) $pending['id'])['status']);
    }

    #[DataProvider('companyPages')]
    public function testAdminIsKeptOutOfTheCompanyPanel(string $path): void
    {
        $admin = Factory::admin();
        $b = new Browser();
        $b->loginAdmin($admin['email']);
        $res = $b->get($path);
        self::assertSame(302, $res->status);
        self::assertSame('/empresa/login', strtok((string) $res->location(), '?'));
    }

    public function testCompanyCannotTouchAnotherCompanysJob(): void
    {
        $a = Factory::company();
        $jobA = Factory::job((int) $a['id'], ['titulo' => 'Vaga secreta da A']);
        Factory::company(['email' => 'rh@beta.test']);
        $b = new Browser();
        $b->loginCompany('rh@beta.test');

        foreach (['/painel/vagas/' . $jobA['id'], '/painel/vagas/' . $jobA['id'] . '/editar'] as $path) {
            $res = $b->get($path);
            self::assertSame(404, $res->status, $path);
            self::assertStringNotContainsString('Vaga secreta da A', $res->body);
        }
        $b->post('/painel/vagas/' . $jobA['id'] . '/encerrar', ['id' => $jobA['id']], '/painel');
        $b->post('/painel/vagas/' . $jobA['id'] . '/editar', Factory::jobForm(['titulo' => 'Sequestrada']), '/painel');
        $row = $this->row('vagas', (int) $jobA['id']);
        self::assertSame(Status::V_APROVADA, $row['status']);
        self::assertSame('Vaga secreta da A', $row['titulo']);
        self::assertStringNotContainsString('Vaga secreta da A', $b->get('/painel/vagas')->body);
    }

    public function testCompanyCannotManageUsersOfAnotherCompany(): void
    {
        $a = Factory::company();
        $victim = Factory::member((int) $a['id']);
        Factory::company(['email' => 'rh@beta.test']);
        $b = new Browser();
        $b->loginCompany('rh@beta.test');
        $res = $b->post('/painel/usuarios', ['acao' => 'desativar', 'id' => $victim['id']], '/painel');
        self::assertSame(404, $res->status);
        self::assertSame(1, (int) $this->row('empresa_usuarios', (int) $victim['id'])['ativo']);
    }

    public function testRecruiterHasNoAccessToUsersPerformanceOrEndingPartnership(): void
    {
        $c = Factory::company();
        Factory::member((int) $c['id'], CompanyMember::MEMBER, ['email' => 'rec@alfa.test']);
        $b = new Browser();
        $b->loginCompany('rec@alfa.test');
        self::assertSame(200, $b->get('/painel')->status);
        foreach (['/painel/usuarios', '/painel/desempenho', '/painel/encerrar-parceria'] as $path) {
            self::assertSame(404, $b->get($path)->status, $path);
        }
        $html = $b->get('/painel')->body;
        self::assertStringNotContainsString('href="/painel/usuarios"', $html, 'Menu não mostra o que o cargo não pode abrir');
    }

    public function testManagerCanManageUsersButNotEndThePartnership(): void
    {
        $c = Factory::company();
        Factory::member((int) $c['id'], CompanyMember::MANAGER, ['email' => 'gestor@alfa.test']);
        $b = new Browser();
        $b->loginCompany('gestor@alfa.test');
        self::assertSame(200, $b->get('/painel/usuarios')->status);
        self::assertSame(200, $b->get('/painel/desempenho')->status);
        self::assertSame(404, $b->get('/painel/encerrar-parceria')->status);
    }

    public function testStandardAdminCannotCreateAdmins(): void
    {
        $std = Factory::admin(['papel' => 'admin']);
        $b = new Browser();
        $b->loginAdmin($std['email']);
        $b->post('/admin/acao', ['tipo' => 'admin', 'acao' => 'criar', 'nome' => 'Intruso', 'email' => 'intruso@test.local', 'papel' => 'raiz', 'ret' => 'admin-usuarios'], '/admin');
        self::assertSame(0, (int) \Database::val("SELECT COUNT(*) FROM admins WHERE email = 'intruso@test.local'"));
    }

    public function testRootAdminCannotDisableItselfOrTheLastActiveAdmin(): void
    {
        $root = Factory::admin();
        $b = new Browser();
        $b->loginAdmin($root['email']);
        $b->post('/admin/acao', ['tipo' => 'admin', 'acao' => 'desativar', 'id' => $root['id'], 'ret' => 'admin-usuarios'], '/admin');
        self::assertSame(1, (int) $this->row('admins', (int) $root['id'])['ativo']);
    }

    public function testFirstAccessForcesPasswordChange(): void
    {
        $admin = Factory::admin(['trocar_senha' => true]);
        $b = new Browser();
        $b->loginAdmin($admin['email']);
        $res = $b->get('/admin');
        self::assertSame(302, $res->status);
        self::assertSame('/admin/senha', $res->location());
    }

    public function testLogoutEndsTheSession(): void
    {
        Factory::company(['email' => 'rh@alfa.test']);
        $b = new Browser();
        $b->loginCompany('rh@alfa.test');
        self::assertSame(200, $b->get('/painel')->status);
        $b->post('/sair', ['perfil' => 'empresa'], '/painel');
        self::assertSame(302, $b->get('/painel')->status);
    }

    public function testChangingPasswordEndsOtherSessionsButKeepsYours(): void
    {
        Factory::company(['email' => 'rh@alfa.test']);
        $notebook = new Browser();
        $celular = new Browser();
        $notebook->loginCompany('rh@alfa.test');
        $celular->loginCompany('rh@alfa.test');
        self::assertSame(200, $celular->get('/painel')->status);

        $res = $notebook->post('/painel/senha', ['atual' => Factory::PASSWORD, 'nova' => 'novaSenha123', 'confirma' => 'novaSenha123'], '/painel/senha');
        self::assertSame('/painel', $res->location());

        self::assertSame(200, $notebook->get('/painel')->status, 'Quem trocou a senha continua logado');
        $res = $celular->get('/painel');
        self::assertSame(302, $res->status, 'A outra sessão cai depois da troca de senha');
        self::assertStringStartsWith('/empresa/login', (string) $res->location());
        self::assertStringContainsString('E-mail ou senha incorretos', $celular->loginCompany('rh@alfa.test')->body, 'Senha antiga não entra mais');
        self::assertSame(302, $celular->loginCompany('rh@alfa.test', 'novaSenha123')->status, 'Senha nova entra');
    }

    public function testPasswordResetEndsAnOpenAdminSession(): void
    {
        $admin = Factory::admin();
        $b = new Browser();
        $b->loginAdmin($admin['email']);
        self::assertSame(200, $b->get('/admin')->status);
        \Admin::changePassword((int) $admin['id'], 'redefinida123'); // como o fluxo "esqueci a senha" faz
        self::assertSame(302, $b->get('/admin')->status);
    }
}
