<?php
declare(strict_types=1);

/*
 * Bootstrap da suíte. Força um ambiente isolado ANTES de carregar o config.php:
 * banco *_test, e-mail só em log, sem SMTP e sem o administrador real do .env.
 * As variáveis de ambiente (getenv) têm prioridade sobre o .env no env() do projeto.
 */

$defaults = [
    'DB_HOST' => '127.0.0.1', 'DB_PORT' => '3306', 'DB_NAME' => 'estagia_test', 'DB_USER' => 'root', 'DB_PASSWORD' => 'root',
];
foreach ($defaults as $k => $v) {
    if (getenv($k) === false || getenv($k) === '') putenv("$k=$v");
}
$forced = [
    'APP_ENV' => 'dev', 'APP_URL' => 'http://127.0.0.1:8765', 'APP_BASE_PATH' => '/', 'PRETTY_URLS' => '1',
    'MAIL_DRIVER' => 'log', 'ADMIN_EMAIL' => 'root@test.local', 'ADMIN_NOTIFY_EMAIL' => 'coordenacao@test.local',
    'VISITAS_JANELA_MIN' => '0', 'VISITAS_IGNORAR_LOGADOS' => '1', 'TRUST_PROXY' => '0',
    'SESSION_IDLE_ADMIN' => '1800', 'SESSION_IDLE_EMPRESA' => '7200', 'UPLOAD_MAX_MB' => '10',
];
foreach ($forced as $k => $v) putenv("$k=$v");

if (!str_ends_with((string) getenv('DB_NAME'), '_test')) {
    fwrite(STDERR, "Recusado: DB_NAME precisa terminar em _test (a suíte apaga e recria todas as tabelas).\n");
    exit(1);
}

define('TESTING', true);
require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../database/schema.php';

// Sessão em CLI sem cookies: Auth e Csrf usam $_SESSION.
ini_set('session.use_cookies', '0');
ini_set('session.cache_limiter', '');
session_start();

Tests\Support\TestDatabase::rebuild();
