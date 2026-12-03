# Guia de manutenção

Receitas para as mudanças mais comuns, convenções do código e problemas conhecidos.
Leia antes [ARQUITETURA.md](ARQUITETURA.md).

## Fluxo de trabalho

1. `git checkout develop && git pull`
2. `git checkout -b feature/minha-mudanca` (ou `fix/...`)
3. Codifique + escreva o teste. Rode `composer test:docker` e `composer analyse`.
4. Commit em português, no imperativo, dizendo o porquê: `fix: busca ignora acentos`.
   Prefixos: `feat`, `fix`, `refactor`, `test`, `docs`, `chore`.
5. Merge em `develop` → `hml` → `main` e publique ([AMBIENTES-E-DEPLOY.md](AMBIENTES-E-DEPLOY.md)).

## Receitas

### Nova tela

1. URL em `app/Router.php` → `ROUTES`: `'empresa-relatorio' => 'painel/relatorio'` (use `{id}` para números).
2. Controller em `index.php` → `$rotas`: `'empresa-relatorio' => ['CompanyAreaController', 'relatorio']`.
3. Método no controller:

   ```php
   /** GET /painel/relatorio */
   public function relatorio(): void
   {
       $emp = Auth::requireCompany();                       // ou Auth::requireAdmin()
       $this->page('company/report', ['emp' => $emp, 'dados' => ...], 'relatorio', 'Relatório');
   }
   ```

4. View em `Views/company/report.php`. Toda saída com `e($valor)`. Links com `url('rota', ['id' => 1])`.
5. Teste em `tests/Feature/` (acesso negado para quem não pode + tela abre) e adicione a URL em `PageSmokeTest`.

### Formulário / ação POST

```php
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Csrf::verify();                                    // sempre primeiro
    $id = (int) ($_POST['id'] ?? 0);
    $v = Vaga::daEmpresaPorId((int) $emp['id'], $id);  // sempre filtrar pela empresa da sessão
    if (!$v) Auth::deny('vaga');
    // ... altera
    flash('ok', 'Feito.');
    redirect('empresa-vagas');                         // POST → redirect → GET
}
```

No formulário da View: `<?= csrf_field() ?>`.

### Nova coluna ou tabela

O esquema existe em **dois lugares** e os dois precisam mudar:

1. `database/schema.php` → `schema_sql()`: a coluna no `CREATE TABLE` (para bancos novos).
2. Nova migration `database/migrations/011_<descricao>.php` (para bancos que já existem, como produção):

   ```php
   <?php
   return [
       'up' => function (PDO $pdo) {
           add_coluna('vagas', 'salario_max', 'DECIMAL(10,2) NULL');
       },
       'down' => function (PDO $pdo) {
           $pdo->exec('ALTER TABLE vagas DROP COLUMN salario_max');
       },
   ];
   ```

   Funções disponíveis (`app/helpers.php`): `tabela_existe`, `coluna_existe`, `add_coluna`, `indice_existe`, `criar_indice`.
   Faça o `up` funcionar se rodar duas vezes. **Nunca edite uma migration já publicada**; crie outra.
3. Teste: `MigrationsTest` já confere que toda migration fica registrada. Para mudanças delicadas,
   copie `testMigration010UpgradesAnExistingDatabase`.

O site aplica as migrations sozinho no primeiro acesso depois do deploy.

### Mudar uma regra de estado

Edite as transições em `app/Status.php` (`JOB_TRANSITIONS` / `COMPANY_TRANSITIONS`). `StatusTest` tem a
matriz completa de transições permitidas e proibidas: atualize-a junto, de propósito.
Atualize também `docs/diagramas/estados-*.puml` e `docs/REGRAS-DE-NEGOCIO.md`.

### Novo e-mail

1. Método em `app/Notifier.php` usando `Mailer::layout($titulo, $html, [$textoBotao, $url])` e `Mailer::send($para, $assunto, $html)`.
   Escape dados do usuário com `e()`. Links absolutos com `url_abs()`.
2. Chame no controller/model depois da ação.
3. Em dev (`MAIL_DRIVER=log`) o e-mail vira um arquivo HTML em `storage/mail/`.

### Registrar no histórico

`AuditLog::record($entidade, $id, $acao, $de, $para, $atorTipo, $atorId, $detalhe)`. O usuário da
empresa que agiu é gravado sozinho. Para a frase aparecer bonita no painel, adicione a ação em
`AuditLog::ACTION_VERBS` (e `ACTION_LABELS`, se aparece na linha do tempo).

### Upload de arquivo

Sempre `Upload::save($_FILES['campo'] ?? null, ['application/pdf'], $pasta, $obrigatorio, $maxMb)`.
Ele confere o tipo real, tamanho e gera nome aleatório. Documentos privados ficam em `storage/`
e são entregues por `Upload::send()` depois de checar a permissão.

## Convenções

- Classes novas em inglês (`CompanyMember`, `AuditLog`); muitos nomes antigos estão em português
  (`Vaga`, `mudarStatus`). Não renomeie código antigo sem motivo: mantenha o padrão do arquivo.
- Textos de tela e e-mail em português, tom direto, sem jargão.
- Consultas só com parâmetros (`Database::all('... WHERE id = :id', ['id' => $id])`). Nunca concatene valor do usuário.
- Nada de `echo` de dado sem `e()`.
- Datas no banco em `Y-m-d H:i:s` (`Database::now()`); na tela, `data_br()`.
- Formatação: `vendor/bin/php-cs-fixer fix` e `vendor/bin/phpcs`.
- PHPStan no nível 5 sem baseline: erro novo se corrige, não se ignora.
- Não commite `.env`, `storage/*`, `public/uploads/*`.

## Problemas conhecidos / decisões

| Assunto | Situação |
|---|---|
| Recrutador pode editar o perfil da empresa | Comportamento atual. Se não for desejado, restrinja em `CompanyAreaController::perfil()` com `CompanyMember::canManageUsers()`. |
| `ATTR_EMULATE_PREPARES` ligado | Necessário: consultas repetem parâmetros nomeados. Não desligue sem revisar todas. |
| Filtros da página inicial em PHP (não SQL) | Suficiente para centenas de vagas. Se crescer muito, mover para `WHERE` em `Vaga::publicas()`. |
| `fileinfo` | Precisa estar ativa no PHP (validação de upload). |
