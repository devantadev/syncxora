<?php

include('../../../inc/includes.php');

use GlpiPlugin\Syncxora\Config;
use GlpiPlugin\Syncxora\RightsCheck;

RightsCheck::checkAccess(READ);

Html::header(
    Config::getTypeName(1),
    $_SERVER['PHP_SELF'],
    'config',
    Config::class
);

$config = new Config();
$config->display([
    'id'              => 0,
    'show_nav_header' => false,
]);

Html::footer();
