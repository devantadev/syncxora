<?php

declare(strict_types=1);

if (!function_exists('__')) {
    function __(string $str, string $domain = 'glpi'): string
    {
        return $str;
    }
}

require dirname(__DIR__) . '/src/SqlGuard.php';

use GlpiPlugin\Syncxora\SqlGuard;

function assertTrue(bool $cond, string $msg): void
{
    if (!$cond) {
        fwrite(STDERR, "FAIL: $msg\n");
        exit(1);
    }
    echo "OK: $msg\n";
}

assertTrue(SqlGuard::assertSafeSelect('SELECT id FROM users') === 'SELECT id FROM users', 'plain select');
assertTrue(str_contains(SqlGuard::ensureLimit('SELECT id FROM users', 10), 'LIMIT 10'), 'limit inject');

try {
    SqlGuard::assertSafeSelect('DELETE FROM users');
    fwrite(STDERR, "FAIL: delete should be rejected\n");
    exit(1);
} catch (InvalidArgumentException $e) {
    echo "OK: delete rejected\n";
}

try {
    SqlGuard::assertSafeSelect('SELECT 1; DROP TABLE x');
    fwrite(STDERR, "FAIL: multi should be rejected\n");
    exit(1);
} catch (InvalidArgumentException $e) {
    echo "OK: multi rejected\n";
}

echo "All SqlGuard checks passed\n";
