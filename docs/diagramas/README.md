# Diagramas (PlantUML)

| Arquivo | Mostra |
|---|---|
| `casos-de-uso.puml` | Quem usa o sistema e o que cada um faz |
| `componentes.puml` | Pastas/classes e como se ligam |
| `banco-de-dados.puml` | Tabelas, colunas principais e relações |
| `estados-empresa.puml` | Ciclo de vida da empresa |
| `estados-vaga.puml` | Ciclo de vida da vaga (moderação + situação por data) |
| `sequencia-requisicao.puml` | Caminho de qualquer requisição pelo `index.php` |
| `sequencia-login.puml` | Login com limite de tentativas e sessão |
| `sequencia-cadastro-empresa.puml` | Cadastro → aprovação → convênio |
| `sequencia-publicacao-vaga.puml` | Vaga criada → aprovada → mural → cron |
| `sequencia-redefinir-senha.puml` | "Esqueci a senha" |
| `implantacao.puml` | GitHub → cPanel → navegador |

## Como ver

- **VS Code:** extensão *PlantUML* (jebbs.plantuml), abra o arquivo e `Alt+D`.
- **IntelliJ/PhpStorm:** plugin *PlantUML Integration*.
- **Online:** cole o conteúdo em <https://www.plantuml.com/plantuml>.
- **Terminal:** `docker run --rm -v "$PWD:/data" plantuml/plantuml -tsvg /data/docs/diagramas/*.puml`

Mudou uma regra? Atualize o diagrama no mesmo commit.
