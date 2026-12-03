<?php
/**
 * Teste pela PÁGINA em produção (login de verdade, envio de PDF, encerramento de parceria) sem deixar rastro.
 *
 *   php tests/producao/teste-web.php inicio --confirmo   # fotografa o banco e os arquivos, cria um admin fictício,
 *                                                        # põe o e-mail em modo log (nada é enviado)
 *   ... teste no navegador usando só e-mails @verificacao-web.invalid e nomes com "VERIFICACAO-WEB" ...
 *   php tests/producao/teste-web.php fim                 # mostra o que vai apagar (nada é apagado)
 *   php tests/producao/teste-web.php fim --apagar        # apaga só o que é do teste, devolve o .env e confere o banco
 *
 * Só apaga linhas CRIADAS durante o teste (id maior que o da fotografia) E ligadas ao teste (e-mail .invalid,
 * empresa/vaga/admin fictícios, visitante que abriu a vaga/empresa fictícia). O resto é listado e mantido.
 * No fim compara CHECKSUM TABLE de todas as tabelas com a fotografia.
 * Só roda pelo terminal. A pasta tests/ é bloqueada na web.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../../config.php';

const MARCA = 'VERIFICACAO-WEB';
const DOMINIO = '@verificacao-web.invalid';
$home = getenv('HOME') ?: dirname(ROOT_PATH, 2);
$dir = $home . '/backups';
$estadoArq = $dir . '/teste-web-estado.json';
$envArq = ROOT_PATH . '/.env';
$envCopia = $dir . '/env-antes-teste-web';
$pastas = ['storage/termos', 'storage/convenios', 'storage/mail', 'public/uploads'];
$cmd = $argv[1] ?? '';
$args = array_slice($argv ?? [], 2);

$tabelas = fn() => array_column(Database::all('SELECT TABLE_NAME AS t FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() ORDER BY TABLE_NAME'), 't');
$foto = function () use ($tabelas): array {
    $r = [];
    foreach ($tabelas() as $t) {
        $ck = Database::one("CHECKSUM TABLE `$t`");
        $ai = Database::val('SELECT AUTO_INCREMENT FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t', ['t' => $t]);
        $r[$t] = ['n' => (int) Database::val("SELECT COUNT(*) FROM `$t`"), 'max' => (int) Database::val("SELECT COALESCE(MAX(id),0) FROM `$t`"),
            'ck' => (string) ($ck['Checksum'] ?? ''), 'ai' => $ai === null ? null : (int) $ai];
    }
    return $r;
};
$arquivos = function () use ($pastas): array {
    $out = [];
    foreach ($pastas as $p) {
        $base = ROOT_PATH . '/' . $p;
        if (!is_dir($base)) continue;
        $out[] = $p . '/';
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST);
        foreach ($it as $f) $out[] = $p . '/' . str_replace('\\', '/', substr($f->getPathname(), strlen($base) + 1)) . ($f->isDir() ? '/' : '');
    }
    sort($out);
    return $out;
};
$in = fn(array $ids) => $ids ? implode(',', array_map('intval', $ids)) : '0';

if ($cmd === 'inicio') {
    if (!in_array('--confirmo', $args, true)) { fwrite(STDERR, "Uso: php tests/producao/teste-web.php inicio --confirmo\n"); exit(2); }
    if (is_file($estadoArq)) { fwrite(STDERR, "Já existe um teste em andamento ($estadoArq). Rode 'fim --apagar' antes.\n"); exit(1); }
    if (!is_dir($dir)) mkdir($dir, 0700, true);
    $estado = ['quando' => date('Y-m-d H:i:s'), 'banco' => $foto(), 'arquivos' => $arquivos(), 'env_sha' => is_file($envArq) ? sha1_file($envArq) : null];
    // e-mail em modo log enquanto durar o teste (cópia exata do .env original fora da pasta pública)
    if (is_file($envArq)) {
        copy($envArq, $envCopia); chmod($envCopia, 0600);
        $env = file_get_contents($envArq);
        $novo = preg_match('/^MAIL_DRIVER\s*=.*$/m', $env) ? preg_replace('/^MAIL_DRIVER\s*=.*$/m', 'MAIL_DRIVER=log', $env) : rtrim($env) . "\nMAIL_DRIVER=log\n";
        file_put_contents($envArq, $novo);
    }
    $senha = 'Vw' . bin2hex(random_bytes(5)) . '9!';
    $adminId = Admin::create('Admin ' . MARCA, 'admin' . DOMINIO, $senha, 'admin', true);
    $estado['admin_id'] = $adminId;
    file_put_contents($estadoArq, json_encode($estado, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    chmod($estadoArq, 0600);
    echo "Fotografia salva. E-mail em modo log. Admin fictício #$adminId: admin" . DOMINIO . " / senha provisória: $senha\n";
    exit(0);
}

if ($cmd !== 'fim') { fwrite(STDERR, "Uso: php tests/producao/teste-web.php inicio --confirmo | fim [--apagar]\n"); exit(2); }
if (!is_file($estadoArq)) { fwrite(STDERR, "Nenhum teste em andamento.\n"); exit(1); }
$apagar = in_array('--apagar', $args, true);
$estado = json_decode((string) file_get_contents($estadoArq), true);
$antes = $estado['banco'];
$max = fn(string $t) => (int) ($antes[$t]['max'] ?? 0);
$novas = fn(string $t, string $onde = '1=1') => Database::all("SELECT * FROM `$t` WHERE id > " . $max($t) . " AND ($onde)");
$like = "'%" . MARCA . "%'";
$dom = "'%" . DOMINIO . "'";

// ---------- O que é do teste ----------
$A = array_values(array_unique(array_merge([(int) $estado['admin_id']], array_column($novas('admins', "email LIKE $dom"), 'id'))));
$E = array_column($novas('empresas', "email LIKE $dom OR nome LIKE $like"), 'id');
$M = array_column($novas('empresa_usuarios', "email LIKE $dom OR empresa_id IN (" . $in($E) . ')'), 'id');
$V = array_column($novas('vagas', 'empresa_id IN (' . $in($E) . ") OR titulo LIKE $like"), 'id');
$acessos = $novas('acessos_log', "email LIKE $dom OR (perfil = 'admin' AND usuario_id IN (" . $in($A) . ")) OR (perfil = 'empresa' AND usuario_id IN (" . $in($E) . '))');
$ips = array_values(array_unique(array_filter(array_column($acessos, 'ip'))));
$emailsTeste = array_column(Database::all("SELECT email FROM admins WHERE id IN (" . $in($A) . ") UNION SELECT email FROM empresa_usuarios WHERE id IN (" . $in($M) . ")"), 'email');
$emailsTeste = array_values(array_unique(array_merge($emailsTeste, array_column($acessos, 'email'))));
$chaves = [];
foreach ($ips as $ip) {
    $chaves[] = hash('sha256', 'ip|' . $ip);
    foreach ($emailsTeste as $em) if ($em) foreach (['admin', 'empresa'] as $p) $chaves[] = hash('sha256', $p . '|' . mb_strtolower($em) . '|' . $ip);
}
$q = fn(array $xs) => $xs ? implode(',', array_map(fn($x) => Database::pdo()->quote((string) $x), $xs)) : "''";
$vis = array_column($novas('visitas', "(tipo = 'vaga' AND ref_id IN (" . $in($V) . ")) OR (tipo IN ('empresa','saida') AND ref_id IN (" . $in($E) . '))'), 'visitante');
foreach ($args as $a) if (str_starts_with($a, '--visitante=')) $vis[] = substr($a, 12);
$vis = array_values(array_unique($vis));

$alvo = [
    'login_tentativas' => 'chave IN (' . $q($chaves) . ')',
    'senha_resets'     => "(perfil = 'admin' AND usuario_id IN (" . $in($A) . ")) OR (perfil = 'empresa' AND usuario_id IN (" . $in($M) . '))',
    'notificacoes'     => "mensagem LIKE $like OR (tipo IN ('empresa','membro') AND referencia_id IN (" . $in($E) . ")) OR (tipo = 'vaga' AND referencia_id IN (" . $in($V) . '))',
    'emails_log'       => "destinatario LIKE $dom OR assunto LIKE $like OR destinatario = '(removido)'",
    'acessos_log'      => 'id IN (' . $in(array_column($acessos, 'id')) . ')',
    'historico'        => "(entidade = 'empresa' AND entidade_id IN (" . $in($E) . ")) OR (entidade = 'vaga' AND entidade_id IN (" . $in($V) . ")) OR (entidade = 'admin' AND entidade_id IN (" . $in($A) . ")) OR (ator_tipo = 'admin' AND ator_id IN (" . $in($A) . ')) OR (ator_tipo = \'empresa\' AND ator_id IN (' . $in($E) . '))',
    'visitas'          => 'visitante IN (' . $q($vis) . ')',
    'vagas'            => 'id IN (' . $in($V) . ')',
    'empresa_usuarios' => 'id IN (' . $in($M) . ')',
    'empresas'         => 'id IN (' . $in($E) . ')',
    'admins'           => 'id IN (' . $in($A) . ')',
];

echo "Teste iniciado em {$estado['quando']}. Fictícios: admins [" . implode(',', $A) . "], empresas [" . implode(',', $E) . "], usuários [" . implode(',', $M) . "], vagas [" . implode(',', $V) . "], visitantes " . count($vis) . "\n\n";
$manter = 0;
foreach ($antes as $t => $f) {
    $todas = (int) Database::val("SELECT COUNT(*) FROM `$t` WHERE " . ($f['max'] !== null ? 'id > ' . (int) $f['max'] : '0'));
    $doTeste = isset($alvo[$t]) ? (int) Database::val("SELECT COUNT(*) FROM `$t` WHERE id > " . $max($t) . " AND ({$alvo[$t]})") : 0;
    if ($todas || $doTeste) printf("  %-18s novas: %3d   do teste: %3d%s\n", $t, $todas, $doTeste, $todas > $doTeste ? '   <- ' . ($todas - $doTeste) . ' de outra pessoa (mantidas)' : '');
    if ($todas > $doTeste) {
        $manter += $todas - $doTeste;
        foreach (Database::all("SELECT * FROM `$t` WHERE id > " . $max($t) . (isset($alvo[$t]) ? " AND NOT ({$alvo[$t]})" : '') . ' LIMIT 5') as $r)
            echo '       mantida: ' . mb_substr(json_encode(array_intersect_key($r, array_flip(['id', 'tipo', 'perfil', 'evento', 'assunto', 'acao', 'entidade', 'criado_em'])), JSON_UNESCAPED_UNICODE), 0, 160) . "\n";
    }
}
$arqNovos = array_values(array_diff($arquivos(), $estado['arquivos']));
echo "\nArquivos/pastas novos: " . count($arqNovos) . "\n";
foreach ($arqNovos as $a) echo "  $a\n";
if (!$apagar) { echo "\nNada foi apagado. Para apagar: php tests/producao/teste-web.php fim --apagar\n"; exit(0); }

// ---------- Apagar ----------
$pdo = Database::pdo();
$pdo->beginTransaction();
try {
    foreach ($alvo as $t => $onde) {
        $n = Database::run("DELETE FROM `$t` WHERE id > " . $max($t) . " AND ($onde)")->rowCount();
        if ($n) echo "  apagadas $n linhas de $t\n";
    }
    $pdo->commit();
} catch (Throwable $e) { $pdo->rollBack(); fwrite(STDERR, 'Erro, nada apagado: ' . $e->getMessage() . "\n"); exit(1); }
// arquivos: só os novos que nenhuma linha que ficou no banco usa
$usados = [];
foreach (['logo', 'banner', 'termo_arquivo', 'convenio_arquivo'] as $c) foreach (Database::all("SELECT $c AS f FROM empresas WHERE $c IS NOT NULL") as $r) $usados[basename($r['f'])] = 1;
foreach (Database::all('SELECT imagem AS f FROM vagas WHERE imagem IS NOT NULL') as $r) $usados[basename($r['f'])] = 1;
foreach (array_reverse($arqNovos) as $a) {
    $p = ROOT_PATH . '/' . rtrim($a, '/');
    if (str_ends_with($a, '/')) { if (@rmdir($p)) echo "  pasta removida: $a\n"; continue; }
    if (isset($usados[basename($a)])) { echo "  mantido (em uso): $a\n"; continue; }
    if (str_starts_with($a, 'storage/mail/') && !preg_match('/' . MARCA . '|' . preg_quote(DOMINIO, '/') . '|Admin ' . MARCA . '/', (string) file_get_contents($p))) {
        echo "  mantido (e-mail de outra pessoa, NÃO enviado - avise): $a\n"; $manter++; continue;
    }
    if (@unlink($p)) echo "  arquivo apagado: $a\n";
}
// .env de volta, byte a byte
if (is_file($envCopia)) { copy($envCopia, $envArq); unlink($envCopia); }
echo '  .env restaurado: ' . (is_file($envArq) && sha1_file($envArq) === $estado['env_sha'] ? 'idêntico ao original' : 'DIFERENTE - confira!') . "\n";
// contadores de id de volta ao valor de antes
foreach ($antes as $t => $f) {
    if ($f['ai'] !== null && (int) Database::val("SELECT COALESCE(MAX(id),0) FROM `$t`") < (int) $f['ai']) Database::run("ALTER TABLE `$t` AUTO_INCREMENT = " . (int) $f['ai']);
}

// ---------- Conferência ----------
echo "\nConferência com a fotografia:\n";
$depois = $foto();
$dif = 0;
foreach ($antes as $t => $f) {
    $d = $depois[$t] ?? null;
    $igual = $d && $d['ck'] === $f['ck'] && $d['n'] === $f['n'];
    if (!$igual) { $dif++; printf("  DIFERENTE %-18s antes %d linhas, agora %d\n", $t, $f['n'], $d['n'] ?? -1); }
}
$sobra = array_values(array_diff($arquivos(), $estado['arquivos']));
echo $dif ? "  $dif tabela(s) diferente(s) (veja acima se é de outra pessoa)\n" : '  Todas as ' . count($antes) . " tabelas idênticas (CHECKSUM) ao início do teste.\n";
echo $sobra ? '  Arquivos que sobraram: ' . implode(', ', $sobra) . "\n" : "  Nenhum arquivo do teste sobrou.\n";
unlink($estadoArq);
exit($dif || $sobra ? 1 : 0);
