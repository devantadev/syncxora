<?php

namespace GlpiPlugin\Syncxora;

use CommonDBTM;
use CommonGLPI;
use Dropdown;
use Entity;
use Html;
use Plugin;
use Session;

class Query extends CommonDBTM
{
    public static $rightname = 'plugin_syncxora';

    public static function getTypeName($nb = 0)
    {
        return _n('Sync query', 'Sync queries', $nb, 'syncxora');
    }

    public static function getIcon()
    {
        return 'ti ti-sql';
    }

    public static function getTable($classname = null)
    {
        return 'glpi_plugin_syncxora_queries';
    }

    public static function canCreate()
    {
        return Session::haveRight(self::$rightname, CREATE) || Session::haveRight('config', UPDATE);
    }

    public static function canView()
    {
        return Session::haveRight(self::$rightname, READ) || Session::haveRight('config', READ);
    }

    public static function canUpdate()
    {
        return Session::haveRight(self::$rightname, UPDATE) || Session::haveRight('config', UPDATE);
    }

    public static function canDelete()
    {
        return Session::haveRight(self::$rightname, DELETE) || Session::haveRight('config', UPDATE);
    }

    public static function canPurge()
    {
        return Session::haveRight(self::$rightname, PURGE) || Session::haveRight('config', UPDATE);
    }

    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        if ($item instanceof Config) {
            return self::createTabEntry(self::getTypeName(Session::getPluralNumber()));
        }
        return '';
    }

    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        if (!($item instanceof Config)) {
            return false;
        }
        Config::showTabToolbar(
            Plugin::getWebDir('syncxora') . '/front/query.form.php',
            __('Add query', 'syncxora')
        );
        \Search::show(self::class);
        return true;
    }

    public function rawSearchOptions()
    {
        $tab = [];

        $tab[] = [
            'id'   => 'common',
            'name' => self::getTypeName(1),
        ];

        $tab[] = [
            'id'            => '1',
            'table'         => self::getTable(),
            'field'         => 'name',
            'name'          => __('Name'),
            'datatype'      => 'itemlink',
            'massiveaction' => false,
        ];

        $tab[] = [
            'id'         => '3',
            'table'      => Connection::getTable(),
            'field'      => 'name',
            'name'       => Connection::getTypeName(1),
            'datatype'   => 'dropdown',
            'linkfield'  => 'plugin_syncxora_connections_id',
        ];

        $tab[] = [
            'id'       => '80',
            'table'    => 'glpi_entities',
            'field'    => 'completename',
            'name'     => Entity::getTypeName(1),
            'datatype' => 'dropdown',
        ];

        return $tab;
    }

    public function getPreviewColumns(): array
    {
        $raw = (string) ($this->fields['last_preview_columns'] ?? '');
        if ($raw === '') {
            return [];
        }
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : [];
    }

    public function prepareInputForAdd($input)
    {
        return $this->normalizeSqlInput($input);
    }

    public function prepareInputForUpdate($input)
    {
        return $this->normalizeSqlInput($input);
    }

    private function normalizeSqlInput(array $input): array
    {
        if (isset($input['sql_query'])) {
            $input['sql_query'] = self::normalizeSql((string) $input['sql_query']);
        }
        return $input;
    }

    public static function normalizeSql(string $sql): string
    {
        $sql = \Glpi\Toolbox\Sanitizer::unsanitize($sql);
        $sql = str_replace(["\r\n", "\r"], "\n", $sql);
        return trim($sql);
    }

    public static function sqlFromRequest(): string
    {
        global $_UPOST;

        if (isset($_UPOST['sql_query'])) {
            return self::normalizeSql((string) $_UPOST['sql_query']);
        }
        if (isset($_POST['sql_query'])) {
            return self::normalizeSql((string) $_POST['sql_query']);
        }
        return '';
    }

    public function showForm($ID, array $options = [])
    {
        $this->initForm($ID, $options);
        $this->showFormHeader($options);

        echo "<tr class='tab_bg_1'><td>" . __('Name') . "</td><td>";
        echo Html::input('name', ['value' => $this->fields['name'] ?? '']);
        echo "</td><td>" . Connection::getTypeName(1) . "</td><td>";
        Connection::dropdown([
            'name'  => 'plugin_syncxora_connections_id',
            'value' => $this->fields['plugin_syncxora_connections_id'] ?? 0,
            'condition' => ['is_active' => 1],
        ]);
        echo "</td></tr>";

        echo "<tr class='tab_bg_1'><td>" . __('SQL query (SELECT only)', 'syncxora') . "</td><td colspan='3'>";
        echo "<textarea class='form-control font-monospace' name='sql_query' id='syncxora-sql-query' rows='8'>"
            . Html::entities_deep($this->fields['sql_query'] ?? 'SELECT ')
            . "</textarea>";
        echo "</td></tr>";

        echo "<tr class='tab_bg_1'><td colspan='4' class='center'>";
        echo "<button type='button' class='btn btn-outline-primary' id='syncxora-run-query' data-id='" . (int) $ID . "'>";
        echo "<i class='ti ti-player-play'></i> " . __('Run preview', 'syncxora');
        echo "</button>";
        echo " <span class='text-muted'>" . __('Validate the SELECT before saving', 'syncxora') . "</span>";
        echo "</td></tr>";
        echo "<tr class='tab_bg_1'><td colspan='4'><div id='syncxora-query-preview'></div></td></tr>";

        $this->showFormButtons($options);
        return true;
    }
}
