<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;


final class SmokeTest extends TestCase
{
    public function testEnvironmentTimezoneAndTestDatabaseReady(): void
    {
        $this->assertSame('Asia/Jakarta', date_default_timezone_get());
        $pdo = test_pdo();
        $dbName = $pdo->query('SELECT DATABASE()')->fetchColumn();
        $this->assertSame('sisajejakuang_test', $dbName);
    }
}
