<?php

namespace GlpiPlugin\Syncxora;

use CommonGLPI;
use Html;
use Plugin;
use Session;

class Config extends CommonGLPI
{
    public static $rightname = 'plugin_syncxora';

    public static function getTypeName($nb = 0)
    {
        return __('SyncXora', 'syncxora');
    }

    public static function getIcon()
    {
        return 'ti ti-database-import';
    }

    public static function getMenuName()
    {
        return __('SyncXora', 'syncxora');
    }

    public static function canView()
    {
        return Session::haveRight(self::$rightname, READ) || Session::haveRight('config', READ);
    }

    public static function canCreate()
    {
        return Session::haveRight(self::$rightname, CREATE) || Session::haveRight('config', UPDATE);
    }

    public static function getFormURL($full = true)
    {
        return Plugin::getWebDir('syncxora', $full) . '/front/config.php';
    }

    public static function getSearchURL($full = true)
    {
        return self::getFormURL($full);
    }

    public static function getMenuContent()
    {
        $plugin = new Plugin();
        if (!$plugin->isInstalled('syncxora') || !$plugin->isActivated('syncxora')) {
            return false;
        }

        if (!self::canView()) {
            return false;
        }

        $web = '/' . ltrim((string) Plugin::getWebDir('syncxora', false), '/');
        $links = [
            'search' => $web . '/front/config.php',
        ];

        if (Connection::canCreate()) {
            $links['add'] = $web . '/front/connection.form.php';
        }

        return [
            'title' => self::getMenuName(),
            'page'  => $web . '/front/config.php',
            'icon'  => self::getIcon(),
            'links' => $links,
        ];
    }

    public function defineTabs($options = [])
    {
        $ong = [];
        $this->addStandardTab(Connection::class, $ong, $options);
        $this->addStandardTab(Query::class, $ong, $options);
        $this->addStandardTab(Mapping::class, $ong, $options);
        return $ong;
    }

    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        return '';
    }

    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        return false;
    }

    public function showForm($ID, array $options = [])
    {
        echo "<div class='alert alert-info mb-3'>";
        echo __('Use the tabs to manage connections, SQL queries and field mappings.', 'syncxora');
        echo "</div>";
        return true;
    }

    public static function showTabToolbar(string $addUrl, string $label): void
    {
        if (!Connection::canCreate()) {
            return;
        }
        echo "<div class='mb-3'>";
        echo "<a class='btn btn-primary' href='" . Html::entities_deep($addUrl) . "'>";
        echo "<i class='ti ti-plus'></i> " . Html::entities_deep($label);
        echo "</a>";
        echo "</div>";
    }
}
