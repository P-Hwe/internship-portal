<?php
declare(strict_types=1);

namespace Tests\Integration;

use Auth;
use Database;
use PasswordReset;
use Tests\Support\DatabaseTestCase;
use Tests\Support\Factory;

final class PasswordResetTest extends DatabaseTestCase
{
    public function testTokenResetChangesPasswordOnlyOnce(): void
    {
        Factory::company(['email' => 'rh@alfa.test']);
        $req = PasswordReset::request('empresa', 'rh@alfa.test');
        self::assertNotNull($req);
        $reset = PasswordReset::findByToken('empresa', $req['token']);
        self::assertNotNull($reset);

        PasswordReset::complete($reset, 'NovaSenha2026');
        [$user] = Auth::login('empresa', 'rh@alfa.test', 'NovaSenha2026');
        self::assertNotNull($user);
        self::assertNull(PasswordReset::findByToken('empresa', $req['token']), 'Link não pode ser usado de novo');
    }

    public function testExpiredTokenIsRejected(): void
    {
        Factory::company(['email' => 'rh@alfa.test']);
        $req = PasswordReset::request('empresa', 'rh@alfa.test');
        Database::run('UPDATE senha_resets SET expira_em = :d', ['d' => date('Y-m-d H:i:s', time() - 1)]);
        self::assertNull(PasswordReset::findByToken('empresa', $req['token']));
    }

    public function testCodeIsInvalidatedAfterFiveWrongAttempts(): void
    {
        Factory::company(['email' => 'rh@alfa.test']);
        $req = PasswordReset::request('empresa', 'rh@alfa.test');
        $wrong = $req['codigo'] === '000000' ? '111111' : '000000';
        for ($i = 0; $i < PasswordReset::MAX_ATTEMPTS; $i++) self::assertNull(PasswordReset::findByCode('empresa', 'rh@alfa.test', $wrong));
        self::assertNull(PasswordReset::findByCode('empresa', 'rh@alfa.test', $req['codigo']), 'Depois de 5 erros nem o código certo vale');
    }

    public function testRightCodeWorks(): void
    {
        Factory::company(['email' => 'rh@alfa.test']);
        $req = PasswordReset::request('empresa', 'rh@alfa.test');
        self::assertNotNull(PasswordReset::findByCode('empresa', 'rh@alfa.test', $req['codigo']));
    }

    public function testTokenFromOneProfileDoesNotWorkOnTheOther(): void
    {
        Factory::admin(['email' => 'coord@test.local']);
        $req = PasswordReset::request('admin', 'coord@test.local');
        self::assertNull(PasswordReset::findByToken('empresa', $req['token']));
    }

    public function testRequestsAreLimitedPerHour(): void
    {
        Factory::company(['email' => 'rh@alfa.test']);
        for ($i = 0; $i < PasswordReset::MAX_REQUESTS_PER_HOUR; $i++) self::assertNotNull(PasswordReset::request('empresa', 'rh@alfa.test'));
        self::assertNull(PasswordReset::request('empresa', 'rh@alfa.test'));
    }

    public function testNewRequestInvalidatesThePreviousLink(): void
    {
        Factory::company(['email' => 'rh@alfa.test']);
        $first = PasswordReset::request('empresa', 'rh@alfa.test');
        PasswordReset::request('empresa', 'rh@alfa.test');
        self::assertNull(PasswordReset::findByToken('empresa', $first['token']));
    }

    public function testUnknownOrInactiveUserGetsNoReset(): void
    {
        self::assertNull(PasswordReset::request('empresa', 'ninguem@x.test'));
        Factory::admin(['email' => 'off@test.local', 'ativo' => 0]);
        self::assertNull(PasswordReset::request('admin', 'off@test.local'));
    }
}
