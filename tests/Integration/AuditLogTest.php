<?php
declare(strict_types=1);

namespace Tests\Integration;

use AuditLog;
use CompanyMember;
use Tests\Support\DatabaseTestCase;
use Tests\Support\Factory;

final class AuditLogTest extends DatabaseTestCase
{
    public function testRecordsWhichCompanyUserActed(): void
    {
        $c = Factory::company(['responsavel' => 'Dona Responsável']);
        $m = Factory::member((int) $c['id'], CompanyMember::MEMBER, ['nome' => 'Rita Recrutadora']);
        $_SESSION['empresa_id'] = (int) $c['id'];
        $_SESSION['empresa_usuario_id'] = (int) $m['id'];

        AuditLog::record('empresa', (int) $c['id'], 'perfil', null, null, 'empresa', (int) $c['id']);

        $entry = AuditLog::recent(1)[0];
        self::assertSame((int) $m['id'], (int) $entry['ator_usuario_id']);
        self::assertStringStartsWith('Rita Recrutadora', AuditLog::actorName($entry));
        self::assertStringStartsWith('Rita Recrutadora', AuditLog::actorName(AuditLog::forEntity('empresa', (int) $c['id'])[0]));
        self::assertStringStartsWith('Rita Recrutadora', AuditLog::actorName(AuditLog::list(null, 1, 0)[0]));
    }

    public function testOldEntriesWithoutUserFallBackToTheContactPerson(): void
    {
        $c = Factory::company(['responsavel' => 'Dona Responsável']);
        AuditLog::record('empresa', (int) $c['id'], 'perfil', null, null, 'empresa', (int) $c['id']);
        self::assertStringStartsWith('Dona Responsável', AuditLog::actorName(AuditLog::recent(1)[0]));
    }

    public function testAdminActionsDoNotStoreACompanyUser(): void
    {
        $c = Factory::company();
        $admin = Factory::admin();
        $_SESSION['empresa_id'] = (int) $c['id'];
        $_SESSION['empresa_usuario_id'] = 99;
        AuditLog::record('empresa', (int) $c['id'], 'aprovada', 'pendente', 'aprovada', 'admin', (int) $admin['id']);
        self::assertNull(AuditLog::recent(1)[0]['ator_usuario_id']);
    }
}
