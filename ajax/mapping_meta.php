<?php

include('../../../inc/includes.php');

use GlpiPlugin\Syncxora\Connection;
use GlpiPlugin\Syncxora\ExternalDb;
use GlpiPlugin\Syncxora\Mapping;
use GlpiPlugin\Syncxora\Query;
use GlpiPlugin\Syncxora\RightsCheck;

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

try {
    Session::checkLoginUser();
    RightsCheck::checkAccess(READ);

    $queryId = (int) ($_POST['plugin_syncxora_queries_id'] ?? 0);
    $itemtype = trim((string) ($_POST['target_itemtype'] ?? 'User'));

    if ($queryId <= 0) {
        echo json_encode(['ok' => false, 'message' => __('Select a sync query first', 'syncxora')]);
        exit;
    }

    if (!isset(Mapping::getAllowedItemtypes()[$itemtype])) {
        echo json_encode(['ok' => false, 'message' => __('Invalid target itemtype', 'syncxora')]);
        exit;
    }

    $query = new Query();
    if (!$query->getFromDB($queryId)) {
        echo json_encode(['ok' => false, 'message' => __('Query not found', 'syncxora')]);
        exit;
    }

    $connection = new Connection();
    if (!$connection->getFromDB((int) $query->fields['plugin_syncxora_connections_id'])) {
        echo json_encode(['ok' => false, 'message' => __('Connection not found', 'syncxora')]);
        exit;
    }

    $sql = Query::normalizeSql((string) $query->fields['sql_query']);
    $preview = ExternalDb::runSelect($connection, $sql, 5);
    $columns = $preview['columns'];

    if ($columns !== []) {
        $query->update([
            'id'                   => $queryId,
            'last_preview_columns' => json_encode($columns, JSON_UNESCAPED_UNICODE),
        ]);
    }

    $targetFields = Mapping::getTargetFields($itemtype);
    $sourceNames = [];
    foreach ($columns as $col) {
        $sourceNames[(string) $col['name']] = (string) $col['name'];
    }

    echo json_encode([
        'ok'            => true,
        'columns'       => $columns,
        'source_fields' => $sourceNames,
        'target_fields' => $targetFields,
        'rows'          => $preview['rows'],
        'count'         => count($preview['rows']),
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    echo json_encode(['ok' => false, 'message' => $e->getMessage()]);
}
