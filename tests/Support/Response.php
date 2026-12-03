<?php
declare(strict_types=1);

namespace Tests\Support;

final class Response
{
    /** @param array<string, string> $headers cabeçalhos com nome em minúsculas */
    public function __construct(public readonly int $status, public readonly string $body, public readonly array $headers) {}

    public function header(string $name): ?string
    {
        return $this->headers[strtolower($name)] ?? null;
    }

    /** Caminho do redirecionamento (sem o host), ou null. */
    public function location(): ?string
    {
        $l = $this->header('location');
        return $l === null ? null : (string) (parse_url($l, PHP_URL_PATH) ?? '') . (($q = parse_url($l, PHP_URL_QUERY)) ? '?' . $q : '');
    }
}
