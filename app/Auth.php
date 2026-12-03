<?php
class Auth
{
    private const MAX_ATTEMPTS      = 5;
    private const MAX_IP_ATTEMPTS   = 30;
    private const RATE_WINDOW_MIN   = 15;
    private const ABSOLUTE_LIMIT    = 86400;
    private const DUMMY_HASH        = '$2y$12$897Wv//ow2tzz0QODCVNGu44bCLcQSqDsCpHC7jI1aR.FVArSya86';

    private static function idleTimeout(string $profile): int
    {
        return (int) env('SESSION_IDLE_' . strtoupper($profile), $profile === 'admin' ? 1800 : 7200);
    }

    public static function log(string $profile, ?int $uid, ?string $email, string $event): void
    {
        try {
            Database::insert('acessos_log', [
                'perfil'     => $profile,
                'usuario_id' => $uid,
                'email'      => $email ? mb_substr($email, 0, 120) : null,
                'evento'     => $event,
                'ip'         => mb_substr((string) ($_SERVER['REMOTE_ADDR'] ?? 'cli'), 0, 45),
                'agente'     => mb_substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 160),
                'criado_em'  => Database::now(),
            ]);
        } catch (Throwable $e) { }
    }

    /** Impressão curta do hash da senha guardada na sessão: se a senha mudar, as outras sessões caem. */
    private static function passwordTag(string $hash): string
    {
        return substr(hash('sha256', 'pw|' . $hash), 0, 24);
    }

    /** Sessão aberta antes da última troca de senha? (sessões sem a marca, de antes desta versão, são aceitas e marcadas). */
    private static function passwordChanged(string $hash): bool
    {
        $tag = self::passwordTag($hash);
        if (!isset($_SESSION['_pw'])) {
            $_SESSION['_pw'] = $tag;
            return false;
        }
        return !hash_equals((string) $_SESSION['_pw'], $tag);
    }

    /** Depois que o próprio usuário troca a senha, mantém a sessão DELE válida (as demais caem). */
    public static function keepSessionAfterPasswordChange(string $profile, int $userId): void
    {
        $current = $profile === 'admin' ? (int) ($_SESSION['admin_id'] ?? 0) : (int) ($_SESSION['empresa_usuario_id'] ?? 0);
        if ($current !== $userId) return;
        $user = $profile === 'admin' ? Admin::findById($userId) : CompanyMember::find($userId);
        if ($user) $_SESSION['_pw'] = self::passwordTag((string) $user['senha_hash']);
    }

    public static function empresa(): ?array
    {
        $id = (int) ($_SESSION['empresa_id'] ?? 0);
        if (!$id) return null;
        $company = Company::porId($id);
        $memberId = (int) ($_SESSION['empresa_usuario_id'] ?? 0);
        $member = $memberId ? CompanyMember::find($memberId) : CompanyMember::principalOf($id);
        if (!$company || $company['status'] === Status::E_BLOQUEADA
            || !$member || (int) $member['empresa_id'] !== $id || !(int) $member['ativo']
            || self::passwordChanged((string) $member['senha_hash'])) {
            unset($_SESSION['empresa_id'], $_SESSION['empresa_usuario_id'], $_SESSION['_pw']);
            return null;
        }
        $_SESSION['empresa_usuario_id'] = (int) $member['id'];
        $company['usuario'] = $member;
        return $company;
    }

    public static function companyMember(): ?array
    {
        return self::empresa()['usuario'] ?? null;
    }

    public static function admin(): ?array
    {
        $id = (int) ($_SESSION['admin_id'] ?? 0);
        if (!$id) return null;
        $admin = Admin::findById($id);
        if (!$admin || !(int) $admin['ativo'] || self::passwordChanged((string) $admin['senha_hash'])) {
            unset($_SESSION['admin_id'], $_SESSION['_pw']);
            return null;
        }
        return $admin;
    }

    public static function role(): ?string
    {
        return self::admin() ? 'admin' : (self::empresa() ? 'empresa' : null);
    }

    public static function normalize(): void
    {
        if (!empty($_SESSION['admin_id']) && !empty($_SESSION['empresa_id'])) {
            unset($_SESSION['empresa_id'], $_SESSION['empresa_usuario_id']);
        }
        $profile = !empty($_SESSION['admin_id']) ? 'admin' : (!empty($_SESSION['empresa_id']) ? 'empresa' : null);
        if (!$profile) return;
        $now          = time();
        $lastActivity = (int) ($_SESSION['_ultima'] ?? $now);
        $sessionStart = (int) ($_SESSION['_inicio'] ?? $now);
        if ($now - $lastActivity > self::idleTimeout($profile) || $now - $sessionStart > self::ABSOLUTE_LIMIT) {
            self::log($profile, (int) $_SESSION[$profile . '_id'], null, 'timeout');
            unset($_SESSION['admin_id'], $_SESSION['empresa_id'], $_SESSION['empresa_usuario_id'], $_SESSION['_ultima'], $_SESSION['_inicio']);
            session_regenerate_id(true);
            flash('info', 'Sua sessão expirou. Entre novamente.');
            return;
        }
        $_SESSION['_ultima'] = $now;
        $_SESSION['_inicio'] = $sessionStart;
    }

    public static function blockIfWrongRole(string $wanted): void
    {
        $current = self::role();
        if ($current && $current !== $wanted) {
            self::log($current, (int) ($_SESSION[$current . '_id'] ?? 0), null, 'negado');
            redirect($wanted === 'admin' ? 'admin-login' : 'empresa-login');
        }
    }

    public static function requireCompany(bool $passwordChangePage = false): array
    {
        self::blockIfWrongRole('empresa');
        $company = self::empresa();
        if (!$company) {
            flash('info', 'Entre com a conta da empresa para continuar.');
            redirect('empresa-login', ['next' => $_GET['p'] ?? 'painel']);
        }
        if ((int) ($company['usuario']['trocar_senha'] ?? 0) && !$passwordChangePage) {
            redirect('empresa-senha');
        }
        return $company;
    }

    public static function requireAdmin(bool $passwordChangePage = false): array
    {
        self::blockIfWrongRole('admin');
        $admin = self::admin();
        if (!$admin) {
            flash('info', 'Acesso restrito à Coordenação/Secretaria.');
            redirect('admin-login');
        }
        if ((int) ($admin['trocar_senha'] ?? 0) && !$passwordChangePage) {
            redirect('admin-senha');
        }
        return $admin;
    }

    public static function deny(string $resource = 'resource'): void
    {
        $role = self::role() ?? 'anonimo';
        self::log($role, (int) ($_SESSION[$role . '_id'] ?? 0) ?: null, null, 'negado');
        http_response_code(404);
        $currentRole = self::role();
        render('shared/error', ['titulo' => 'Não encontrado', 'msg' => 'O item não existe ou você não tem acesso a ele.', 'area' => $currentRole ?? 'empresa', 'secao' => '', 'emp' => self::empresa() ?? [], 'adm' => self::admin() ?? []], $currentRole ? 'app' : 'auth');
        exit;
    }

    public static function login(string $profile, string $email, string $password): array
    {
        $current = self::role();
        $email = mb_strtolower(trim($email));
        $ip    = (string) ($_SERVER['REMOTE_ADDR'] ?? 'cli');
        $key   = hash('sha256', $profile . '|' . $email . '|' . $ip);
        $ipKey = hash('sha256', 'ip|' . $ip);
        if (self::loginAttempts($key) >= self::MAX_ATTEMPTS || self::loginAttempts($ipKey) >= self::MAX_IP_ATTEMPTS) {
            self::log($profile, null, $email, 'bloqueado');
            return [null, 'Muitas tentativas. Aguarde ' . self::RATE_WINDOW_MIN . ' minutos e tente de novo.'];
        }
        if (mb_strlen($password) > 4096) {
            return [null, 'E-mail ou senha incorretos.'];
        }
        $isAdmin = $profile === 'admin';
        $user = $isAdmin ? Admin::findByEmail($email) : CompanyMember::byEmail($email);
        $hash = $user['senha_hash'] ?? self::DUMMY_HASH;
        if (!password_verify($password, $hash) || !$user) {
            Database::insert('login_tentativas', ['chave' => $key, 'criado_em' => Database::now()]);
            Database::insert('login_tentativas', ['chave' => $ipKey, 'criado_em' => Database::now()]);
            self::log($profile, $user ? (int) ($user['empresa_id'] ?? $user['id']) : null, $email, 'login_falha');
            return [null, 'E-mail ou senha incorretos.'];
        }
        $company = $isAdmin ? null : Company::porId((int) $user['empresa_id']);
        $accountId = $isAdmin ? (int) $user['id'] : (int) $user['empresa_id'];
        if (!(int) $user['ativo']) {
            self::log($profile, $accountId, $email, 'negado');
            return [null, $isAdmin || $user['desativado_por'] === 'admin'
                ? 'Esta conta está desativada. Fale com a Coordenação.'
                : 'Esta conta está desativada. Fale com o responsável pela sua empresa.'];
        }
        if (!$isAdmin && (!$company || $company['status'] === Status::E_BLOQUEADA)) {
            self::log($profile, $accountId, $email, 'negado');
            return [null, 'Esta conta está bloqueada. Fale com a Coordenação.'];
        }
        Database::run('DELETE FROM login_tentativas WHERE chave = :c', ['c' => $key]);
        $hash = $user['senha_hash'];
        if (password_needs_rehash($hash, PASSWORD_DEFAULT)) {
            $hash = self::hash($password);
            Database::update($isAdmin ? 'admins' : 'empresa_usuarios', (int) $user['id'], ['senha_hash' => $hash]);
        }
        if ($current && $current !== $profile) {
            self::logout($current);
        }
        session_regenerate_id(true);
        unset($_SESSION['_csrf']);
        $_SESSION['_pw'] = self::passwordTag($hash);
        $_SESSION['_ultima'] = $_SESSION['_inicio'] = time();
        if ($isAdmin) {
            $_SESSION['admin_id'] = $accountId;
            Database::update('admins', $accountId, ['ultimo_acesso' => Database::now()]);
        } else {
            $_SESSION['empresa_id'] = $accountId;
            $_SESSION['empresa_usuario_id'] = (int) $user['id'];
            $previousAccess = $company['ultimo_acesso'];
            CompanyMember::touchLogin((int) $user['id']);
            Database::update('empresas', $accountId, ['ultimo_acesso' => Database::now()]);
            if ($company['status'] === Status::E_APROVADA && !(int) $company['aprovacao_vista'] && $previousAccess && $company['avaliado_em'] && $previousAccess >= $company['avaliado_em']) {
                Database::update('empresas', $accountId, ['aprovacao_vista' => 1]);
            }
        }
        self::log($profile, $accountId, $email, 'login_ok');
        return [$user, null];
    }

    public static function startSession(string $profile, int $id, ?string $email = null, ?int $memberId = null): void
    {
        session_regenerate_id(true);
        unset($_SESSION['_pw']);
        $_SESSION[$profile === 'admin' ? 'admin_id' : 'empresa_id'] = $id;
        if ($profile === 'empresa') {
            $_SESSION['empresa_usuario_id'] = $memberId ?: (int) (CompanyMember::principalOf($id)['id'] ?? 0);
            if ($_SESSION['empresa_usuario_id']) CompanyMember::touchLogin($_SESSION['empresa_usuario_id']);
        }
        self::keepSessionAfterPasswordChange($profile, $profile === 'admin' ? $id : (int) $_SESSION['empresa_usuario_id']);
        $_SESSION['_ultima'] = $_SESSION['_inicio'] = time();
        Database::update($profile === 'admin' ? 'admins' : 'empresas', $id, ['ultimo_acesso' => Database::now()]);
        self::log($profile, $id, $email, 'login_ok');
    }

    public static function logout(string $profile): void
    {
        self::log($profile, (int) ($_SESSION[$profile . '_id'] ?? 0) ?: null, null, 'logout');
        unset($_SESSION[$profile === 'admin' ? 'admin_id' : 'empresa_id'], $_SESSION['_ultima'], $_SESSION['_inicio'], $_SESSION['_pw']);
        if ($profile === 'empresa') unset($_SESSION['empresa_usuario_id']);
        session_regenerate_id(true);
    }

    private static function loginAttempts(string $key): int
    {
        $since = date('Y-m-d H:i:s', time() - self::RATE_WINDOW_MIN * 60);
        return (int) Database::val('SELECT COUNT(*) FROM login_tentativas WHERE chave = :c AND criado_em >= :d', ['c' => $key, 'd' => $since]);
    }

    /** Apaga tentativas de login antigas (fora da janela de bloqueio). Chamado pelo cron. */
    public static function pruneAttempts(): int
    {
        $since = date('Y-m-d H:i:s', time() - max(self::RATE_WINDOW_MIN * 60, 86400));
        return Database::run('DELETE FROM login_tentativas WHERE criado_em < :d', ['d' => $since])->rowCount();
    }

    public static function hash(string $password): string
    {
        return password_hash($password, PASSWORD_DEFAULT);
    }

    public static function temporaryPassword(int $length = 14): string
    {
        $letters = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ';
        $digits = '23456789';
        $all = $letters . $digits;
        $chars = [$letters[random_int(0, strlen($letters) - 1)], $digits[random_int(0, strlen($digits) - 1)]];
        while (count($chars) < $length) $chars[] = $all[random_int(0, strlen($all) - 1)];
        for ($i = count($chars) - 1; $i > 0; $i--) {
            $j = random_int(0, $i);
            [$chars[$i], $chars[$j]] = [$chars[$j], $chars[$i]];
        }
        return implode('', $chars);
    }
}
