<?php
declare(strict_types=1);

namespace Tests\Support;

/** Base dos testes ponta a ponta: requisições HTTP reais ao portal rodando em php -S. */
abstract class FeatureTestCase extends DatabaseTestCase
{
    public static function setUpBeforeClass(): void
    {
        Server::start();
    }

    /** Lê o banco de novo (o servidor é outro processo). */
    protected function row(string $table, int $id): ?array
    {
        return \Database::one("SELECT * FROM $table WHERE id = :i", ['i' => $id]);
    }
}
