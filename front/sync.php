<?php

include('../../../inc/includes.php');

use GlpiPlugin\Syncxora\Config;
use GlpiPlugin\Syncxora\Mapping;
use GlpiPlugin\Syncxora\RightsCheck;
use GlpiPlugin\Syncxora\SyncEngine;

RightsCheck::checkSyncAccess();

$mappingsId = (int) ($_REQUEST['mappings_id'] ?? 0);
$mapping = new Mapping();
if ($mappingsId <= 0 || !$mapping->getFromDB($mappingsId)) {
    Html::displayErrorAndDie(__('Mapping not found', 'syncxora'));
}

$summary = null;
if (isset($_POST['run_sync'])) {
    $summary = SyncEngine::run($mapping, 'manual');
    Session::addMessageAfterRedirect(sprintf(
        __('Sync completed: %d inserted, %d updated, %d skipped, %d errors', 'syncxora'),
        $summary['inserted'],
        $summary['updated'],
        $summary['skipped'],
        $summary['errors']
    ), false, $summary['errors'] > 0 ? WARNING : INFO);
}

Html::header(__('Synchronize', 'syncxora'), $_SERVER['PHP_SELF'], 'config', Config::class);

echo "<div class='center spaced'>";
echo "<h2>" . sprintf(
    __('Synchronize mapping: %s', 'syncxora'),
    Html::entities_deep((string) ($mapping->fields['name'] ?? ''))
) . "</h2>";

if (is_array($summary)) {
    echo "<div class='alert alert-info'>";
    echo "<ul>";
    echo "<li>" . __('Inserted', 'syncxora') . ": " . (int) $summary['inserted'] . "</li>";
    echo "<li>" . __('Updated', 'syncxora') . ": " . (int) $summary['updated'] . "</li>";
    echo "<li>" . __('Skipped', 'syncxora') . ": " . (int) $summary['skipped'] . "</li>";
    echo "<li>" . __('Errors', 'syncxora') . ": " . (int) $summary['errors'] . "</li>";
    echo "</ul>";
    if ($summary['messages'] !== []) {
        echo "<details open><summary>" . __('Details', 'syncxora') . "</summary><ul>";
        foreach (array_slice($summary['messages'], 0, 50) as $msg) {
            echo "<li>" . Html::entities_deep($msg) . "</li>";
        }
        echo "</ul></details>";
    }
    echo "</div>";
}

$formAction = Plugin::getWebDir('syncxora') . '/front/sync.php?mappings_id=' . $mappingsId;
echo "<form method='post' action='" . Html::entities_deep($formAction) . "'>";
echo Html::hidden('mappings_id', ['value' => $mappingsId]);
echo Html::submit(__('Synchronize now', 'syncxora'), [
    'name'  => 'run_sync',
    'class' => 'btn btn-primary',
]);
echo " <a class='btn btn-outline-secondary' href='" . $mapping->getFormURLWithID($mappingsId) . "'>" . __('Back') . "</a>";
Html::closeForm();
echo "</div>";

Html::footer();
