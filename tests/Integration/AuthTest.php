<?php
declare(strict_types=1);

namespace Tests\Integration;

use Auth;
use CompanyMember;
use Database;
use Status;
use Tests\Support\DatabaseTestCase;
use Tests\Support\Factory;
use Tests\Support\TestDatabase;

final class AuthTest extends DatabaseTestCase
{
    public function testCompanyLoginStartsSessionForTheMember(): void
    {
        $company = Factory::company(['email' => 'rh@alfa.test']);
        [$user, $error] = Auth::login('empresa', '  RH@Alfa.TEST ', Factory::PASSWORD);
        self::assertNull($error);
        self::assertSame((int) $company['id'], $_SESSION['empresa_id']);
        self::assertSame((int) $user['id'], $_SESSION['empresa_usuario_id']);
        self::assertSame('empresa', Auth::role());
        self::assertSame(1, TestDatabase::count('acessos_log', "evento = 'login_ok'"));
    }

    public function testCronPrunesOnlyOldLoginAttempts(): void
    {
        $old = date('Y-m-d H:i:s', time() - 2 * 86400);
        Database::insert('login_tentativas', ['chave' => 'velha', 'criado_em' => $old]);
        Database::insert('login_tentativas', ['chave' => 'recente', 'criado_em' => Database::now()]);
        self::assertSame(1, Auth::pruneAttempts());
        self::assertSame(0, TestDatabase::count('login_tentativas', "chave = 'velha'"));
        self::assertSame(1, TestDatabase::count('login_tentativas', "chave = 'recente'"), 'Tentativas recentes seguram o bloqueio');
    }

    public function testCompanyStatsCountEndedPartnerships(): void
    {
        Factory::company();
        Factory::company(['status' => Status::E_ENCERRADA]);
        $s = \Stats::empresas();
        self::assertSame(2, $s['total']);
        self::assertSame(1, $s['encerrada']);
        self::assertSame($s['total'], $s['pendente'] + $s['aprovada'] + $s['reprovada'] + $s['bloqueada'] + $s['encerrada']);
    }

    public function testWrongPasswordIsRejectedAndLogged(): void
    {
        Factory::company(['email' => 'rh@alfa.test']);
        [$user, $error] = Auth::login('empresa', 'rh@alfa.test', 'errada-123');
        self::assertNull($user);
        self::assertSame('E-mail ou senha incorretos.', $error);
        self::assertArrayNotHasKey('empresa_id', $_SESSION);
        self::assertSame(1, TestDatabase::count('acessos_log', "evento = 'login_falha'"));
    }

    public function testUnknownEmailGivesTheSameMessage(): void
    {
        [, $error] = Auth::login('empresa', 'ninguem@x.test', 'qualquer1');
        self::assertSame('E-mail ou senha incorretos.', $error, 'Não revela se o e-mail existe');
    }

    public function testFiveFailuresLockTheAccountEvenWithTheRightPassword(): void
    {
        Factory::company(['email' => 'rh@alfa.test']);
        for ($i = 0; $i < 5; $i++) Auth::login('empresa', 'rh@alfa.test', "errada-$i");
        [$user, $error] = Auth::login('empresa', 'rh@alfa.test', Factory::PASSWORD);
        self::assertNull($user);
        self::assertStringContainsString('Muitas tentativas', (string) $error);
    }

    public function testLockIsPerEmailAndIp(): void
    {
        Factory::company(['email' => 'rh@alfa.test']);
        for ($i = 0; $i < 5; $i++) Auth::login('empresa', 'rh@alfa.test', "errada-$i");
        $_SERVER['REMOTE_ADDR'] = '10.0.0.2';
        [$user] = Auth::login('empresa', 'rh@alfa.test', Factory::PASSWORD);
        self::assertNotNull($user, 'Outro IP não herda o bloqueio daquele e-mail');
    }

    public function testBlockedCompanyCannotLogIn(): void
    {
        Factory::company(['email' => 'rh@alfa.test', 'status' => Status::E_BLOQUEADA]);
        [$user, $error] = Auth::login('empresa', 'rh@alfa.test', Factory::PASSWORD);
        self::assertNull($user);
        self::assertStringContainsString('bloqueada', (string) $error);
    }

    public function testDeactivatedMemberCannotLogIn(): void
    {
        $company = Factory::company();
        Factory::member((int) $company['id'], CompanyMember::MEMBER, ['email' => 'rec@alfa.test', 'ativo' => 0]);
        [$user, $error] = Auth::login('empresa', 'rec@alfa.test', Factory::PASSWORD);
        self::assertNull($user);
        self::assertStringContainsString('desativada', (string) $error);
    }

    public function testAdminCredentialsDoNotWorkOnTheCompanyLogin(): void
    {
        Factory::admin(['email' => 'coord@test.local']);
        [$user] = Auth::login('empresa', 'coord@test.local', Factory::PASSWORD);
        self::assertNull($user);
        [$admin] = Auth::login('admin', 'coord@test.local', Factory::PASSWORD);
        self::assertNotNull($admin);
        self::assertSame('admin', Auth::role());
    }

    public function testSessionIsDroppedWhenTheCompanyGetsBlocked(): void
    {
        $company = Factory::company(['email' => 'rh@alfa.test']);
        Auth::login('empresa', 'rh@alfa.test', Factory::PASSWORD);
        Database::update('empresas', (int) $company['id'], ['status' => Status::E_BLOQUEADA]);
        self::assertNull(Auth::empresa());
        self::assertArrayNotHasKey('empresa_id', $_SESSION);
    }

    public function testIdleSessionExpires(): void
    {
        $company = Factory::company(['email' => 'rh@alfa.test']);
        Auth::login('empresa', 'rh@alfa.test', Factory::PASSWORD);
        $_SESSION['_ultima'] = time() - 7201;
        Auth::normalize();
        self::assertNull(Auth::role());
        self::assertSame(1, TestDatabase::count('acessos_log', "evento = 'timeout' AND usuario_id = :u", ['u' => $company['id']]));
    }
}
