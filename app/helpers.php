<?php
// Funções usadas pelas migrations e por database/migrate.php. Fonte única: não duplique em schema.php.

function tabela_existe(string $table): bool
{
    try { Database::pdo()->query("SELECT 1 FROM $table WHERE 1 = 0"); return true; } catch (PDOException $e) { return false; }
}

function coluna_existe(string $table, string $column): bool
{
    try { Database::pdo()->query("SELECT $column FROM $table WHERE 1 = 0"); return true; } catch (PDOException $e) { return false; }
}

function add_coluna(string $table, string $column, string $definition): void
{
    if (!coluna_existe($table, $column)) Database::pdo()->exec("ALTER TABLE $table ADD COLUMN $column $definition");
}

function indice_existe(string $table, string $name): bool
{
    try {
        return (bool) Database::pdo()->query("SHOW INDEXES FROM `$table` WHERE Key_name = '$name'")->fetchColumn();
    } catch (PDOException $e) { return false; }
}

function criar_indice(string $table, string $name, string $columns): void
{
    if (!indice_existe($table, $name)) Database::pdo()->exec("CREATE INDEX `$name` ON `$table` (`$columns`)");
}

/** Nomes das migrations em ordem (só lê os nomes dos arquivos; barato o bastante para rodar a cada acesso). */
function migration_names(): array
{
    $names = array_map(fn($f) => basename($f, '.php'), glob(ROOT_PATH . '/database/migrations/*.php') ?: []);
    sort($names, SORT_STRING);
    return $names;
}

/** Migrations completas (carrega cada arquivo): [['nome' => ..., 'up' => fn, 'down' => fn?], ...]. */
function migrations(): array
{
    $list = [];
    foreach (migration_names() as $name) {
        $migration = require ROOT_PATH . "/database/migrations/$name.php";
        $migration['nome'] = $name;
        $list[] = $migration;
    }
    return $list;
}

/** Desfaz a última migration aplicada (php database/migrate.php down). */
function desfazer_ultima(): ?string
{
    $last = Database::one('SELECT * FROM migracoes ORDER BY id DESC LIMIT 1');
    if (!$last) return null;
    foreach (migrations() as $migration) {
        if ($migration['nome'] !== $last['nome']) continue;
        if (empty($migration['down'])) throw new RuntimeException("A migration {$migration['nome']} não pode ser desfeita.");
        ($migration['down'])(Database::pdo());
        Database::run('DELETE FROM migracoes WHERE id = :i', ['i' => $last['id']]);
        return $migration['nome'];
    }
    return null;
}
