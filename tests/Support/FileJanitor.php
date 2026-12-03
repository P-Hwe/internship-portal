<?php
declare(strict_types=1);

namespace Tests\Support;

/** Apaga os arquivos que um teste criou nas pastas de upload e de e-mail (não toca nos que já existiam). */
final class FileJanitor
{
    private const DIRS = ['public/uploads/banners', 'public/uploads/logos', 'public/uploads/capas', 'storage/termos', 'storage/convenios', 'storage/mail'];

    /** @param array<string, true> $before */
    private function __construct(private array $before) {}

    public static function snapshot(): self
    {
        return new self(array_fill_keys(self::files(), true));
    }

    public function cleanup(): void
    {
        foreach (self::files() as $f) {
            if (!isset($this->before[$f])) @unlink($f);
        }
    }

    /** @return list<string> */
    private static function files(): array
    {
        $out = [];
        foreach (self::DIRS as $d) {
            foreach (glob(ROOT_PATH . '/' . $d . '/*') ?: [] as $f) if (is_file($f)) $out[] = $f;
        }
        return $out;
    }
}
