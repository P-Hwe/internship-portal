<?php
/**
 * Verificação em PRODUÇÃO sem deixar rastro no banco.
 *
 *   php tests/producao/verificar.php --confirmo
 *
 * Cria dados fictícios (e-mails @verificacao.invalid) DENTRO de uma transação, testa os fluxos e as
 * validações com o PHP e o MySQL reais do servidor e, no fim, desfaz tudo (ROLLBACK).
 * E-mails ficam em modo "log" (nada é enviado) e os arquivos de log gerados são apagados.
 * Antes e depois compara contagem e maior id de todas as tabelas: precisam ser iguais.
 * Só roda pelo terminal. A pasta tests/ é bloqueada na web.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
if (!in_array('--confirmo', $argv ?? [], true)) {
    fwrite(STDERR, "Uso: php tests/producao/verificar.php --confirmo\n");
    exit(2);
}
putenv('MAIL_DRIVER=log');                     // nada de e-mail de verdade durante a verificação
require_once __DIR__ . '/../../config.php';
require_once ROOT_PATH . '/database/schema.php';
ini_set('session.use_cookies', '0');
ini_set('session.cache_limiter', '');
session_start();
ob_start();                                    // sem isso, o login no terminal avisa "headers already sent"

$falhas = 0;
$ok = function (bool $cond, string $o) use (&$falhas): void {
    echo ($cond ? "  OK     " : "  FALHA  ") . $o . "\n";
    if (!$cond) $falhas++;
};
$secao = fn(string $t) => print("\n== $t ==\n");

// ---------- Fotografia do banco ----------
$tabelas = array_column(Database::all('SELECT TABLE_NAME AS t, ENGINE AS e FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()'), 'e', 't');
$naoInno = array_keys(array_filter($tabelas, fn($e) => strcasecmp((string) $e, 'InnoDB') !== 0));
if ($naoInno) {
    fwrite(STDERR, 'Recusado: tabelas sem suporte a ROLLBACK (não InnoDB): ' . implode(', ', $naoInno) . "\n");
    exit(1);
}
$foto = function () use ($tabelas): array {
    $r = [];
    foreach (array_keys($tabelas) as $t) {
        $temId = (bool) Database::val("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t AND COLUMN_NAME = 'id'", ['t' => $t]);
        $r[$t] = Database::val("SELECT CONCAT(COUNT(*), '/', " . ($temId ? 'COALESCE(MAX(id),0)' : "''") . ") FROM `$t`");
    }
    return $r;
};
$antes = $foto();
$mailDir = ROOT_PATH . '/storage/mail';
$mailDirExistia = is_dir($mailDir);
$listarMails = fn() => is_dir($mailDir) ? array_values(array_diff(scandir($mailDir), ['.', '..'])) : [];
$mailsAntes = $listarMails();
echo "Banco: " . count($tabelas) . " tabelas (todas InnoDB). PHP " . PHP_VERSION . ". APP_ENV=" . app_env() . "\n";

$pdo = Database::pdo();
$pdo->beginTransaction();
try {
    $sufixo = bin2hex(random_bytes(3));
    $dom = "@verificacao-$sufixo.invalid";
    $senha = 'Verifica' . random_int(1000, 9999) . 'x';

    // ---------- Validações de formulário (não gravam nada) ----------
    $secao('Validações do cadastro de empresa');
    [, $erros] = CompanyForm::validate(['cnpj' => '11.111.111/1111-11', 'email' => 'nao-e-email', 'senha' => '123', 'senha2' => '456', 'nome' => '', 'uf' => 'XX'], [], 'cadastro');
    $ok(isset($erros['cnpj']), 'CNPJ inválido é recusado');
    $ok(isset($erros['email']), 'E-mail inválido é recusado');
    $ok(isset($erros['senha']), 'Senha fraca é recusada');
    $ok(count($erros) >= 4, 'Campos obrigatórios vazios geram erro (' . count($erros) . ' erros)');
    $ok(!CompanyForm::passwordStrong('abcdefgh') && !CompanyForm::passwordStrong('12345678') && CompanyForm::passwordStrong('abc12345'), 'Regra de senha: 8+ caracteres com letras e números');
    $ok(Cnpj::isValid('11.222.333/0001-81') && !Cnpj::isValid('11.222.333/0001-82'), 'Dígitos verificadores do CNPJ');

    $secao('Validações do formulário de vaga');
    $vagaBase = [
        'titulo' => 'Estágio de verificação', 'tipo' => 'Estágio', 'area' => 'Tecnologia da Informação', 'area_outra' => '',
        'modalidade' => 'Híbrido', 'local' => 'Guarulhos/SP',
        'descricao' => "Vaga fictícia criada pela verificação automática.\nSegunda linha.\nTerceira linha.",
        'requisitos' => "Cursando ADS", 'requisitos_desejaveis' => '', 'beneficios' => '', 'atividades' => '',
        'remuneracao_tipo' => 'valor', 'bolsa' => '1.800,00', 'carga_horas_dia' => '6', 'dias' => ['seg', 'ter', 'qua', 'qui', 'sex'],
        'carga_turno' => 'tarde', 'data_publicacao' => date('Y-m-d'), 'data_limite' => date('Y-m-d', strtotime('+30 days')),
        'link_plataforma' => '', 'link_candidatura' => '', 'link_site' => '', 'link_linkedin' => '', 'contato' => "vagas$dom",
    ];
    [, $e1] = JobForm::validate(['link_candidatura' => 'javascript:alert(1)', 'link_plataforma' => 'outra'] + $vagaBase, []);
    $ok($e1 !== [], 'Link "javascript:" na candidatura é recusado');
    [, $e2] = JobForm::validate(['data_limite' => date('Y-m-d', strtotime('-1 day'))] + $vagaBase, []);
    $ok($e2 !== [], 'Prazo no passado é recusado');
    [, $e3] = JobForm::validate(['titulo' => ''] + $vagaBase, []);
    $ok(isset($e3['titulo']), 'Título vazio é recusado');
    [$dadosVaga, $e4] = JobForm::validate($vagaBase, []);
    $ok($e4 === [], 'Vaga válida passa na validação' . ($e4 ? ' (' . implode('; ', $e4) . ')' : ''));

    // ---------- Fluxo da empresa ----------
    $secao('Cadastro e aprovação de empresa (fictícia)');
    do { $cnpj = Cnpj::complete(str_pad((string) random_int(10000000, 99999999), 8, '0', STR_PAD_LEFT) . '0001'); } while (Company::porCnpj($cnpj));
    $empId = Company::criar([
        'cnpj' => $cnpj, 'email' => "rh$dom", 'senha' => $senha, 'termo_arquivo' => 'verificacao.pdf',
        'razao_social' => 'Verificação Automática Ltda', 'nome' => "Verificação $sufixo", 'descricao' => 'Empresa fictícia da verificação em produção.',
        'segmento' => 'Serviços', 'porte' => 'Microempresa', 'cep' => '07115000', 'logradouro' => 'Rua Fictícia', 'numero' => '1',
        'bairro' => 'Centro', 'cidade' => 'Guarulhos', 'uf' => 'SP', 'responsavel' => 'Pessoa Fictícia', 'cargo' => 'RH', 'telefone' => '1120000000',
    ]);
    $emp = Company::porId($empId);
    $ok($emp['status'] === Status::E_PENDENTE, 'Empresa nova entra como pendente');
    $ok(!Company::podePublicar($emp), 'Empresa pendente não pode publicar');
    $ok(Company::mudarStatus($empId, Status::E_ENCERRADA, null, 'admin', null) === false, 'Transição proibida (pendente → encerrada) é recusada');
    $ok(Company::mudarStatus($empId, Status::E_APROVADA, null, 'admin', null), 'Coordenação aprova');
    $ok(!Company::podePublicar(Company::porId($empId)), 'Aprovada SEM convênio ainda não publica');
    Database::update('empresas', $empId, ['convenio_arquivo' => 'verificacao-convenio.pdf', 'convenio_assinado_em' => Database::now()]);
    $ok(Company::podePublicar(Company::porId($empId)), 'Com convênio anexado pode publicar');
    Notifier::empresaAvaliada(Company::porId($empId));
    $ok(Mailer::$failures === 0, 'E-mail de aprovação montado (modo log, não enviado)');

    $secao('Login e sessão');
    [$u, $err] = Auth::login('empresa', "RH$dom", 'senha-errada-1');
    $ok($u === null && $err === 'E-mail ou senha incorretos.', 'Senha errada: mensagem genérica');
    [, $err] = Auth::login('empresa', "ninguem$dom", 'qualquer1');
    $ok($err === 'E-mail ou senha incorretos.', 'E-mail inexistente: mesma mensagem (não revela cadastro)');
    [$u, $err] = Auth::login('empresa', "  RH$dom ", $senha);
    $ok($u !== null && $err === null && Auth::role() === 'empresa', 'Senha certa entra (e-mail sem diferenciar maiúsculas/espaços)');
    $membro = Auth::companyMember();

    $secao('Vaga: criação, moderação e mural');
    $vagaId = Vaga::criar($dadosVaga, $empId);
    $v = Vaga::porId($vagaId);
    $ok($v['status'] === Status::V_AGUARDANDO, 'Vaga nova fica em análise');
    $ok(Vaga::visivelPorId($vagaId) === null, 'Vaga em análise não aparece no mural');
    $ok((int) Database::val("SELECT ator_usuario_id FROM historico WHERE entidade = 'vaga' AND entidade_id = :i AND acao = 'criada'", ['i' => $vagaId]) === (int) $membro['id'],
        'Histórico registra QUEM criou a vaga');
    $ok(Vaga::mudarStatus($vagaId, Status::V_ENCERRADA, null, 'admin', null) === false, 'Transição proibida (em análise → encerrada) é recusada');
    $ok(Vaga::mudarStatus($vagaId, Status::V_APROVADA, null, 'admin', null), 'Coordenação aprova a vaga');
    $publicas = Vaga::publicas();
    $ok(in_array($vagaId, array_map('intval', array_column($publicas, 'id')), true), 'Vaga aprovada aparece no mural');
    $achou = array_filter($publicas, fn($x) => str_contains(texto_busca($x['titulo']), texto_busca('ESTAGIO DE VERIFICACAO')));
    $ok($achou !== [], 'Busca ignora acentos e maiúsculas');
    $ok(Vaga::mudarStatus($vagaId, Status::V_ENCERRADA, null, 'empresa', $empId), 'Empresa encerra a vaga');
    $ok(Vaga::mudarStatus($vagaId, Status::V_APROVADA, null, 'admin', null) === false, 'Vaga encerrada não volta');

    $secao('Usuários da empresa e permissões');
    [$recId] = CompanyMember::create($empId, 'Recrutador Fictício', "recrutador$dom", CompanyMember::MEMBER, (int) $membro['id']);
    $rec = CompanyMember::find($recId);
    $ok(!CompanyMember::canManageUsers($rec) && !CompanyMember::canSeeDashboard($rec), 'Recrutador não gerencia usuários nem vê desempenho');
    $ok(CompanyMember::canManageUsers($membro) && CompanyMember::isPrincipal($membro), 'Responsável gerencia usuários');
    $ok(CompanyMember::emailTaken("recrutador$dom"), 'E-mail de usuário fica reservado');

    $secao('Redefinição de senha e sessões');
    $ok(PasswordReset::request('empresa', "ninguem$dom") === null, 'Pedido para e-mail inexistente não gera link');
    $pedido = PasswordReset::request('empresa', "rh$dom");
    $ok($pedido !== null && strlen($pedido['codigo']) === 6, 'Pedido gera link e código de 6 dígitos');
    $ok(PasswordReset::findByToken('empresa', 'token-falso') === null, 'Token falso é recusado');
    $reset = PasswordReset::findByToken('empresa', $pedido['token']);
    $ok($reset !== null, 'Token verdadeiro é aceito');
    $sessaoAntiga = $_SESSION;
    $_SESSION = [];                                     // outra pessoa redefine (sem estar logada)
    PasswordReset::complete($reset, $senha . 'N');
    $ok(PasswordReset::findByToken('empresa', $pedido['token']) === null, 'Link não pode ser usado duas vezes');
    $_SESSION = $sessaoAntiga;                          // volta à sessão aberta antes da troca
    $ok(Auth::empresa() === null, 'Sessão aberta antes da troca de senha cai');
    [, $err] = Auth::login('empresa', "rh$dom", $senha);
    $ok($err !== null, 'Senha antiga não entra mais');
    [$u] = Auth::login('empresa', "rh$dom", $senha . 'N');
    $ok($u !== null, 'Senha nova entra');

    $secao('Limite de tentativas de login');
    $bloqueou = false;
    for ($i = 0; $i < 7; $i++) {
        [, $err] = Auth::login('empresa', "alvo$dom", 'errada' . $i);
        if (str_starts_with((string) $err, 'Muitas tentativas')) { $bloqueou = true; break; }
    }
    $ok($bloqueou && $i === 5, 'Bloqueia na 6ª tentativa errada');

    $secao('Painel e estatísticas');
    $s = Stats::empresas();
    $ok($s['total'] === $s['pendente'] + $s['aprovada'] + $s['reprovada'] + $s['bloqueada'] + $s['encerrada'], 'Totais de empresas batem (inclui encerradas)');
    $ok(AuditLog::recent(5) !== [], 'Histórico recente carrega');
} catch (Throwable $t) {
    $falhas++;
    echo "\n  ERRO   " . get_class($t) . ': ' . $t->getMessage() . ' em ' . basename($t->getFile()) . ':' . $t->getLine() . "\n";
} finally {
    if ($pdo->inTransaction()) $pdo->rollBack();
    foreach (array_diff($listarMails(), $mailsAntes) as $f) @unlink("$mailDir/$f");
    if (!$mailDirExistia && is_dir($mailDir) && $listarMails() === []) @rmdir($mailDir);   // a pasta foi criada pelo modo log
    $_SESSION = [];
    session_destroy();
}

// ---------- Banco igual ao de antes? ----------
echo "\n== Limpeza ==\n";
$depois = $foto();
$dif = array_keys(array_diff_assoc($depois, $antes));
$ok($dif === [], $dif ? 'Banco MUDOU em: ' . implode(', ', $dif) : 'Banco idêntico ao de antes (contagens e maiores ids de ' . count($antes) . ' tabelas)');
$ok(array_diff($listarMails(), $mailsAntes) === [] && is_dir($mailDir) === $mailDirExistia, 'Nenhum arquivo ou pasta de e-mail sobrou');

echo "\n" . ($falhas ? "RESULTADO: $falhas falha(s)\n" : "RESULTADO: tudo OK\n");
ob_end_flush();
exit($falhas ? 1 : 0);
