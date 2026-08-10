<?php

include('../../../inc/includes.php');

use GlpiPlugin\Syncxora\Config;
use GlpiPlugin\Syncxora\Connection;
use GlpiPlugin\Syncxora\RightsCheck;

RightsCheck::checkAccess(READ);

$item = new Connection();

if (isset($_POST['add'])) {
    $item->check(-1, CREATE, $_POST);
    $item->add($_POST);
    Html::redirect(Config::getFormURL() . '?forcetab=' . rawurlencode(Connection::class . '$1'));
} elseif (isset($_POST['update'])) {
    $item->check($_POST['id'], UPDATE);
    $item->update($_POST);
    Html::back();
} elseif (isset($_POST['purge'])) {
    $item->check($_POST['id'], PURGE);
    $item->delete($_POST, 1);
    Html::redirect(Config::getFormURL() . '?forcetab=' . rawurlencode(Connection::class . '$1'));
}

Html::header(Connection::getTypeName(1), $_SERVER['PHP_SELF'], 'config', Config::class);

$id = (int) ($_GET['id'] ?? 0);
$item->display(['id' => $id]);

Html::footer();
