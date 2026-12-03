<?php
declare(strict_types=1);

namespace Tests\Integration;

use Company;
use CompanyMember;
use Database;
use PasswordReset;
use Status;
use Tests\Support\DatabaseTestCase;
use Tests\Support\Factory;
use Tests\Support\TestDatabase;
use Vaga;

final class CompanyLifecycleTest extends DatabaseTestCase
{
    public function testApprovalFlowAndTransitions(): void
    {
        $c = Factory::company(['status' => Status::E_PENDENTE]);
        $id = (int) $c['id'];
        self::assertFalse(Company::mudarStatus($id, Status::E_BLOQUEADA, 'x', 'admin', 1), 'Pendente não pode ser bloqueada');
        self::assertTrue(Company::mudarStatus($id, Status::E_REPROVADA, 'Termo ilegível', 'admin', 1));
        self::assertSame('Termo ilegível', Company::porId($id)['motivo']);
        self::assertTrue(Company::mudarStatus($id, Status::E_PENDENTE, null, 'empresa', $id), 'Empresa reenvia');
        self::assertNull(Company::porId($id)['avaliado_em']);
        self::assertTrue(Company::mudarStatus($id, Status::E_APROVADA, null, 'admin', 1));
        self::assertSame(['reprovada' => 1, 'reenviada' => 1, 'aprovada' => 1], [
            'reprovada' => TestDatabase::count('historico', "acao = 'reprovada'"),
            'reenviada' => TestDatabase::count('historico', "acao = 'reenviada'"),
            'aprovada' => TestDatabase::count('historico', "acao = 'aprovada'"),
        ]);
    }

    public function testOnlyApprovedCompaniesWithSignedAgreementCanPublish(): void
    {
        self::assertTrue(Company::podePublicar(Factory::company()));
        self::assertFalse(Company::podePublicar(Factory::company(['convenio_arquivo' => null])));
        self::assertFalse(Company::podePublicar(Factory::company(['status' => Status::E_PENDENTE])));
        self::assertFalse(Company::podePublicar(Factory::company(['status' => Status::E_BLOQUEADA, 'convenio_arquivo' => 'x.pdf'])));
    }

    public function testEndingPartnershipRemovesPersonalDataAndFreesTheCnpj(): void
    {
        $c = Factory::company(['email' => 'rh@alfa.test', 'email_contato' => 'contato@alfa.test']);
        $id = (int) $c['id'];
        $member = Factory::member($id, CompanyMember::MEMBER, ['email' => 'rec@alfa.test']);
        $job = Factory::job($id);
        PasswordReset::request('empresa', 'rec@alfa.test');

        $former = Company::encerrarParceria($id);

        self::assertSame(1, $former['vagas']);
        self::assertEqualsCanonicalizing(['rh@alfa.test', 'contato@alfa.test', 'rec@alfa.test'], $former['emails']);
        $row = Company::porId($id);
        self::assertSame(Status::E_ENCERRADA, $row['status']);
        foreach (['cnpj', 'email', 'email_contato', 'razao_social', 'site', 'linkedin', 'termo_arquivo', 'convenio_arquivo'] as $field) {
            self::assertNull($row[$field], "$field deveria ser apagado");
        }
        self::assertSame('', $row['senha_hash']);
        self::assertSame(0, TestDatabase::count('empresa_usuarios', 'empresa_id = :e', ['e' => $id]));
        self::assertSame(0, TestDatabase::count('senha_resets', 'usuario_id = :u', ['u' => $member['id']]));
        self::assertSame(Status::V_ENCERRADA, Vaga::porId((int) $job['id'])['status']);
        self::assertSame([], Vaga::publicas());
        self::assertNull(Company::porCnpj((string) $c['cnpj']), 'O CNPJ fica livre para um novo cadastro');
        self::assertNull(Company::encerrarParceria($id), 'Encerrar de novo não faz nada');
    }

    public function testPublicProfileOnlyForApprovedCompanies(): void
    {
        self::assertNotNull(Company::parceiraPorId((int) Factory::company()['id']));
        self::assertNull(Company::parceiraPorId((int) Factory::company(['status' => Status::E_PENDENTE])['id']));
        self::assertNull(Company::parceiraPorId((int) Factory::company(['status' => Status::E_BLOQUEADA])['id']));
    }

    public function testExternalLinkOnlyUsesSavedValidLinks(): void
    {
        self::assertSame('https://site.test', Company::linkExterno(['link_principal' => 'site', 'site' => 'https://site.test', 'linkedin' => 'https://www.linkedin.com/company/x']));
        self::assertSame('https://www.linkedin.com/company/x', Company::linkExterno(['link_principal' => 'linkedin', 'site' => 'https://site.test', 'linkedin' => 'https://www.linkedin.com/company/x']));
        self::assertNull(Company::linkExterno(['link_principal' => 'site', 'site' => 'javascript:alert(1)', 'linkedin' => null]));
    }

    public function testChangingThePrincipalPasswordAlsoUpdatesTheLegacyCompanyHash(): void
    {
        $c = Factory::company();
        $principal = CompanyMember::principalOf((int) $c['id']);
        CompanyMember::changePassword((int) $principal['id'], 'OutraSenha99');
        self::assertTrue(password_verify('OutraSenha99', (string) Database::val('SELECT senha_hash FROM empresas WHERE id = :i', ['i' => $c['id']])));
    }
}
