<?php

include('../../../inc/includes.php');

use GlpiPlugin\Syncxora\Config;
use GlpiPlugin\Syncxora\RightsCheck;

RightsCheck::checkAccess(READ);

Html::redirect(Config::getFormURL() . '?forcetab=' . rawurlencode(GlpiPlugin\Syncxora\Mapping::class . '$1'));
