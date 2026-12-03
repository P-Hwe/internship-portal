<?php
declare(strict_types=1);

namespace Tests\Integration;

use CompanyMember;
use MemberActions;
use Tests\Support\DatabaseTestCase;
use Tests\Support\Factory;
use Tests\Support\TestDatabase;

/** Regras de usuários da empresa: Responsável > Gestor > Recrutador. */
final class MemberActionsTest extends DatabaseTestCase
{
    private array $company;
    private array $principal;

    protected function setUp(): void
    {
        parent::setUp();
        $this->company = Factory::company();
        $this->principal = CompanyMember::principalOf((int) $this->company['id']);
    }

    public function testPrincipalCreatesManagerWithTemporaryPasswordAndEmail(): void
    {
        [$member, $errors] = MemberActions::create($this->company, $this->principal, ['nome' => 'Gabi Gestora', 'email' => 'GABI@alfa.test', 'papel' => CompanyMember::MANAGER]);
        self::assertSame([], $errors);
        self::assertSame('gabi@alfa.test', $member['email']);
        self::assertSame(CompanyMember::MANAGER, $member['papel']);
        self::assertSame(1, (int) $member['trocar_senha']);
        self::assertSame(1, TestDatabase::count('emails_log', 'destinatario = :d', ['d' => 'gabi@alfa.test']));
    }

    public function testManagerCannotCreateAnotherManager(): void
    {
        $manager = Factory::member((int) $this->company['id'], CompanyMember::MANAGER);
        [, $errors] = MemberActions::create($this->company, $manager, ['nome' => 'Outro Gestor', 'email' => 'g2@alfa.test', 'papel' => CompanyMember::MANAGER]);
        self::assertArrayHasKey('papel', $errors);
    }

    public function testNobodyCanCreateAnotherPrincipal(): void
    {
        [, $errors] = MemberActions::create($this->company, $this->principal, ['nome' => 'Dono Dois', 'email' => 'd2@alfa.test', 'papel' => CompanyMember::PRINCIPAL]);
        self::assertArrayHasKey('papel', $errors);
    }

    public function testEmailMustBeUniqueAcrossCompaniesAndAdmins(): void
    {
        Factory::admin(['email' => 'coord@test.local']);
        [, $errors] = MemberActions::create($this->company, $this->principal, ['nome' => 'Alguém', 'email' => 'coord@test.local', 'papel' => CompanyMember::MEMBER]);
        self::assertArrayHasKey('email', $errors);
        [, $errors] = MemberActions::create($this->company, $this->principal, ['nome' => 'Alguém', 'email' => $this->company['email'], 'papel' => CompanyMember::MEMBER]);
        self::assertArrayHasKey('email', $errors);
    }

    public function testOnlyThePrincipalChangesRoles(): void
    {
        $manager = Factory::member((int) $this->company['id'], CompanyMember::MANAGER);
        $recruiter = Factory::member((int) $this->company['id'], CompanyMember::MEMBER);
        self::assertNotNull(MemberActions::changeRole($this->company, $manager, $recruiter, CompanyMember::MANAGER));
        self::assertNull(MemberActions::changeRole($this->company, $this->principal, $recruiter, CompanyMember::MANAGER));
        self::assertSame(CompanyMember::MANAGER, CompanyMember::find((int) $recruiter['id'])['papel']);
        self::assertNotNull(MemberActions::changeRole($this->company, $this->principal, $this->principal, CompanyMember::MEMBER), 'Responsável não perde o cargo');
    }

    public function testStatusChangeRules(): void
    {
        $manager = Factory::member((int) $this->company['id'], CompanyMember::MANAGER);
        $recruiter = Factory::member((int) $this->company['id'], CompanyMember::MEMBER);
        self::assertNotNull(MemberActions::changeStatus($this->company, $this->principal, 'desativar', 'empresa', $manager, 'Gestor'), 'Responsável não pode ser desativado');
        self::assertNotNull(MemberActions::changeStatus($this->company, $manager, 'desativar', 'empresa', $manager, 'Gestor'), 'Ninguém altera o próprio acesso');
        self::assertNotNull(MemberActions::changeStatus($this->company, $recruiter, 'apagar-tudo', 'empresa', $manager, 'Gestor'), 'Ação desconhecida');

        self::assertNull(MemberActions::changeStatus($this->company, $recruiter, 'desativar', 'admin', ['id' => 1], 'Coordenação'));
        $recruiter = CompanyMember::find((int) $recruiter['id']);
        self::assertSame(0, (int) $recruiter['ativo']);
        self::assertNotNull(MemberActions::changeStatus($this->company, $recruiter, 'ativar', 'empresa', $manager, 'Gestor'), 'Desativado pela Coordenação só ela reativa');

        self::assertNull(MemberActions::changeStatus($this->company, $recruiter, 'excluir', 'admin', ['id' => 1], 'Coordenação'));
        self::assertNull(CompanyMember::find((int) $recruiter['id']), 'Excluído some das consultas');
    }
}
