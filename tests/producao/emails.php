<?php
/**
 * Testa TODOS os avisos por e-mail com o SMTP real da produção, sem escrever para ninguém de verdade.
 *
 *   php tests/producao/emails.php --para=caixa-de-teste@exemplo.com --confirmo [--so=5,8,14] [--intervalo=15]
 *
 * --so=        só os avisos com esses números (a ordem da lista abaixo, a partir de 1);
 * --intervalo= segundos de pausa entre um aviso e outro (padrão 0, tudo de uma vez).
 * Cada e-mail mostra a resposta do SMTP ("250 OK id=..."): é o id para pedir o rastreio ao provedor.
 *
 * Todos os e-mails vão só para --para (MAIL_REDIRECT_TO); o destinatário original aparece mascarado no
 * assunto. Os dados usados são fictícios (VERIFICACAO-EMAIL) e as linhas que os avisos gravam
 * (notificacoes, emails_log) ficam numa transação desfeita no fim. Confira a caixa de entrada depois.
 * Só roda pelo terminal. A pasta tests/ é bloqueada na web.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$para = ''; $so = []; $intervalo = 0;
foreach ($argv ?? [] as $a) {
    if (str_starts_with($a, '--para=')) $para = substr($a, 7);
    if (str_starts_with($a, '--so=')) $so = array_map('intval', explode(',', substr($a, 5)));
    if (str_starts_with($a, '--intervalo=')) $intervalo = max(0, (int) substr($a, 12));
}
if (!filter_var($para, FILTER_VALIDATE_EMAIL) || !in_array('--confirmo', $argv ?? [], true)) {
    fwrite(STDERR, "Uso: php tests/producao/emails.php --para=caixa@exemplo.com --confirmo\n");
    exit(2);
}
putenv('MAIL_REDIRECT_TO=' . $para);
require_once __DIR__ . '/../../config.php';
if (Mailer::redirectTo() !== $para) { fwrite(STDERR, "Redirecionamento não ativou; nada enviado.\n"); exit(1); }

echo 'Driver: ' . Mailer::mode() . ' | SMTP ' . env('SMTP_HOST', '-') . ':' . env('SMTP_PORT', '-') . ' (' . env('SMTP_SECURE', '-') . ') | De: ' . env('MAIL_FROM', '-')
    . ' | APP_URL: ' . env('APP_URL', '-') . "\nTodos os e-mails vão para: $para\n\n";
if (Mailer::mode() !== 'smtp') echo "AVISO: MAIL_DRIVER não é smtp; os e-mails NÃO saem do servidor.\n\n";

$tabelas = array_column(Database::all('SELECT TABLE_NAME AS t FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()'), 't');
$foto = function () use ($tabelas): array {
    $r = [];
    foreach ($tabelas as $t) $r[$t] = Database::val("SELECT CONCAT(COUNT(*), '/', COALESCE(MAX(id),0)) FROM `$t`");
    return $r;
};
$antes = $foto();

$hoje = date('Y-m-d');
$co = ['id' => 999999, 'nome' => 'Empresa VERIFICACAO-EMAIL', 'cnpj' => '51197022000124', 'responsavel' => 'Responsável Teste',
    'email' => 'empresa@verificacao-email.invalid', 'email_contato' => 'contato@verificacao-email.invalid', 'telefone' => '11999990000',
    'status' => 'aprovada', 'motivo' => 'Motivo de teste (VERIFICACAO-EMAIL).'];
$admin = ['id' => 999999, 'nome' => 'Admin Teste VERIFICACAO-EMAIL', 'email' => 'admin@verificacao-email.invalid', 'papel' => 'admin'];
$member = ['id' => 999999, 'nome' => 'Recrutador Teste VERIFICACAO-EMAIL', 'email' => 'recrutador@verificacao-email.invalid', 'papel' => 'membro'];
$job = ['id' => 999999, 'titulo' => 'Vaga VERIFICACAO-EMAIL', 'tipo' => 'Estágio', 'area' => 'Tecnologia', 'codigo' => 'VG-TESTE',
    'data_publicacao' => $hoje, 'data_limite' => date('Y-m-d', strtotime('+20 days')), 'status' => 'aprovada', 'motivo' => 'Motivo de teste (VERIFICACAO-EMAIL).'];

$casos = [
    'Empresa cadastrada (Coordenação + empresa)' => fn() => Notifier::empresaCadastrada($co),
    'Empresa aprovada'                           => fn() => Notifier::empresaAvaliada($co),
    'Empresa reprovada'                          => fn() => Notifier::empresaAvaliada(['status' => 'reprovada'] + $co),
    'Empresa bloqueada'                          => fn() => Notifier::empresaAvaliada(['status' => Status::E_BLOQUEADA] + $co),
    'Convênio assinado (2 contatos)'             => fn() => Notifier::convenioAssinado($co),
    'Parceria encerrada (empresa + Coordenação)' => fn() => Notifier::parceriaEncerrada(999999, ['nome' => $co['nome'], 'emails' => [$co['email']], 'vagas' => 1]),
    'Vaga enviada (Coordenação + empresa)'       => fn() => Notifier::vagaEnviada($job, $co),
    'Vaga reenviada (Coordenação + empresa)'     => fn() => Notifier::vagaReenviada($job, $co),
    'Vaga aprovada'                              => fn() => Notifier::vagaAvaliada($job, $co),
    'Vaga não aprovada'                          => fn() => Notifier::vagaAvaliada(['status' => 'rejeitada'] + $job, $co),
    'Vaga encerrada pela Coordenação'            => fn() => Notifier::vagaAvaliada(['status' => 'encerrada'] + $job, $co),
    'Vaga perto do prazo (cron)'                 => fn() => Notifier::vagaVencendo($job, $co),
    'Vaga encerrada por prazo (cron)'            => fn() => Notifier::vagaEncerrada($job, $co),
    'Usuário da empresa criado'                  => fn() => Notifier::membroCriado($member, $co, 'Responsável Teste', 'SenhaProvisoria1', str_repeat('a', 40)),
    'Novo usuário (aviso à Coordenação)'         => fn() => Notifier::membroCoordenacao($member, $co, 'Responsável Teste', 'novo'),
    'Cargo alterado (aviso à Coordenação)'       => fn() => Notifier::membroCoordenacao($member, $co, 'Responsável Teste', 'permissao'),
    'Usuário desativado'                         => fn() => Notifier::membroStatus($member, $co, 'desativado', 'Responsável Teste', 'Motivo de teste.'),
    'Usuário reativado'                          => fn() => Notifier::membroStatus($member, $co, 'reativado', 'Responsável Teste'),
    'Usuário removido'                           => fn() => Notifier::membroStatus($member, $co, 'excluido', 'Responsável Teste'),
    'Cargo do usuário mudou'                     => fn() => Notifier::membroStatus($member, $co, 'permissao', 'Responsável Teste'),
    'Redefinição de senha (empresa)'             => fn() => Notifier::senhaRedefinicao('empresa', $member, str_repeat('b', 40), '123456'),
    'Redefinição de senha (admin)'               => fn() => Notifier::senhaRedefinicao('admin', $admin, str_repeat('c', 40), '654321'),
    'Senha alterada'                             => fn() => Notifier::senhaAlterada('empresa', $member),
    'Admin criado'                               => fn() => Notifier::adminCriado($admin, ['nome' => 'Coordenação Teste'], 'SenhaProvisoria1', str_repeat('d', 40)),
    'Admin principal criado (instalação)'        => fn() => Notifier::rootCriado($admin, 'SenhaProvisoria1', str_repeat('e', 40)),
    'Admin desativado'                           => fn() => Notifier::adminStatus($admin, 'desativado', ['nome' => 'Coordenação Teste']),
    'Admin reativado'                            => fn() => Notifier::adminStatus($admin, 'reativado', ['nome' => 'Coordenação Teste']),
    'Admin excluído'                             => fn() => Notifier::adminStatus($admin, 'excluido', ['nome' => 'Coordenação Teste']),
    'Admin promovido a principal'                => fn() => Notifier::adminStatus($admin, 'promovido', ['nome' => 'Coordenação Teste']),
    'Admin deixou de ser principal'              => fn() => Notifier::adminStatus($admin, 'rebaixado', ['nome' => 'Coordenação Teste']),
];

$pdo = Database::pdo();
$pdo->beginTransaction();
$falhas = 0; $total = 0; $inicio = microtime(true);
try {
    $n = 0;
    foreach ($casos as $nome => $chamar) {
        $n++;
        if ($so && !in_array($n, $so, true)) continue;
        if ($intervalo && $total) sleep($intervalo);
        Mailer::$replies = [];
        $antesEnvio = (int) Database::val('SELECT COALESCE(MAX(id),0) FROM emails_log');
        $f0 = Mailer::$failures; $t0 = microtime(true);
        try { $chamar(); } catch (Throwable $e) { Mailer::$failures++; Mailer::$lastError = $e->getMessage(); }
        $enviados = Database::all('SELECT assunto, status, erro FROM emails_log WHERE id > :i ORDER BY id', ['i' => $antesEnvio]);
        $erro = Mailer::$failures > $f0;
        $total += count($enviados);
        if ($erro || !$enviados) $falhas++;
        printf("  %2d %-6s %-45s %d e-mail(s) %4.1fs%s\n", $n, $erro || !$enviados ? 'FALHA' : 'OK', $nome, count($enviados), microtime(true) - $t0,
            $erro ? '  ' . Mailer::$lastError : '');
        foreach ($enviados as $i => $m) {
            echo '           - ' . date('H:i:s') . ' ' . $m['status'] . ': ' . $m['assunto']
                . (isset(Mailer::$replies[$i]) ? '  <' . Mailer::$replies[$i] . '>' : '') . "\n";
        }
    }
} finally {
    $pdo->rollBack();
}
$depois = $foto();
echo "\n$total e-mails em " . round(microtime(true) - $inicio) . "s. Avisos com falha: $falhas de " . ($so ? count($so) : count($casos)) . ".\n";
echo $antes === $depois ? "Banco idêntico ao de antes (ROLLBACK).\n" : "ATENÇÃO: o banco mudou durante o teste (outra pessoa usando o site?).\n";
exit($falhas ? 1 : 0);
