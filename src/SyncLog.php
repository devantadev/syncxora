<?php

namespace GlpiPlugin\Syncxora;

use CommonDBTM;
use CommonGLPI;
use Html;
use Session;

class SyncLog extends CommonDBTM
{
    public static $rightname = 'plugin_syncxora';

    public static function getTypeName($nb = 0)
    {
        return _n('Sync log', 'Sync logs', $nb, 'syncxora');
    }

    public static function getIcon()
    {
        return 'ti ti-history';
    }

    public static function getTable($classname = null)
    {
        return 'glpi_plugin_syncxora_synclogs';
    }

    public static function getTabTargets(): array
    {
        return array_keys(Mapping::getAllowedItemtypes());
    }

    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        if (!$item instanceof CommonDBTM || $item->isNewItem()) {
            return '';
        }
        if (!in_array($item->getType(), self::getTabTargets(), true)) {
            return '';
        }
        if (!Session::haveRight(self::$rightname, READ) && !Session::haveRight('config', READ)) {
            return '';
        }

        $nb = countElementsInTable(self::getTable(), [
            'itemtype' => $item->getType(),
            'items_id' => $item->getID(),
        ]);

        return self::createTabEntry(__('External sync', 'syncxora'), $nb);
    }

    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        if (!$item instanceof CommonDBTM) {
            return false;
        }
        self::showForItem($item);
        return true;
    }

    public static function showForItem(CommonDBTM $item): void
    {
        global $DB;

        $iterator = $DB->request([
            'SELECT' => [
                'glpi_plugin_syncxora_synclogs.*',
                'glpi_plugin_syncxora_mappings.name AS mapping_name',
            ],
            'FROM'   => self::getTable(),
            'LEFT JOIN' => [
                Mapping::getTable() => [
                    'FKEY' => [
                        self::getTable() => 'plugin_syncxora_mappings_id',
                        Mapping::getTable() => 'id',
                    ],
                ],
            ],
            'WHERE'  => [
                'itemtype' => $item->getType(),
                'items_id' => $item->getID(),
            ],
            'ORDER'  => ['date DESC', 'id DESC'],
            'LIMIT'  => 100,
        ]);

        echo "<div class='spaced'>";
        echo "<table class='table table-striped table-hover'><thead><tr>";
        echo "<th>" . __('Date') . "</th>";
        echo "<th>" . __('Action') . "</th>";
        echo "<th>" . Mapping::getTypeName(1) . "</th>";
        echo "<th>" . __('Executed by', 'syncxora') . "</th>";
        echo "<th>" . __('Changes', 'syncxora') . "</th>";
        echo "</tr></thead><tbody>";

        $found = false;
        foreach ($iterator as $row) {
            $found = true;
            $badge = match ($row['action']) {
                'insert'  => 'bg-success',
                'update'  => 'bg-info',
                'skipped' => 'bg-secondary',
                default   => 'bg-danger',
            };
            $diff = json_decode((string) ($row['diff'] ?? ''), true);
            $diffHtml = '';
            if (is_array($diff)) {
                foreach ($diff as $field => $change) {
                    if (is_array($change)) {
                        $diffHtml .= '<div><code>' . Html::entities_deep($field) . '</code>: '
                            . Html::entities_deep((string) ($change['before'] ?? ''))
                            . ' → '
                            . Html::entities_deep((string) ($change['after'] ?? ''))
                            . '</div>';
                    } else {
                        $diffHtml .= '<div>' . Html::entities_deep((string) $change) . '</div>';
                    }
                }
            }

            echo "<tr>";
            echo "<td>" . Html::convDateTime($row['date']) . "</td>";
            echo "<td><span class='badge $badge'>" . Html::entities_deep($row['action']) . "</span></td>";
            echo "<td>" . Html::entities_deep((string) ($row['mapping_name'] ?? '')) . "</td>";
            echo "<td>" . Html::entities_deep((string) $row['executed_by']) . "</td>";
            echo "<td>$diffHtml</td>";
            echo "</tr>";
        }

        if (!$found) {
            echo "<tr><td colspan='5' class='center'>" . __('No sync history', 'syncxora') . "</td></tr>";
        }

        echo "</tbody></table></div>";
    }

    public static function addEntry(array $data): void
    {
        $log = new self();
        $log->add([
            'plugin_syncxora_mappings_id' => (int) ($data['plugin_syncxora_mappings_id'] ?? 0),
            'items_id'                    => (int) ($data['items_id'] ?? 0),
            'itemtype'                    => (string) ($data['itemtype'] ?? ''),
            'action'                      => (string) ($data['action'] ?? 'error'),
            'diff'                        => json_encode($data['diff'] ?? [], JSON_UNESCAPED_UNICODE),
            'executed_by'                 => (string) ($data['executed_by'] ?? 'manual'),
            'date'                        => $_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s'),
            'users_id'                    => (int) ($data['users_id'] ?? Session::getLoginUserID() ?: 0),
        ]);
    }
}
