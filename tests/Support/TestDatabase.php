<?php
declare(strict_types=1);

namespace Tests\Support;

use Database;

/** Banco descartável: recriado no início da suíte e esvaziado antes de cada teste de banco. */
final class TestDatabase
{
    /** Apaga todas as tabelas e cria o esquema atual do zero (como uma instalação nova). */
    public static function rebuild(): void
    {
        $pdo = Database::pdo();
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
        foreach ($pdo->query('SHOW TABLES')->fetchAll(\PDO::FETCH_COLUMN) as $table) {
            $pdo->exec("DROP TABLE `$table`");
        }
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
        \migrar();
    }

    /** Esvazia os dados (mantém o esquema e as migrations) e recoloca as áreas padrão. */
    public static function truncate(): void
    {
        $pdo = Database::pdo();
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
        foreach ($pdo->query('SHOW TABLES')->fetchAll(\PDO::FETCH_COLUMN) as $table) {
            if ($table !== 'migracoes') $pdo->exec("DELETE FROM `$table`");   // DELETE é bem mais rápido que TRUNCATE em tabelas pequenas
        }
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
        foreach (AREAS_PADRAO as $area) Database::insert('areas', ['nome' => $area, 'padrao' => 1]);
    }

    public static function count(string $table, string $where = '1 = 1', array $params = []): int
    {
        return (int) Database::val("SELECT COUNT(*) FROM $table WHERE $where", $params);
    }
}
