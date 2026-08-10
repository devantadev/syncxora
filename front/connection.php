<?php

include('../../../inc/includes.php');

use GlpiPlugin\Syncxora\Config;
use GlpiPlugin\Syncxora\RightsCheck;

RightsCheck::checkAccess(READ);

Html::redirect(Config::getFormURL() . '?forcetab=' . rawurlencode(GlpiPlugin\Syncxora\Connection::class . '$1'));
