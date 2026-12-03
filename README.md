# ESTAGIA+ — Vagas de Estágio do IFSP Guarulhos

Portal onde empresas parceiras divulgam vagas de estágio, trainee e jovem aprendiz para os
estudantes do IFSP Campus Guarulhos, e a Coordenação aprova empresas e vagas.

- Produção: <https://vagas.extensaoifsp.gru.br/> (cPanel, pasta `public_html/vagas`)
- Site institucional do projeto (outro repositório): <https://estagiamais.simplifica.gru.br/>
- Feito em **PHP 8.3 puro** (compatível com 8.4) (sem framework) + **MySQL 8**. Roda em hospedagem cPanel comum.

## Começar em 5 minutos

```bash
git clone https://github.com/P-Hwe/internship-portal.git
cd internship-portal
cp env/dev.env.example .env        # preencha DB_* com o seu MySQL local
php -S localhost:8000 router.php    # abra http://localhost:8000
php database/demo.php               # (opcional) dados fictícios para explorar
```

As tabelas são criadas sozinhas no primeiro acesso. O primeiro administrador é criado com o
e-mail de `ADMIN_EMAIL`; a senha provisória vai por e-mail (com `MAIL_DRIVER=log` ela fica em
`storage/mail/`) ou aparece ao rodar `php database/seed.php`.

## Testes

```bash
composer install
composer test:docker    # PHPUnit + MySQL descartável em Docker (não toca no seu banco)
composer analyse        # PHPStan (análise estática)
```

## Documentação para quem vai manter

| Documento | Para quê |
|---|---|
| [docs/ARQUITETURA.md](docs/ARQUITETURA.md) | Como o código está organizado e como uma requisição percorre o sistema |
| [docs/REGRAS-DE-NEGOCIO.md](docs/REGRAS-DE-NEGOCIO.md) | Estados de empresa e vaga, papéis, quem pode o quê, e-mails |
| [docs/AMBIENTES-E-DEPLOY.md](docs/AMBIENTES-E-DEPLOY.md) | `.env`, branches, publicação no cPanel, cron, backup |
| [docs/TESTES.md](docs/TESTES.md) | Como rodar e escrever testes |
| [docs/MANUTENCAO.md](docs/MANUTENCAO.md) | Receitas: nova tela, nova coluna, novo e-mail; convenções; problemas comuns |
| [docs/AUDITORIA-2026-12.md](docs/AUDITORIA-2026-12.md) | Auditoria de dezembro/2026: o que foi achado e corrigido |
| [docs/diagramas/](docs/diagramas/) | Diagramas PlantUML (componentes, banco, estados, fluxos, implantação) |
| [docs/api/](docs/api/) | Swagger (OpenAPI 3.1) de todas as rotas: parâmetros, formulários, permissões e respostas |

A pasta `docs/` não é acessível pelo site (bloqueada no `.htaccess` e no `router.php`).
