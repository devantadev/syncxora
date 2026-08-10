<?php

include('../../../inc/includes.php');

use GlpiPlugin\Syncxora\Connection;
use GlpiPlugin\Syncxora\ExternalDb;
use GlpiPlugin\Syncxora\RightsCheck;

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

try {
    Session::checkLoginUser();
    RightsCheck::checkAccess(READ);

    $id = (int) ($_POST['id'] ?? 0);
    $connection = new Connection();

    if ($id > 0 && $connection->getFromDB($id)) {
        $driver = trim((string) ($_POST['driver'] ?? $connection->fields['driver'] ?? 'mysql'));
        $host = trim((string) ($_POST['host'] ?? $connection->fields['host'] ?? ''));
        $port = (int) ($_POST['port'] ?? $connection->fields['port'] ?? 0);
        $database = trim((string) ($_POST['database_name'] ?? $connection->fields['database_name'] ?? ''));
        $user = trim((string) ($_POST['user'] ?? $connection->fields['user'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');
        if ($password === '') {
            $password = $connection->getDecryptedPassword();
        }
    } else {
        $driver = trim((string) ($_POST['driver'] ?? 'mysql'));
        $host = trim((string) ($_POST['host'] ?? ''));
        $port = (int) ($_POST['port'] ?? 0);
        $database = trim((string) ($_POST['database_name'] ?? ''));
        $user = trim((string) ($_POST['user'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');
    }

    if (!isset(Connection::getDrivers()[$driver])) {
        echo json_encode(['ok' => false, 'message' => __('Invalid driver', 'syncxora')]);
        exit;
    }

    if ($host === '' || $database === '' || $user === '') {
        echo json_encode(['ok' => false, 'message' => __('Host, database and user are required', 'syncxora')]);
        exit;
    }

    if ($port <= 0) {
        $port = Connection::getDefaultPort($driver);
    }

    echo json_encode(ExternalDb::testParams([
        'driver'        => $driver,
        'host'          => $host,
        'port'          => $port,
        'database_name' => $database,
        'user'          => $user,
        'password'      => $password,
    ]));
} catch (Throwable $e) {
    echo json_encode([
        'ok'      => false,
        'message' => $e->getMessage(),
    ]);
}
