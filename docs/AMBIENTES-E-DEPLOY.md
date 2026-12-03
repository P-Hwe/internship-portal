# Ambientes e deploy

Diagrama: [implantacao.puml](diagramas/implantacao.puml)

## Branches

```
feature/* ou fix/*  →  develop  →  hml  →  main  →  produção (cPanel)
```

| Branch | Uso |
|---|---|
| `feature/<nome>`, `fix/<nome>`, `test/<nome>` | Trabalho do dia a dia. Uma branch por assunto. |
| `develop` | Integração. Tudo que está pronto e testado entra aqui (merge `--no-ff`). |
| `hml` | Homologação: o que vai para produção na próxima publicação. |
| `main` | **Produção.** O cPanel puxa desta branch. Só entra o que passou por `hml`. |

O GitHub Actions (`.github/workflows/tests.yml`) roda PHPStan + PHPUnit em todo push para
`develop`, `hml`, `main` e em todo pull request. Não publique se estiver vermelho.

## `.env`

O sistema lê a configuração do arquivo `.env` na raiz (nunca vai para o Git). Modelos prontos:
`env/dev.env.example`, `env/hml.env.example`, `env/prod.env.example`. Explicação de cada variável:
`.env.example`.

| Variável | Para quê |
|---|---|
| `APP_ENV` | `dev`, `hml` ou `prod`. Em `prod` erros não mostram detalhes e scripts de demonstração recusam rodar. |
| `APP_URL`, `APP_BASE_PATH` | Endereço público (usado nos links dos e-mails) e subpasta, se houver. |
| `PRETTY_URLS` | `1` = URLs limpas (`/vaga/12`); `0` = `index.php?p=vaga&id=12`. |
| `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASSWORD` | MySQL. |
| `MAIL_DRIVER` | `log` (grava em `storage/mail/`, para dev), `smtp` (produção) ou `mail`. |
| `MAIL_FROM`, `MAIL_FROM_NAME`, `MAIL_REPLY_TO`, `SMTP_*` | Remetente e servidor SMTP. |
| `MAIL_REDIRECT_TO` | Homologação/testes: todos os e-mails vão só para este endereço (o destinatário real aparece mascarado no assunto). **Vazio em produção.** |
| `ADMIN_EMAIL` | Cria o administrador principal no primeiro acesso. |
| `ADMIN_NOTIFY_EMAIL` | E-mails extras (vírgula) que recebem avisos de novas empresas/vagas. |
| `SESSION_IDLE_ADMIN`, `SESSION_IDLE_EMPRESA` | Segundos sem uso até a sessão cair (padrão 1800 e 7200). |
| `TRUST_PROXY` | `1` só se houver proxy reverso confiável na frente (lê `X-Forwarded-Proto`). |
| Opcionais (`config.php`) | `POR_PAGINA`, `PAGINA_PER_PAGE`, `CARROSSEL_MAX`, `DIAS_VAGA_NOVA`, `DIAS_VAGA_VENCENDO`, `AREA_MIN_VAGAS`, `DIAS_RECRUTADOR_ATIVO`, `UPLOAD_MAX_MB`. |

## Publicar em produção (cPanel)

O cPanel tem o repositório `internship-portal` clonado em **Git™ Version Control**, na pasta `public_html/vagas`, branch `main`. Essa pasta é a raiz do domínio `vagas.extensaoifsp.gru.br`, então o pull já publica (não há `.cpanel.yml`; o aviso "The system cannot deploy" do cPanel é esperado e pode ser ignorado).

1. Garanta que o CI está verde em `main` (aba *Actions* do GitHub).
2. No cPanel: **Git™ Version Control → Manage** no repositório → aba **Pull or Deploy** →
   **Update from Remote**.
3. Abra <https://vagas.extensaoifsp.gru.br/>. No primeiro acesso depois do pull, o `Bootstrap` aplica sozinho as migrations novas.
4. Confira: página inicial, login da empresa, login da Coordenação, e `storage/erro.log` (pelo
   Gerenciador de Arquivos) sem erros novos.

Produção **não** precisa de `composer install`: o sistema não usa a pasta `vendor/` (só os testes e o
PHPStan usam).

### Primeira instalação num servidor novo

1. cPanel → **MySQL® Databases**: crie banco e usuário, dê todas as permissões.
2. cPanel → **Select PHP Version**: PHP 8.3 ou mais novo (produção hoje: 8.3, herdado do servidor) com `pdo_mysql`, `mbstring`, `fileinfo`, `openssl`.
3. **Git™ Version Control → Create**: clone `https://github.com/P-Hwe/internship-portal.git`, branch `main`,
   na pasta do domínio.
4. Crie o `.env` a partir de `env/prod.env.example` (Gerenciador de Arquivos).
5. Garanta que `storage/` (e subpastas `termos`, `convenios`, `mail`) e `public/uploads/` podem ser escritas pelo PHP.
6. Abra o site: as tabelas são criadas e o administrador principal recebe a senha por e-mail.
   Se o e-mail falhar, rode `php database/seed.php` no **Terminal** do cPanel para ver a senha provisória.

### Desfazer uma publicação

No computador: `git revert <commit>` em `main`, push e **Update from Remote** de novo. Migrations
já aplicadas **não** são desfeitas sozinhas; se for preciso, rode no Terminal do cPanel
`php database/migrate.php down` (desfaz a última) — antes faça backup do banco.

## Cron (tarefa diária)

cPanel → **Trabalhos Cron**, uma vez por dia. Em produção já existe (07:00):

```
/usr/local/bin/ea-php83 /home3/extensaoifspgru/public_html/vagas/cron/rotina.php >/dev/null 2>&1
```

Ela avisa as empresas sobre vagas perto do prazo e expiradas, e apaga tentativas de login com mais de 1 dia.

## Migrations pelo terminal

```
php database/migrate.php status   # lista aplicadas [x] e pendentes [ ]
php database/migrate.php          # aplica as pendentes
php database/migrate.php down     # desfaz a última (cuidado: pode apagar colunas)
```

## Backup

- Banco: cPanel → **Backup** (download do banco) ou phpMyAdmin → Exportar. Faça antes de toda publicação com migration nova.
- Arquivos que não estão no Git: `.env`, `storage/termos/`, `storage/convenios/`, `public/uploads/`.

## Onde olhar quando algo dá errado

| Sintoma | Onde |
|---|---|
| Página "Erro interno" | `storage/erro.log` |
| E-mail não chegou | Painel da Coordenação (aviso vermelho após a ação), tabela `emails_log`, `SMTP_*` no `.env` |
| Tela sem estilo / 404 em tudo | `.htaccess` não está sendo lido (`mod_rewrite`); teste `PRETTY_URLS=0` |
| "Não foi possível conectar ao banco" | `DB_*` no `.env` |
