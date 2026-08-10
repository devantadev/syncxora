<?php

namespace GlpiPlugin\Syncxora;

use CommonDBTM;
use CommonGLPI;
use Dropdown;
use Entity;
use Html;
use Plugin;
use Session;
use Toolbox;

class Connection extends CommonDBTM
{
    public static $rightname = 'plugin_syncxora';

    public static function getTypeName($nb = 0)
    {
        return _n('External connection', 'External connections', $nb, 'syncxora');
    }

    public static function getIcon()
    {
        return 'ti ti-plug';
    }

    public static function getTable($classname = null)
    {
        return 'glpi_plugin_syncxora_connections';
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
            Plugin::getWebDir('syncxora') . '/front/connection.form.php',
            __('Add connection', 'syncxora')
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
            'id'       => '2',
            'table'    => self::getTable(),
            'field'    => 'driver',
            'name'     => __('Driver', 'syncxora'),
            'datatype' => 'string',
        ];

        $tab[] = [
            'id'       => '3',
            'table'    => self::getTable(),
            'field'    => 'host',
            'name'     => __('Host', 'syncxora'),
            'datatype' => 'string',
        ];

        $tab[] = [
            'id'       => '4',
            'table'    => self::getTable(),
            'field'    => 'database_name',
            'name'     => __('Database', 'syncxora'),
            'datatype' => 'string',
        ];

        $tab[] = [
            'id'       => '5',
            'table'    => self::getTable(),
            'field'    => 'is_active',
            'name'     => __('Active'),
            'datatype' => 'bool',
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

    public static function getDrivers(): array
    {
        return [
            'mysql'  => 'MySQL / MariaDB',
            'pgsql'  => 'PostgreSQL',
            'sqlsrv' => 'SQL Server',
        ];
    }

    public static function getDefaultPorts(): array
    {
        return [
            'mysql'  => 3306,
            'pgsql'  => 5432,
            'sqlsrv' => 1433,
        ];
    }

    public static function getDefaultPort(string $driver): int
    {
        $ports = self::getDefaultPorts();
        return (int) ($ports[$driver] ?? 3306);
    }

    public function prepareInputForAdd($input)
    {
        return $this->preparePasswordInput($input);
    }

    public function prepareInputForUpdate($input)
    {
        if (isset($input['password']) && $input['password'] === '') {
            unset($input['password']);
        }
        return $this->preparePasswordInput($input);
    }

    private function preparePasswordInput(array $input): array
    {
        if (!empty($input['password'])) {
            $input['password'] = Toolbox::sodiumEncrypt((string) $input['password']);
        }
        if (isset($input['options']) && is_array($input['options'])) {
            $input['options'] = json_encode($input['options'], JSON_UNESCAPED_UNICODE);
        }
        return $input;
    }

    public function getDecryptedPassword(): string
    {
        $encrypted = (string) ($this->fields['password'] ?? '');
        if ($encrypted === '') {
            return '';
        }
        $plain = Toolbox::sodiumDecrypt($encrypted);
        return $plain !== false && $plain !== null ? (string) $plain : '';
    }

    public function showForm($ID, array $options = [])
    {
        $this->initForm($ID, $options);
        $this->showFormHeader($options);

        $driver = (string) ($this->fields['driver'] ?? 'mysql');
        $defaultPort = self::getDefaultPort($driver);
        $port = (int) ($this->fields['port'] ?? $defaultPort);
        if ($port <= 0) {
            $port = $defaultPort;
        }

        echo "<tr class='tab_bg_1'><td>" . __('Name') . "</td><td>";
        echo Html::input('name', ['value' => $this->fields['name'] ?? '']);
        echo "</td><td>" . __('Active') . "</td><td>";
        Dropdown::showYesNo('is_active', $this->fields['is_active'] ?? 1);
        echo "</td></tr>";

        echo "<tr class='tab_bg_1'><td>" . __('Driver', 'syncxora') . "</td><td>";
        Dropdown::showFromArray('driver', self::getDrivers(), [
            'value' => $driver,
            'display_emptychoice' => false,
            'on_change' => 'syncxoraOnDriverChange(this);',
        ]);
        echo "</td><td>" . __('Host', 'syncxora') . "</td><td>";
        echo Html::input('host', [
            'value' => $this->fields['host'] ?? 'localhost',
            'id'    => 'syncxora-host',
        ]);
        echo "</td></tr>";

        echo "<tr class='tab_bg_1'><td>" . __('Port', 'syncxora') . "</td><td>";
        echo Html::input('port', [
            'type'  => 'number',
            'id'    => 'syncxora-port',
            'value' => $port,
            'min'   => 1,
            'max'   => 65535,
        ]);
        echo "</td><td>" . __('Database', 'syncxora') . "</td><td>";
        echo Html::input('database_name', [
            'value' => $this->fields['database_name'] ?? '',
            'id'    => 'syncxora-database-name',
        ]);
        echo "</td></tr>";

        echo "<tr class='tab_bg_1'><td>" . __('User') . "</td><td>";
        echo Html::input('user', [
            'value' => $this->fields['user'] ?? '',
            'id'    => 'syncxora-user',
        ]);
        echo "</td><td>" . __('Password') . "</td><td>";
        echo Html::input('password', [
            'type'         => 'password',
            'id'           => 'syncxora-password',
            'value'        => '',
            'autocomplete' => 'new-password',
            'placeholder'  => $ID > 0 ? __('Leave blank to keep current', 'syncxora') : '',
        ]);
        echo "</td></tr>";

        echo "<tr class='tab_bg_1'><td>" . __('Options (JSON)', 'syncxora') . "</td><td colspan='3'>";
        echo "<textarea class='form-control' name='options' rows='3'>"
            . Html::entities_deep($this->fields['options'] ?? '{}')
            . "</textarea>";
        echo "</td></tr>";

        echo "<tr class='tab_bg_1'><td colspan='4' class='center'>";
        echo "<button type='button' class='btn btn-outline-secondary' id='syncxora-test-connection'"
            . " data-id='" . (int) $ID . "'"
            . " data-default-ports='" . Html::entities_deep(json_encode(self::getDefaultPorts())) . "'>";
        echo "<i class='ti ti-plug-connected'></i> " . __('Test connection', 'syncxora');
        echo "</button> <span id='syncxora-test-result'></span>";
        echo "</td></tr>";

        echo Html::scriptBlock(
            'window.SYNCXORA_DEFAULT_PORTS = '
            . json_encode(self::getDefaultPorts(), JSON_UNESCAPED_UNICODE)
            . ';'
        );

        $this->showFormButtons($options);
        return true;
    }
}
