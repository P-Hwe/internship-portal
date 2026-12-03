# Regras de negócio

Fonte da verdade no código: `app/Status.php` (estados e transições), `Models/Company.php`,
`Models/Vaga.php`, `Models/CompanyMember.php`, `app/Notifier.php` (e-mails).

## Empresa

Diagrama: [estados-empresa.puml](diagramas/estados-empresa.puml) · fluxo: [sequencia-cadastro-empresa.puml](diagramas/sequencia-cadastro-empresa.puml)

| Estado | Significa | Vai para |
|---|---|---|
| `pendente` | Cadastro enviado, aguardando a Coordenação | `aprovada`, `reprovada` |
| `aprovada` | Parceira ativa | `bloqueada` |
| `reprovada` | Coordenação recusou (com motivo) | `pendente` (empresa corrige e reenvia) |
| `bloqueada` | Coordenação suspendeu; ninguém da empresa entra | `aprovada` (desbloquear) |
| `encerrada` | A própria empresa encerrou a parceria; dados apagados | — (fim; para voltar, novo cadastro) |

**Para publicar vagas** a empresa precisa estar `aprovada` **e** ter o convênio assinado por todas
as partes anexado pela Coordenação (`Company::podePublicar()`).

**Encerrar parceria** (só o Responsável, com CNPJ + senha + confirmação) — `Company::encerrarParceria()`:
todas as vagas viram `encerrada` sem contatos/links, os usuários da empresa são apagados, os dados
pessoais (CNPJ, endereço, telefones, e-mails, logo, termo, convênio) são apagados, e e-mails/IPs
são removidos dos logs. Fica só o nome da empresa e o histórico, para as estatísticas.

## Vaga

Diagrama: [estados-vaga.puml](diagramas/estados-vaga.puml) · fluxo: [sequencia-publicacao-vaga.puml](diagramas/sequencia-publicacao-vaga.puml)

Estado de moderação (coluna `vagas.status`):

| Estado | Vai para |
|---|---|
| `aguardando_aprovacao` | `aprovada`, `rejeitada` |
| `aprovada` | `encerrada` (empresa ou Coordenação), `aguardando_aprovacao` (empresa editou) |
| `rejeitada` | `aguardando_aprovacao` (empresa corrigiu e reenviou) |
| `encerrada` | — |

Uma vaga **aprovada** ainda tem uma *situação* que depende da data de hoje:
`agendada` (antes de `data_publicacao`), `publicada` (entre as datas, aparece no mural) e
`expirada` (depois de `data_limite`).

Toda edição de vaga aprovada volta para análise. O cron diário (`Vaga::rotina()`) avisa a empresa,
uma vez por vaga, quando faltam 3 dias ou menos para `data_limite` e quando a vaga expira.
(`DIAS_VAGA_VENCENDO` controla só o selo "encerrando em breve" no mural.)

## Papéis

### Coordenação (tabela `admins`)

| Papel | Pode |
|---|---|
| `raiz` (administrador principal) | Tudo, inclusive criar/excluir administradores e mudar papéis |
| `admin` | Moderar empresas e vagas, anexar convênios, relatórios; não gerencia outros administradores |

O primeiro `raiz` é criado a partir de `ADMIN_EMAIL`. Ninguém muda o próprio papel nem desativa a
própria conta, um `raiz` não pode ser desativado (só rebaixado por outro `raiz`) e é preciso manter
ao menos um administrador ativo; assim sempre sobra um `raiz`.

### Empresa (tabela `empresa_usuarios`)

| Ação | Responsável (`principal`) | Gestor (`gestor`) | Recrutador (`membro`) |
|---|:-:|:-:|:-:|
| Criar, editar e encerrar vagas | ✓ | ✓ | ✓ |
| Editar perfil da empresa | ✓ | ✓ | ✓ |
| Ver convênio | ✓ | ✓ | ✓ |
| Ver desempenho (visitas) | ✓ | ✓ | — |
| Gerenciar usuários da empresa | ✓ | ✓ | — |
| Encerrar a parceria | ✓ | — | — |

O Responsável é quem fez o cadastro. Os outros recebem senha provisória por e-mail e trocam no
primeiro acesso.

## E-mails

Todos montados em `app/Notifier.php` e enviados por `app/Mailer.php` (registrados em `emails_log`).

| Quando | Quem recebe |
|---|---|
| Empresa se cadastra / reenvia | Administradores ativos + `ADMIN_NOTIFY_EMAIL` |
| Empresa aprovada, reprovada ou bloqueada (desbloqueio não envia e-mail) | Empresa |
| Convênio anexado | Empresa |
| Vaga enviada / reenviada | Administradores |
| Vaga aprovada / rejeitada | Empresa |
| Vaga perto do prazo / expirada (cron) | Empresa |
| Usuário criado, mudou de papel, desativado | O usuário (e a Coordenação, quando é ela quem age) |
| Esqueci a senha / senha alterada | O usuário |
| Parceria encerrada | Ex-contatos da empresa |
| Administrador criado | O novo administrador |

## Segurança de conta

- 5 tentativas erradas por e-mail+IP (ou 30 por IP) bloqueiam o login por 15 minutos.
- Sessão cai após 30 min sem uso (admin) ou 2 h (empresa), e sempre após 24 h.
- Trocar ou redefinir a senha derruba as outras sessões abertas daquela conta.
- Link de "esqueci a senha" tem código, validade e limite de tentativas (`PasswordReset`).
