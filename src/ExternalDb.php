<?php

namespace GlpiPlugin\Syncxora;

use PDO;
use PDOException;
use RuntimeException;

class ExternalDb
{
    public static function connect(Connection $connection): PDO
    {
        $driver = (string) ($connection->fields['driver'] ?? 'mysql');
        $host   = (string) ($connection->fields['host'] ?? 'localhost');
        $port   = (int) ($connection->fields['port'] ?? 0);
        $dbname = (string) ($connection->fields['database_name'] ?? '');
        $user   = (string) ($connection->fields['user'] ?? '');
        $pass   = $connection->getDecryptedPassword();

        $options = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_TIMEOUT            => 10,
        ];

        $dsn = self::buildDsn($driver, $host, $port, $dbname);

        try {
            return new PDO($dsn, $user, $pass, $options);
        } catch (PDOException $e) {
            throw new RuntimeException(
                sprintf(__('Connection failed: %s', 'syncxora'), $e->getMessage()),
                0,
                $e
            );
        }
    }

    public static function test(Connection $connection): array
    {
        try {
            $pdo = self::connect($connection);
            $pdo->query('SELECT 1');
            return ['ok' => true, 'message' => __('Connection successful', 'syncxora')];
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => $e->getMessage()];
        }
    }

    public static function testParams(array $params): array
    {
        $connection = new Connection();
        $connection->fields = [
            'driver'        => (string) ($params['driver'] ?? 'mysql'),
            'host'          => (string) ($params['host'] ?? ''),
            'port'          => (int) ($params['port'] ?? 0),
            'database_name' => (string) ($params['database_name'] ?? ''),
            'user'          => (string) ($params['user'] ?? ''),
            'password'      => '',
        ];

        $plainPassword = (string) ($params['password'] ?? '');

        try {
            $pdo = self::connectWithPassword($connection, $plainPassword);
            $pdo->query('SELECT 1');
            return ['ok' => true, 'message' => __('Connection successful', 'syncxora')];
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => $e->getMessage()];
        }
    }

    public static function connectWithPassword(Connection $connection, string $plainPassword): PDO
    {
        $driver = (string) ($connection->fields['driver'] ?? 'mysql');
        $host   = (string) ($connection->fields['host'] ?? 'localhost');
        $port   = (int) ($connection->fields['port'] ?? 0);
        $dbname = (string) ($connection->fields['database_name'] ?? '');
        $user   = (string) ($connection->fields['user'] ?? '');

        $options = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_TIMEOUT            => 10,
        ];

        $dsn = self::buildDsn($driver, $host, $port, $dbname);

        try {
            return new PDO($dsn, $user, $plainPassword, $options);
        } catch (PDOException $e) {
            throw new RuntimeException(
                sprintf(__('Connection failed: %s', 'syncxora'), $e->getMessage()),
                0,
                $e
            );
        }
    }

    public static function runSelect(Connection $connection, string $sql, int $limit = 0): array
    {
        $sql = SqlGuard::assertSafeSelect($sql);
        if ($limit > 0) {
            $sql = SqlGuard::ensureLimit($sql, $limit, (string) $connection->fields['driver']);
        }

        $pdo  = self::connect($connection);
        $stmt = $pdo->query($sql);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $columns = [];

        if (count($rows) > 0) {
            foreach (array_keys($rows[0]) as $name) {
                $columns[] = [
                    'name' => (string) $name,
                    'type' => self::suggestType($rows[0][$name]),
                ];
            }
        } elseif ($stmt->columnCount() > 0) {
            for ($i = 0; $i < $stmt->columnCount(); $i++) {
                $meta = $stmt->getColumnMeta($i);
                $columns[] = [
                    'name' => (string) ($meta['name'] ?? ('col_' . $i)),
                    'type' => self::mapPdoType((int) ($meta['pdo_type'] ?? PDO::PARAM_STR)),
                ];
            }
        }

        return [
            'columns' => $columns,
            'rows'    => $rows,
        ];
    }

    private static function buildDsn(string $driver, string $host, int $port, string $dbname): string
    {
        switch ($driver) {
            case 'pgsql':
                $port = $port > 0 ? $port : 5432;
                return sprintf('pgsql:host=%s;port=%d;dbname=%s', $host, $port, $dbname);
            case 'sqlsrv':
                $port = $port > 0 ? $port : 1433;
                return sprintf('sqlsrv:Server=%s,%d;Database=%s', $host, $port, $dbname);
            case 'mysql':
            default:
                $port = $port > 0 ? $port : 3306;
                return sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $host, $port, $dbname);
        }
    }

    private static function suggestType($value): string
    {
        if (is_bool($value)) {
            return 'boolean';
        }
        if (is_int($value)) {
            return 'int';
        }
        if (is_float($value)) {
            return 'decimal';
        }
        if (is_string($value)) {
            if (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $value)) {
                return 'datetime';
            }
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
                return 'date';
            }
            if (is_numeric($value) && str_contains($value, '.')) {
                return 'decimal';
            }
            if (ctype_digit($value)) {
                return 'int';
            }
        }
        return 'string';
    }

    private static function mapPdoType(int $pdoType): string
    {
        return match ($pdoType) {
            PDO::PARAM_INT => 'int',
            PDO::PARAM_BOOL => 'boolean',
            default => 'string',
        };
    }
}
