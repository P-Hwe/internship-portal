<?php
declare(strict_types=1);

namespace Tests\Integration;

use Database;
use Tests\Support\DatabaseTestCase;

final class MigrationsTest extends DatabaseTestCase
{
    public function testEveryMigrationFileIsRecordedAsApplied(): void
    {
        $applied = array_column(Database::all('SELECT nome FROM migracoes'), 'nome');
        self::assertSame([], array_diff(migration_names(), $applied), 'Banco novo marca todas as migrations como aplicadas');
        self::assertSame(migration_names(), array_column(migrations(), 'nome'));
    }

    public function testEveryMigrationHasAnUpStep(): void
    {
        foreach (migrations() as $m) {
            self::assertIsCallable($m['up'], $m['nome']);
        }
    }

    public function testRunningMigrationsTwiceChangesNothing(): void
    {
        self::assertSame([], migrar(), 'migrar() é idempotente num banco atualizado');
    }

    public function testMigration010UpgradesAnExistingDatabase(): void
    {
        Database::pdo()->exec('ALTER TABLE historico DROP COLUMN ator_usuario_id');
        Database::run("DELETE FROM migracoes WHERE nome = '010_historico_ator_usuario'");
        self::assertFalse(coluna_existe('historico', 'ator_usuario_id'));

        self::assertSame(['010_historico_ator_usuario'], migrar(), 'Banco em produção recebe só a migration nova');
        self::assertTrue(coluna_existe('historico', 'ator_usuario_id'));
    }

    public function testFirstMigrationCannotBeUndone(): void
    {
        $first = migrations()[0];
        self::assertSame('000_tabelas_iniciais', $first['nome']);
        self::assertArrayNotHasKey('down', $first, 'Desfazer a 000 apagaria a tabela migracoes');
    }
}
