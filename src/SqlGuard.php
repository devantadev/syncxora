<?php

namespace GlpiPlugin\Syncxora;

use InvalidArgumentException;

class SqlGuard
{
    public static function assertSafeSelect(string $sql): string
    {
        $trimmed = trim($sql);
        if ($trimmed === '') {
            throw new InvalidArgumentException(__('SQL query is empty', 'syncxora'));
        }

        $normalized = preg_replace('/\s+/', ' ', $trimmed) ?? $trimmed;
        $withoutComments = preg_replace('/\/\*.*?\*\//s', '', $normalized) ?? $normalized;
        $withoutComments = preg_replace('/--[^\n]*/', '', $withoutComments) ?? $withoutComments;
        $withoutComments = trim($withoutComments);

        if (!preg_match('/^(SELECT|WITH)\b/i', $withoutComments)) {
            throw new InvalidArgumentException(__('Only SELECT queries are allowed', 'syncxora'));
        }

        if (preg_match('/;\s*\S/s', $withoutComments)) {
            throw new InvalidArgumentException(__('Multiple SQL statements are not allowed', 'syncxora'));
        }

        $forbidden = '/\b(INSERT|UPDATE|DELETE|DROP|ALTER|CREATE|TRUNCATE|REPLACE|GRANT|REVOKE|CALL|EXEC|EXECUTE|MERGE|INTO\s+OUTFILE|LOAD\s+DATA)\b/i';
        if (preg_match($forbidden, $withoutComments)) {
            throw new InvalidArgumentException(__('Forbidden SQL keyword detected', 'syncxora'));
        }

        return rtrim($trimmed, " \t\n\r\0\x0B;");
    }

    public static function ensureLimit(string $sql, int $limit, string $driver = 'mysql'): string
    {
        $limit = max(1, $limit);
        if (preg_match('/\bLIMIT\s+\d+/i', $sql) || preg_match('/\bFETCH\s+NEXT\b/i', $sql) || preg_match('/\bTOP\s+\d+/i', $sql)) {
            return $sql;
        }

        if ($driver === 'sqlsrv') {
            if (preg_match('/^\s*SELECT\s+/i', $sql)) {
                return preg_replace('/^\s*SELECT\s+/i', 'SELECT TOP ' . $limit . ' ', $sql, 1) ?? $sql;
            }
            return $sql;
        }

        return $sql . ' LIMIT ' . $limit;
    }
}
