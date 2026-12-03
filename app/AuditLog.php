<?php
class AuditLog
{
    public static function record(string $entity, int $id, string $action, ?string $from, ?string $to, string $actorType, ?int $actorId, ?string $detail = null): void
    {
        Database::insert('historico', [
            'entidade'    => $entity,
            'entidade_id' => $id,
            'acao'        => $action,
            'de'          => $from,
            'para'        => $to,
            'ator_tipo'   => $actorType,
            'ator_id'     => $actorId,
            // Usuário da empresa logado que fez a ação (só quando a ação é da própria empresa dele).
            'ator_usuario_id' => $actorType === 'empresa' && $actorId !== null && (int) ($_SESSION['empresa_id'] ?? 0) === $actorId
                ? ((int) ($_SESSION['empresa_usuario_id'] ?? 0) ?: null) : null,
            'detalhe'     => $detail !== null ? mb_substr($detail, 0, 300) : null,
            'criado_em'   => Database::now(),
        ]);
    }

    private const ACTOR_JOIN = "LEFT JOIN admins aa ON (h.ator_tipo = 'admin' AND aa.id = h.ator_id) LEFT JOIN empresas ae ON (h.ator_tipo = 'empresa' AND ae.id = h.ator_id) LEFT JOIN empresa_usuarios au ON au.id = h.ator_usuario_id";
    private const ACTOR_COLS = 'aa.nome AS ator_admin, ae.nome AS ator_empresa, COALESCE(au.nome, ae.responsavel) AS ator_responsavel';

    public static function forEntity(string $entity, int $id, int $limit = 30): array
    {
        return Database::all(
            'SELECT h.*, ' . self::ACTOR_COLS . '
             FROM historico h ' . self::ACTOR_JOIN . '
             WHERE h.entidade = :e AND h.entidade_id = :i
             ORDER BY h.id DESC LIMIT ' . (int) $limit,
            ['e' => $entity, 'i' => $id]
        );
    }

    public static function recent(int $limit = 10): array
    {
        return Database::all(
            "SELECT h.*, v.titulo AS v_titulo, e.nome AS e_nome, " . self::ACTOR_COLS . "
             FROM historico h
             LEFT JOIN vagas v ON (h.entidade = 'vaga' AND v.id = h.entidade_id)
             LEFT JOIN empresas e ON (h.entidade = 'empresa' AND e.id = h.entidade_id) " . self::ACTOR_JOIN . "
             ORDER BY h.id DESC LIMIT " . (int) $limit
        );
    }

    public static function list(?string $since, int $limit, int $offset): array
    {
        $where  = $since ? 'WHERE h.criado_em >= :i' : '';
        $params = $since ? ['i' => $since . ' 00:00:00'] : [];
        return Database::all(
            "SELECT h.*, v.titulo AS v_titulo, e.nome AS e_nome, " . self::ACTOR_COLS . "
             FROM historico h
             LEFT JOIN vagas v ON (h.entidade = 'vaga' AND v.id = h.entidade_id)
             LEFT JOIN empresas e ON (h.entidade = 'empresa' AND e.id = h.entidade_id) " . self::ACTOR_JOIN . " $where
             ORDER BY h.id DESC LIMIT " . (int) $limit . ' OFFSET ' . (int) $offset,
            $params
        );
    }

    public static function count(?string $since): int
    {
        return (int) Database::val(
            'SELECT COUNT(*) FROM historico h ' . ($since ? 'WHERE h.criado_em >= :i' : ''),
            $since ? ['i' => $since . ' 00:00:00'] : []
        );
    }

    public static function actorName(array $entry): string
    {
        if ($entry['ator_tipo'] === 'admin') return $entry['ator_admin'] ?: 'Administrador removido';
        if ($entry['ator_tipo'] === 'empresa') {
            $contact = trim((string) ($entry['ator_responsavel'] ?? ''));
            $company = (string) ($entry['ator_empresa'] ?? '');
            if ($contact === '') return $company ?: 'Empresa';
            return ($entry['acao'] === 'cadastro' || $company === '' || $company === $contact)
                ? $contact : $contact . ' (' . $company . ')';
        }
        return 'Sistema';
    }

    private const ACTION_VERBS = [
        'criada' => 'enviou a vaga', 'aprovada' => 'aprovou', 'rejeitada' => 'rejeitou a vaga',
        'reprovada' => 'reprovou a empresa', 'encerrada' => 'encerrou a vaga', 'editada' => 'editou a vaga',
        'reenviada' => 'reenviou', 'destaque' => 'mudou o destaque da vaga', 'bloqueada' => 'bloqueou a empresa',
        'desbloqueada' => 'desbloqueou a empresa', 'cadastro' => 'cadastrou', 'perfil' => 'atualizou o perfil de',
        'expirada' => 'teve o prazo encerrado:', 'excluida' => 'excluiu',
        'usuario_criado' => 'adicionou um usuário em', 'usuario_permissao' => 'mudou o cargo de um usuário em',
        'usuario_desativado' => 'desativou um usuário de', 'usuario_reativado' => 'reativou um usuário de', 'usuario_excluido' => 'excluiu um usuário de',
        'parceria_encerrada' => 'encerrou a parceria e removeu os dados de',
        'convenio_assinado' => 'anexou o convênio assinado por todas as partes de',
        'papel_alterado' => 'mudou o papel de administrador de',
    ];

    public static function phrase(array $entry): array
    {
        $item = $entry['entidade'] === 'vaga'
            ? (string) ($entry['v_titulo'] ?? '')
            : ($entry['entidade'] === 'empresa' ? (string) ($entry['e_nome'] ?? '') : (string) ($entry['detalhe'] ?? ''));
        $verb = self::ACTION_VERBS[$entry['acao']] ?? $entry['acao'];
        if (in_array($entry['acao'], ['aprovada', 'reenviada'], true)) {
            $verb .= $entry['entidade'] === 'vaga'
                ? ' a vaga' : ($entry['acao'] === 'reenviada' ? ' o cadastro de' : ' a empresa');
        }
        if ($entry['acao'] === 'cadastro') {
            $verb = $entry['entidade'] === 'admin' ? 'criou o administrador' : 'cadastrou a empresa';
        }
        return [self::actorName($entry), $verb, $item];
    }

    public static function actor(): array
    {
        if (!empty($_SESSION['admin_id']))   return ['admin',   (int) $_SESSION['admin_id']];
        if (!empty($_SESSION['empresa_id'])) return ['empresa', (int) $_SESSION['empresa_id']];
        return ['sistema', null];
    }

    private const ACTION_LABELS = [
        'criada' => 'Enviada para análise', 'aprovada' => 'Aprovada', 'rejeitada' => 'Rejeitada',
        'reprovada' => 'Reprovada', 'encerrada' => 'Encerrada', 'editada' => 'Editada (voltou para análise)',
        'reenviada' => 'Reenviada para análise', 'destaque' => 'Destaque alterado', 'bloqueada' => 'Bloqueada',
        'desbloqueada' => 'Desbloqueada', 'cadastro' => 'Cadastro realizado', 'perfil' => 'Perfil atualizado',
        'expirada' => 'Prazo encerrado',
    ];

    public static function label(array $entry): string { return self::ACTION_LABELS[$entry['acao']] ?? $entry['acao']; }
}
