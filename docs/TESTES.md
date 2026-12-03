# Testes

Suíte PHPUnit em `tests/`, com banco MySQL **descartável** (nunca o seu banco do `.env`).

## Rodar

```bash
composer install
composer test:docker                     # tudo, em Docker (PHP 8.3, igual à produção, + MySQL 8 em memória)
docker compose -f tests/docker-compose.yml run --rm php vendor/bin/phpunit --filter AuthTest   # um arquivo
docker compose -f tests/docker-compose.yml run --rm php vendor/bin/phpunit --testsuite Unit     # só uma suíte
composer analyse                         # PHPStan
```

Sem Docker: tenha um MySQL com um banco cujo nome **termine em `_test`** e rode
`DB_HOST=... DB_NAME=estagia_test DB_USER=... DB_PASSWORD=... vendor/bin/phpunit`.
O `tests/bootstrap.php` se recusa a rodar se `DB_NAME` não terminar em `_test`, porque ele apaga e
recria todas as tabelas.

O GitHub Actions roda tudo a cada push/PR (`.github/workflows/tests.yml`).

## Verificar a produção sem sujar o banco

No Terminal do cPanel, dentro de `public_html/vagas`:

```bash
/usr/local/bin/ea-php83 tests/producao/verificar.php --confirmo
```

Cria uma empresa, usuários e uma vaga **fictícios** (e-mails `@verificacao-xxxx.invalid`) dentro de uma
transação, testa validações, aprovações, mural, login, limite de tentativas, permissões e
redefinição de senha com o PHP e o MySQL reais e, no fim, desfaz tudo (ROLLBACK). E-mails ficam em
modo log (nada é enviado). O script compara contagem e maior id de todas as tabelas antes e depois e
falha se algo mudou. Se alguém usar o site durante a verificação, `visitas`/`acessos_log` podem mudar
por causa dessa pessoa, não do script.

### Testar os avisos por e-mail (SMTP de verdade)

```bash
/usr/local/bin/ea-php83 tests/producao/emails.php --para=SUA-CAIXA-DE-TESTE@exemplo.com --confirmo
```

Dispara os 30 tipos de aviso (cadastro, aprovação, vaga, convênio, usuários, senha, admins, avisos do cron)
pelo SMTP configurado no `.env`, mas **todos** vão só para `--para` (`MAIL_REDIRECT_TO`): ninguém da
Coordenação nem empresa real recebe nada, e o destinatário original aparece mascarado no assunto
(`[para f***@dominio]`). As linhas gravadas pelos avisos são desfeitas (ROLLBACK). Depois, confira na caixa:
chegaram todos, não caíram no spam, acentos e botões certos, links apontando para o endereço de produção.

### Testar pela página (login, envio de PDF, encerramento de parceria)

Para o que só dá para ver no navegador:

```bash
/usr/local/bin/ea-php83 tests/producao/teste-web.php inicio --confirmo   # fotografa banco e arquivos, cria admin fictício, e-mail em modo log
# teste no site usando só e-mails @verificacao-web.invalid e nomes com VERIFICACAO-WEB;
# abra a vaga/empresa fictícia deslogado pelo menos uma vez (assim as suas visitas são reconhecidas)
/usr/local/bin/ea-php83 tests/producao/teste-web.php fim                 # mostra o que vai apagar
/usr/local/bin/ea-php83 tests/producao/teste-web.php fim --apagar        # apaga só o teste, devolve o .env, confere CHECKSUM
```

Só são apagadas linhas criadas depois da fotografia **e** ligadas ao teste; o que for de usuários reais
no meio do caminho é listado e mantido. Enquanto o teste dura, nenhum e-mail sai do servidor (nem os
de usuários reais: se o `fim` avisar "e-mail de outra pessoa", reenvie). Faça um backup do banco antes.

## Como está organizada

| Pasta | O que testa | Como |
|---|---|---|
| `tests/Unit` | Funções puras: CNPJ, links, máquinas de estado, rotas, helpers, regras de vaga | Sem banco |
| `tests/Integration` | Models e serviços com banco: login, redefinição de senha, ciclo de vida de vaga e empresa, usuários da empresa, histórico, migrations | Chamadas diretas às classes |
| `tests/Feature` | O site de verdade: sobe `php -S` na porta 8765 e navega com cURL (cookies, CSRF, redirecionamentos) | Caixa-preta, como um usuário |

Arquivos de apoio em `tests/Support/`:

- `Factory` — cria admin, empresa (aprovada e com convênio, por padrão), usuário, vaga, PDF. Senha padrão `Factory::PASSWORD`.
- `DatabaseTestCase` — limpa o banco e a sessão antes de cada teste e apaga arquivos criados.
- `FeatureTestCase` + `Server` + `Browser` — servidor embutido e um "navegador" por pessoa
  (`new Browser()`), com `get()`, `post()` (CSRF automático), `postRaw()` (sem CSRF), `loginAdmin()`, `loginCompany()`.

## O que a suíte garante (resumo)

- **Segurança:** pastas privadas bloqueadas, cabeçalhos, cookie de sessão, CSRF (419), SQL injection, XSS,
  redirecionamento externo, scripts de manutenção inacessíveis pela web mesmo sem o `router.php`.
- **Acesso:** anônimo/empresa/admin só veem o que devem; uma empresa não abre dados de outra (IDOR);
  restrições por cargo; regras do administrador principal; troca de senha obrigatória; logout;
  troca de senha derruba as outras sessões.
- **Jornada completa:** cadastro → aprovação → convênio → vaga → aprovação → mural; bloqueio; encerramento de parceria (LGPD).
- **Fumaça:** todas as telas públicas, da empresa e da Coordenação abrem sem erro/aviso do PHP.
- **Regressões** dos bugs da auditoria (listas na URL, busca sem acento, CSV).

## Os testes testam de verdade?

Em dezembro/2026 foi feito um teste de mutação manual: 6 defeitos foram inseridos de propósito no
código (falha de IDOR, CSRF desligado, transição de estado proibida liberada, link `javascript:`
aceito, limite de login removido, CNPJ mantido após encerrar parceria). **A suíte falhou nos 6.**
Repita isso de vez em quando: quebre uma regra e veja se algum teste fica vermelho.

## Escrevendo um teste novo

```php
<?php
declare(strict_types=1);

namespace Tests\Feature;

use Tests\Support\{Browser, FeatureTestCase, Factory};

final class MinhaRegraTest extends FeatureTestCase
{
    public function testVagaEmAnaliseNaoApareceNoMural(): void
    {
        $empresa = Factory::company();
        $vaga = Factory::job((int) $empresa['id'], ['status' => \Status::V_AGUARDANDO]);
        $res = (new Browser())->get('/vaga/' . $vaga['id']);
        self::assertSame(410, $res->status);           // existe, mas não está visível
        self::assertStringNotContainsString($vaga['titulo'], (new Browser())->get('/')->body);
    }
}
```

Regras:

- Teste o comportamento que o usuário vê (status HTTP, texto, linha no banco), não detalhes internos.
- Para cada bug corrigido, um teste que falhava antes da correção.
- Não use dados reais. Use `@*.test` nos e-mails.
