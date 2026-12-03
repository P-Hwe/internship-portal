<?php
// Guarda QUAL usuário da empresa fez a ação (antes só ficava a empresa).
return [
    'up' => function (PDO $pdo) {
        add_coluna('historico', 'ator_usuario_id', 'INT NULL');
    },
    'down' => function (PDO $pdo) {
        $pdo->exec('ALTER TABLE historico DROP COLUMN ator_usuario_id');
    },
];
