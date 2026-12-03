# Arquitetura

PHP puro, sem framework. Cada pasta tem um papel fixo; não há mágica de container ou anotações.

Diagramas: [componentes](diagramas/componentes.puml), [banco de dados](diagramas/banco-de-dados.puml),
[requisição](diagramas/sequencia-requisicao.puml), [implantação](diagramas/implantacao.puml).

## Pastas

| Pasta / arquivo | Conteúdo |
|---|---|
| `index.php` | **Front controller.** Toda requisição passa por aqui: limpa `$_GET`, renova a sessão, descobre a rota, manda cabeçalhos de segurança, garante o banco atualizado e chama o controller. Também tem a **tabela de rotas** (`$rotas`: nome → `[Controller, método]`). |
| `config.php` | Lê o `.env`, define constantes (`POR_PAGINA`, `UPLOAD_MAX_MB`...), autoload de classes, sessão e funções globais (`e()`, `url()`, `redirect()`, `view()`, `render()`, `flash()`, `texto_busca()`). |
| `router.php` | Só para o servidor embutido (`php -S`): bloqueia pastas internas como o `.htaccess` faz no Apache. |
| `.htaccess` | Apache/cPanel: URLs limpas e bloqueio de `app/`, `database/`, `storage/`, `docs/`, `.env` etc. |
| `app/` | Classes de infraestrutura: `Router` (URL ↔ rota), `Database` (PDO), `Auth` (login, sessão, permissão), `Csrf`, `SecurityHeaders`, `Upload`, `Mailer` (SMTP próprio), `Notifier` (textos dos e-mails), `AuditLog` (histórico), `Status` (máquinas de estado), validadores (`CompanyForm`, `JobForm`, `Cnpj`, `Link`), `Bootstrap` (migrations automáticas), `helpers.php` (funções das migrations). |
| `Controllers/` | Um método por tela/ação. Lê `$_GET`/`$_POST`, chama Models, renderiza uma View. |
| `Models/` | Acesso ao banco e regras: `Vaga`, `Company`, `CompanyMember`, `Admin`, `PasswordReset`, `Visits`, `Notification`, `Stats`. |
| `Views/` | Templates PHP. `layouts/` (casca da página), `public/`, `company/`, `admin/`, `partials/`, `shared/`. Sempre escape com `e()`. |
| `database/` | `schema.php` (esquema completo + `migrar()`), `migrations/NNN_*.php`, scripts de terminal (`migrate.php`, `seed.php`, `demo.php`, `gerar_sql.php`). |
| `cron/rotina.php` | Tarefa diária: avisa vagas vencendo/expiradas e limpa tentativas de login antigas. |
| `storage/` | Arquivos privados gerados em execução: `termos/` e `convenios/` (PDFs), `mail/` (e-mails simulados), `erro.log`. **Fora do Git.** |
| `public/` | Arquivos estáticos: `css/`, `js/`, `img/`, `fonts/`, `uploads/` (logos, capas), `docs/termo-de-cooperacao.pdf`, `heartbeat.php` (mantém a sessão viva). |
| `tests/` | Suíte PHPUnit (veja [TESTES.md](TESTES.md)). |
| `env/` | Modelos de `.env` por ambiente (dev, hml, prod). |

## Caminho de uma requisição

1. Apache (`.htaccess`) ou `router.php` manda tudo que não é arquivo estático para `index.php`.
2. `config.php` carrega `.env`, constantes, autoload e abre a sessão.
3. `index.php` remove parâmetros de URL que não são texto (`?x[]=`), e `Auth::normalize()` derruba sessões ociosas ou vencidas.
4. `Router::resolver()` transforma `/painel/vagas/12` em rota `empresa-vaga` com `id=12`.
5. `SecurityHeaders::send()` manda CSP, `X-Frame-Options` etc.
6. `Bootstrap::ensure()` compara os arquivos de `database/migrations/` com a tabela `migracoes` e aplica o que faltar; cria o administrador principal se não houver nenhum.
7. O controller verifica acesso (`Auth::requireCompany()` / `Auth::requireAdmin()`), valida CSRF em POST (`Csrf::verify()`), chama os Models e faz `render()`/`view()` ou `redirect()`.
8. Qualquer exceção vira HTTP 500, registrada em `storage/erro.log` (em produção a tela mostra só uma mensagem genérica).

## Rotas

As URLs ficam em `app/Router.php` (`ROUTES`) e os controllers em `index.php` (`$rotas`). Resumo:

| Área | URLs | Controller |
|---|---|---|
| Público | `/`, `/vaga/{id}`, `/encerradas`, `/tv`, `/empresas`, `/empresa/{id}`, `/externo/{id}`, `/sobre` | `JobController`, `PartnersController` |
| Entrar / cadastro | `/empresa/login`, `/admin/login`, `/sair`, `/senha/esqueci`, `/senha/redefinir`, `/empresa/cadastro`, `/empresa/concluido` | `AuthController`, `CompanyController` |
| Painel da empresa | `/painel`, `/painel/vagas[/nova|/{id}|/{id}/editar|/{id}/encerrar]`, `/painel/perfil`, `/painel/usuarios`, `/painel/senha`, `/painel/desempenho`, `/painel/convenio[/arquivo]`, `/painel/encerrar-parceria` | `CompanyAreaController` |
| Painel da Coordenação | `/admin`, `/admin/vagas[/{id}]`, `/admin/empresas[/{id}]`, `/admin/aprovacoes`, `/admin/usuarios`, `/admin/desempenho`, `/admin/relatorios`, `/admin/atividade`, `/admin/acao` (POST), `/admin/termo/{id}`, `/admin/empresas/{id}/convenio`, `/admin/exportar`, `/admin/senha` | `AdminController` |

Com `PRETTY_URLS=0` o site usa `index.php?p=rota&id=12` (para servidores sem `mod_rewrite`).

### Swagger (contrato de cada rota)

O detalhe de cada rota (método, parâmetros, campos dos formulários com limites, quem pode acessar e
cada resposta: 200, 302, 404, 410, 419, arquivos e CSV) está em [`docs/api/openapi.yaml`](api/openapi.yaml)
(OpenAPI 3.1). O sistema responde HTML, não JSON; o Swagger serve como referência e checklist de testes.

- **Ver no navegador:** `php -S localhost:8081 -t docs/api` e abrir `http://localhost:8081` (Swagger UI;
  só a leitura, sem "Try it out", porque os POST exigem sessão e token CSRF).
- **Validar:** `npx @redocly/cli lint docs/api/openapi.yaml --config docs/api/redocly.yaml`.
- **Manter em dia:** `tests/Unit/OpenApiTest.php` falha se uma rota de `Router::ROUTES` não estiver no
  Swagger (ou se o Swagger tiver caminho que não existe). Rota nova = `ROUTES` + `index.php` + `openapi.yaml`.

## Banco de dados

MySQL 8 via PDO (`app/Database.php`). Todas as consultas usam parâmetros (`:nome`), nunca
concatenação de dados do usuário. `ATTR_EMULATE_PREPARES` fica **ligado** de propósito: várias
consultas repetem o mesmo parâmetro (ex.: `:hoje` duas vezes), o que o modo nativo não aceita.

Tabelas principais (detalhes em [banco-de-dados.puml](diagramas/banco-de-dados.puml)):

| Tabela | Guarda |
|---|---|
| `empresas` | Cadastro da empresa, status, termo enviado, convênio assinado |
| `empresa_usuarios` | Pessoas que entram no painel da empresa (Responsável, Gestor, Recrutador) |
| `vagas` | Vagas, status de moderação, datas de publicação e limite |
| `admins` | Coordenação/Secretaria (`raiz` = principal, `admin`) |
| `historico` | Linha do tempo de tudo que acontece com empresas, vagas e admins |
| `notificacoes` | Avisos internos do painel da Coordenação |
| `senha_resets` | Links/códigos de redefinição de senha (guardados como hash) |
| `login_tentativas` | Limite de tentativas de login (limpa pelo cron) |
| `acessos_log`, `emails_log`, `visitas` | Auditoria de acessos, e-mails enviados e contagem de visitas |
| `areas` | Áreas de atuação das vagas |
| `migracoes` | Quais migrations já foram aplicadas |

Banco novo: `schema.php` cria tudo já na versão final e marca as migrations como aplicadas.
Banco existente: só as migrations que faltam rodam. Por isso, **toda mudança de esquema vai nos dois
lugares** (veja [MANUTENCAO.md](MANUTENCAO.md#nova-coluna-ou-tabela)).

## Segurança (onde está cada proteção)

| Proteção | Onde |
|---|---|
| CSRF em todo POST | `Csrf::verify()` no início de cada ação POST |
| Senhas com `password_hash`; mesma resposta para e-mail inexistente | `Auth::login()` |
| Limite de tentativas (5 por e-mail+IP, 30 por IP em 15 min) | `Auth::login()` + tabela `login_tentativas` |
| Sessão: ociosidade (30 min admin / 2 h empresa), limite de 24 h, novo ID no login | `Auth::normalize()` |
| Troca de senha derruba as outras sessões | `Auth::passwordChanged()` |
| Isolamento entre empresas (IDOR) | consultas sempre filtradas por `empresa_id` da sessão |
| Uploads: tipo real (finfo), tamanho, nome aleatório, PDFs fora da pasta pública | `Upload` |
| Links externos só `http/https` | `Link` |
| XSS: escape em toda saída | `e()` nas Views; CSP nos painéis (`SecurityHeaders`) |
| CSV sem fórmulas (`=`, `+`, `-`, `@`) | `AdminController::exportar()` |
| Scripts de manutenção só pelo terminal | `PHP_SAPI !== 'cli'` no topo de cada script |
| LGPD: encerrar parceria apaga dados pessoais | `Company::encerrarParceria()` |
