<?php

include('../../../inc/includes.php');

use GlpiPlugin\Syncxora\Mapping;
use GlpiPlugin\Syncxora\RightsCheck;
use GlpiPlugin\Syncxora\SyncEngine;

header('Content-Type: application/json; charset=UTF-8');

Session::checkLoginUser();
RightsCheck::checkSyncAccess();

$id = (int) ($_POST['id'] ?? 0);
$mapping = new Mapping();
if ($id <= 0 || !$mapping->getFromDB($id)) {
    echo json_encode(['ok' => false, 'message' => __('Mapping not found', 'syncxora')]);
    exit;
}

try {
    $summary = SyncEngine::run($mapping, 'manual');
    echo json_encode(['ok' => true, 'summary' => $summary]);
} catch (Throwable $e) {
    echo json_encode(['ok' => false, 'message' => $e->getMessage()]);
}
