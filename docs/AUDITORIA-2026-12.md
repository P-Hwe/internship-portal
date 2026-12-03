# Auditoria — dezembro de 2026

Revisão completa de código, segurança, testes e documentação.

## Sincronização

`develop`, `hml` e `main` tinham o mesmo conteúdo; nada local sem enviar. Branches antigas locais
`feature/docker-compose` e `feature/tv-mode` divergem do remoto e foram deixadas como estavam.

## Bugs corrigidos

| # | Problema | Impacto | Correção |
|---|---|---|---|
| 1 | `?busca[]=x` (ou qualquer parâmetro como lista) derrubava páginas com erro 500 | Qualquer pessoa derrubava telas públicas e painéis | `index.php` descarta parâmetros que não são texto |
| 2 | Busca do mural diferenciava acentos ("estagio" não achava "Estágio") | Estudantes não achavam vagas | `texto_busca()` ignora acento e maiúsculas |
| 3 | Exportação CSV gerava aviso de depreciação no PHP 8.4 | Planilha viria com lixo ao atualizar o PHP | `fputcsv` com parâmetro de escape explícito |
| 4 | `database/seed.php`, `demo.php`, `migrate.php`, `gerar_sql.php` e `schema.php` rodavam se abertos pela web num servidor sem `.htaccess` | Criar admin / apagar dados pela URL | Só rodam pelo terminal (`PHP_SAPI`) |
| 5 | Trocar/redefinir senha não derrubava outras sessões | Quem já estava logado (ou um invasor) continuava dentro | Sessão guarda marca da senha; muda a senha, as outras caem |
| 6 | `login_tentativas` nunca era limpa | Tabela crescia para sempre | Cron apaga registros com mais de 1 dia |
| 7 | Painel do admin não contava empresas com parceria encerrada | Total não batia | `Stats::empresas()` + gráfico |
| 8 | Histórico mostrava sempre o Responsável, mesmo quando um Gestor/Recrutador agiu | Auditoria imprecisa | Coluna `historico.ator_usuario_id` (migration 010) |
| 9 | Desfazer a migration 000 apagava a tabela `migracoes` | Reaplicaria todas as migrations | 000 não pode mais ser desfeita |
| 10 | Funções de migration duplicadas em `helpers.php` e `schema.php`; Bootstrap carregava todos os arquivos de migration a cada acesso | Risco de divergência; custo em toda página | Fonte única; Bootstrap só compara nomes de arquivo |
| 11 | `.env.example` com uma linha ```` ``` ```` perdida | Confusão ao copiar | Removida |

## Limpeza

Removidos ~240 linhas de código morto: métodos `@deprecated` (nomes duplicados em português/inglês),
`class_alias`, `Models/Empresa.php`, `Models/EmpresaArea.php`, `Models/CompanyArea.php` (a tabela
`empresa_areas` nem existe), métodos sem uso em `Mailer` e `Upload`, apelidos de funções de migration.

## Análise estática

PHPStan estava no nível máximo, só olhava `app/`, e escondia 669 erros num baseline desatualizado.
Agora: nível 5, cobre `app`, `Models`, `Controllers`, `cron`, `database`, sem baseline, **0 erros**, e roda no CI.

## Testes: o que existia e o que existe

**Antes:** `tests/fluxo.php` e `tests/migracao.php` (só na branch `feature/qa`, pasta ignorada pelo
Git, nunca chegaram em `develop`). Testavam o projeto de verdade, mas estavam quebrados (usavam
classes e SQLite que não existem mais), escreviam no banco do `.env` (perigoso) e tinham
verificações que passavam sempre.

**Agora:** PHPUnit com 261 testes / ~1100 verificações, banco descartável em Docker, CI no GitHub.
Testes caixa-preta pelo servidor HTTP real, não pelo "caminho feliz" do código.
**Prova:** 6 defeitos inseridos de propósito (IDOR, CSRF, transição de estado, link `javascript:`,
limite de login, CNPJ mantido após encerrar parceria) — a suíte pegou os 6. Detalhes em [TESTES.md](TESTES.md).

## Pontos para decidir (não alterados)

- **Recrutador edita o perfil da empresa.** Hoje qualquer usuário da empresa pode. Ver [MANUTENCAO.md](MANUTENCAO.md#problemas-conhecidos--decisões).
- Commits antigos têm linhas `Co-Authored-By` de ferramenta de IA. Reescrever o histórico exigiria
  `push --force` em todas as branches; não foi feito.
- Branches locais antigas e um `stash` chamado `pre-sync` foram mantidos.

## Versão do PHP

A produção (cPanel, domínio `vagas.extensaoifsp.gru.br`) roda **PHP 8.3** (herdado do servidor), e o cron usa `ea-php83`.
Testes, CI e PHPStan foram fixados em 8.3 (PHPUnit 12, `config.platform.php = 8.3.0` no Composer) para testar exatamente o que roda em produção.
