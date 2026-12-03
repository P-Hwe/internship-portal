<?php
declare(strict_types=1);

namespace Tests\Support;

/** Navegador mínimo (cURL) com cookies próprios: cada instância é uma pessoa diferente. */
final class Browser
{
    private string $jar;

    public function __construct()
    {
        $this->jar = (string) tempnam(sys_get_temp_dir(), 'jar');
    }

    public function __destruct()
    {
        @unlink($this->jar);
    }

    public function get(string $path, bool $follow = false): Response
    {
        return $this->request('GET', $path, null, $follow);
    }

    /** POST com o token CSRF da sessão já incluído (lido de $tokenPage). */
    public function post(string $path, array $data, string $tokenPage = '/empresa/login', bool $follow = false): Response
    {
        return $this->request('POST', $path, ['_csrf' => $this->csrf($tokenPage)] + $data, $follow);
    }

    /** POST exatamente com os campos informados (sem CSRF automático). */
    public function postRaw(string $path, array $data, bool $follow = false): Response
    {
        return $this->request('POST', $path, $data, $follow);
    }

    public function csrf(string $page = '/empresa/login'): string
    {
        $body = $this->get($page, true)->body;
        if (!preg_match('/name="_csrf" value="([a-f0-9]{64})"/', $body, $m)) {
            throw new \RuntimeException("Token CSRF não encontrado em $page");
        }
        return $m[1];
    }

    public function loginAdmin(string $email, string $password = Factory::PASSWORD): Response
    {
        return $this->post('/admin/login', ['email' => $email, 'senha' => $password], '/admin/login');
    }

    public function loginCompany(string $email, string $password = Factory::PASSWORD): Response
    {
        return $this->post('/empresa/login', ['email' => $email, 'senha' => $password], '/empresa/login');
    }

    private function request(string $method, string $path, ?array $data, bool $follow): Response
    {
        $headers = [];
        $ch = curl_init(Server::url() . $path);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEJAR => $this->jar, CURLOPT_COOKIEFILE => $this->jar,
            CURLOPT_FOLLOWLOCATION => $follow, CURLOPT_USERAGENT => 'Mozilla/5.0 (suite de testes)', CURLOPT_TIMEOUT => 20,
            CURLOPT_HEADERFUNCTION => function ($ch, string $line) use (&$headers) {
                $p = strpos($line, ':');
                if ($p !== false) $headers[strtolower(trim(substr($line, 0, $p)))] = trim(substr($line, $p + 1));
                return strlen($line);
            },
        ]);
        if ($method === 'POST') {
            curl_setopt($ch, CURLOPT_POST, true);
            $hasFile = $data && array_filter($data, fn($v) => $v instanceof \CURLFile);
            curl_setopt($ch, CURLOPT_POSTFIELDS, $hasFile ? self::flatten($data) : http_build_query((array) $data));
        }
        $body = curl_exec($ch);
        if ($body === false) throw new \RuntimeException('Falha HTTP: ' . curl_error($ch));
        $res = new Response((int) curl_getinfo($ch, CURLINFO_HTTP_CODE), (string) $body, $headers);
        return $res;
    }

    /** cURL multipart não aceita arrays aninhados: dias[]=seg vira dias[0]=seg. */
    private static function flatten(array $data, string $prefix = ''): array
    {
        $out = [];
        foreach ($data as $k => $v) {
            $key = $prefix === '' ? (string) $k : $prefix . '[' . $k . ']';
            if (is_array($v)) $out += self::flatten($v, $key);
            else $out[$key] = $v;
        }
        return $out;
    }
}
