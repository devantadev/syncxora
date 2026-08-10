<?php

namespace GlpiPlugin\Syncxora;

use Session;

class RightsCheck
{
    public static function checkAccess(int $right = READ): void
    {
        if (Session::haveRight('plugin_syncxora', $right)
            || Session::haveRight('config', $right === READ ? READ : UPDATE)
        ) {
            return;
        }
        Session::checkRight('plugin_syncxora', $right);
    }

    public static function checkSyncAccess(): void
    {
        if (Session::haveRight('plugin_syncxora_sync', UPDATE)
            || Session::haveRight('config', UPDATE)
            || Session::haveRight('plugin_syncxora', UPDATE)
        ) {
            return;
        }
        Session::checkRight('plugin_syncxora_sync', UPDATE);
    }
}
