<?php
declare(strict_types=1);

namespace Tests\Support;

use PHPUnit\Framework\TestCase;

/** Base dos testes que usam o banco: cada teste começa com as tabelas vazias e sem sessão. */
abstract class DatabaseTestCase extends TestCase
{
    private FileJanitor $janitor;

    protected function setUp(): void
    {
        TestDatabase::truncate();
        $_SESSION = [];
        $_SERVER['REMOTE_ADDR'] = '10.0.0.1';
        \Mailer::$failures = 0;
        \Mailer::$lastError = null;
        $this->janitor = FileJanitor::snapshot();
    }

    protected function tearDown(): void
    {
        $this->janitor->cleanup();
    }
}
