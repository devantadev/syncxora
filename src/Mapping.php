<?php

namespace GlpiPlugin\Syncxora;

use CommonDBTM;
use CommonGLPI;
use Dropdown;
use Entity;
use Html;
use Plugin;
use Session;

class Mapping extends CommonDBTM
{
    public static $rightname = 'plugin_syncxora';

    public static function getTypeName($nb = 0)
    {
        return _n('Field mapping', 'Field mappings', $nb, 'syncxora');
    }

    public static function getIcon()
    {
        return 'ti ti-arrows-exchange';
    }

    public static function getTable($classname = null)
    {
        return 'glpi_plugin_syncxora_mappings';
    }

    public static function getAllowedItemtypes(): array
    {
        return [
            'User'              => __('User'),
            'Computer'          => __('Computer'),
            'Monitor'           => __('Monitor'),
            'Printer'           => __('Printer'),
            'Phone'             => __('Phone'),
            'NetworkEquipment'  => __('Network equipment'),
            'Peripheral'        => __('Peripheral'),
            'Software'          => __('Software'),
        ];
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
            Plugin::getWebDir('syncxora') . '/front/mapping.form.php',
            __('Add mapping', 'syncxora')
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
            'field'    => 'target_itemtype',
            'name'     => __('Target itemtype', 'syncxora'),
            'datatype' => 'string',
        ];

        $tab[] = [
            'id'       => '3',
            'table'    => self::getTable(),
            'field'    => 'is_active',
            'name'     => __('Active'),
            'datatype' => 'bool',
        ];

        $tab[] = [
            'id'       => '4',
            'table'    => self::getTable(),
            'field'    => 'use_cron',
            'name'     => __('Automatic sync', 'syncxora'),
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

    public function getFieldMapping(): array
    {
        $raw = (string) ($this->fields['field_mapping'] ?? '');
        if ($raw === '') {
            return [];
        }
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : [];
    }

    public function prepareInputForAdd($input)
    {
        return $this->normalizeMappingInput($input);
    }

    public function prepareInputForUpdate($input)
    {
        return $this->normalizeMappingInput($input);
    }

    private function normalizeMappingInput(array $input): array
    {
        if (isset($input['field_mapping']) && is_array($input['field_mapping'])) {
            $clean = [];
            foreach ($input['field_mapping'] as $row) {
                if (!is_array($row)) {
                    continue;
                }
                $source = trim((string) ($row['source_field'] ?? ''));
                $target = trim((string) ($row['target_field'] ?? ''));
                if ($source === '' || $target === '') {
                    continue;
                }
                $clean[] = [
                    'source_field' => $source,
                    'source_type'  => (string) ($row['source_type'] ?? 'string'),
                    'target_field' => $target,
                ];
            }
            $input['field_mapping'] = json_encode($clean, JSON_UNESCAPED_UNICODE);
        }

        $allowed = array_keys(self::getAllowedItemtypes());
        if (isset($input['target_itemtype']) && !in_array($input['target_itemtype'], $allowed, true)) {
            Session::addMessageAfterRedirect(__('Invalid target itemtype', 'syncxora'), false, ERROR);
            return [];
        }

        if (isset($input['on_conflict']) && !in_array($input['on_conflict'], ['update', 'skip'], true)) {
            $input['on_conflict'] = 'update';
        }

        return $input;
    }

    public static function getTargetFields(string $itemtype): array
    {
        global $DB;

        if (!class_exists($itemtype) || !is_a($itemtype, CommonDBTM::class, true)) {
            return [];
        }

        /** @var CommonDBTM $item */
        $item = new $itemtype();
        $table = $itemtype::getTable();
        $dbFields = $DB->listFields($table);
        if (!is_array($dbFields)) {
            return [];
        }

        $labels = self::resolveFieldLabels($item, $table, $dbFields);
        $fields = [];

        foreach (array_keys($dbFields) as $fname) {
            if (self::isNonSyncableField((string) $fname)) {
                continue;
            }
            $label = $labels[$fname] ?? (string) $fname;
            $fields[$fname] = $label . ' (' . $fname . ')';
        }

        if ($itemtype === 'User') {
            $fields['_useremails'] = _n('Email', 'Emails', 1) . ' (_useremails)';
        }

        return self::sortTargetFields($fields, $itemtype);
    }

    private static function resolveFieldLabels(CommonDBTM $item, string $table, array $dbFields): array
    {
        $labels = [];
        if (!method_exists($item, 'rawSearchOptions')) {
            return $labels;
        }

        foreach ($item->rawSearchOptions() as $opt) {
            if (!isset($opt['field'], $opt['name'])) {
                continue;
            }

            $field = (string) $opt['field'];
            $name = (string) $opt['name'];
            $linkfield = (string) ($opt['linkfield'] ?? '');
            $optTable = (string) ($opt['table'] ?? '');

            if ($linkfield !== '' && $linkfield !== $field && isset($dbFields[$linkfield])) {
                if (!isset($labels[$linkfield])) {
                    $labels[$linkfield] = $name;
                }
                continue;
            }

            if ($optTable !== $table || !empty($opt['joinparams'])) {
                $fkFromTable = getForeignKeyFieldForTable($optTable);
                if (
                    $optTable !== ''
                    && $optTable !== $table
                    && $fkFromTable !== ''
                    && isset($dbFields[$fkFromTable])
                    && !isset($labels[$fkFromTable])
                ) {
                    $labels[$fkFromTable] = $name;
                }
                continue;
            }

            if (isset($dbFields[$field]) && !isset($labels[$field])) {
                $labels[$field] = $name;
            }
        }

        foreach (array_keys($dbFields) as $fname) {
            $fname = (string) $fname;
            if (isset($labels[$fname]) || !str_ends_with($fname, '_id')) {
                continue;
            }
            $related = getItemtypeForForeignKeyField($fname);
            if ($related && class_exists($related) && method_exists($related, 'getTypeName')) {
                $labels[$fname] = $related::getTypeName(1);
            }
        }

        return $labels;
    }

    private static function isNonSyncableField(string $field): bool
    {
        static $exact = [
            'id',
            'password',
            'password_last_update',
            'password_forget_token',
            'password_forget_token_date',
            'personal_token',
            'personal_token_date',
            'api_token',
            'api_token_date',
            'cookie_token',
            'cookie_token_date',
            'date_mod',
            'date_creation',
            'last_login',
            'user_dn_hash',
            'is_deleted',
            'picture',
            'plannings',
            'privatebookmarkorder',
            'display_options',
            'itil_layout',
            'savedsearches_pinned',
            'date_format',
            'number_format',
            'names_format',
            'csv_delimiter',
            'is_ids_visible',
            'use_flat_dropdowntree',
            'use_flat_dropdowntree_on_search_result',
            'show_jobs_at_login',
            'followup_private',
            'task_private',
            'default_requesttypes_id',
            'show_count_on_tabs',
            'refresh_views',
            'set_default_tech',
            'set_default_requester',
            'display_count_on_home',
            'notification_to_myself',
            'keep_devices_when_purging_item',
            'backcreated',
            'task_state',
            'palette',
            'page_layout',
            'fold_menu',
            'fold_search',
            'timeline_order',
            'richtext_layout',
            'lock_autolock_mode',
            'lock_directunlock_notification',
            'highcontrast_css',
            'default_central_tab',
            'timeline_action_btn_layout',
            'timeline_date_format',
            'pdffont',
            'use_mode',
            'list_limit',
        ];

        if (in_array($field, $exact, true)) {
            return true;
        }

        foreach (['default_dashboard_', 'duedate', 'priority_', 'password_'] as $prefix) {
            if (str_starts_with($field, $prefix)) {
                return true;
            }
        }

        return false;
    }

    private static function sortTargetFields(array $fields, string $itemtype): array
    {
        $priority = match ($itemtype) {
            'User' => [
                'name', 'realname', 'firstname', '_useremails', 'phone', 'mobile', 'phone2',
                'registration_number', 'comment', 'is_active', 'begin_date', 'end_date',
                'usertitles_id', 'usercategories_id', 'locations_id', 'entities_id',
                'profiles_id', 'groups_id', 'users_id_supervisor', 'language', 'timezone',
                'nickname', 'sync_field', 'authtype', 'auths_id',
            ],
            default => ['name', 'serial', 'otherserial', 'contact', 'contact_num', 'comment', 'is_active'],
        };

        $ordered = [];
        foreach ($priority as $key) {
            if (isset($fields[$key])) {
                $ordered[$key] = $fields[$key];
                unset($fields[$key]);
            }
        }

        asort($fields, SORT_NATURAL | SORT_FLAG_CASE);
        return $ordered + $fields;
    }

    public function showForm($ID, array $options = [])
    {
        $this->initForm($ID, $options);
        $this->showFormHeader($options);

        $itemtype = (string) ($this->fields['target_itemtype'] ?? 'User');
        $queryId = (int) ($this->fields['plugin_syncxora_queries_id'] ?? 0);
        $mapping = $this->getFieldMapping();
        $types = [
            'string'   => 'string',
            'int'      => 'int',
            'decimal'  => 'decimal',
            'date'     => 'date',
            'datetime' => 'datetime',
            'boolean'  => 'boolean',
        ];

        echo "<tr class='tab_bg_1'><td>" . __('Name') . "</td><td>";
        echo Html::input('name', ['value' => $this->fields['name'] ?? '']);
        echo "</td><td>" . Query::getTypeName(1) . "</td><td>";
        Query::dropdown([
            'name'      => 'plugin_syncxora_queries_id',
            'value'     => $queryId,
            'on_change' => 'syncxoraLoadMappingMeta({forceRemap:true});',
        ]);
        echo "</td></tr>";

        echo "<tr class='tab_bg_1'><td>" . __('Target itemtype', 'syncxora') . "</td><td>";
        Dropdown::showFromArray('target_itemtype', self::getAllowedItemtypes(), [
            'value'     => $itemtype,
            'on_change' => 'syncxoraLoadMappingMeta({forceRemap:true});',
        ]);
        echo "</td><td>" . __('On conflict', 'syncxora') . "</td><td>";
        Dropdown::showFromArray('on_conflict', [
            'update' => __('Update', 'syncxora'),
            'skip'   => __('Skip', 'syncxora'),
        ], ['value' => $this->fields['on_conflict'] ?? 'update']);
        echo "</td></tr>";

        echo "<tr class='tab_bg_1'><td>" . __('Active') . "</td><td>";
        Dropdown::showYesNo('is_active', $this->fields['is_active'] ?? 1);
        echo "</td><td>" . __('Automatic sync (cron)', 'syncxora') . "</td><td>";
        Dropdown::showYesNo('use_cron', $this->fields['use_cron'] ?? 0);
        echo "</td></tr>";

        $targetFields = self::getTargetFields($itemtype);
        $dedupeSource = (string) ($this->fields['dedupe_field'] ?? '');
        $dedupeTarget = (string) ($this->fields['dedupe_target_field'] ?? '');
        $sourceFields = self::collectSourceFields($queryId, $mapping, $dedupeSource);

        echo "<tr class='tab_bg_1'><td>" . __('Dedupe source field', 'syncxora') . "</td><td>";
        echo "<select class='form-select' name='dedupe_field' id='syncxora-dedupe-source'>";
        echo "<option value=''>" . Dropdown::EMPTY_VALUE . "</option>";
        foreach ($sourceFields as $sourceName) {
            $sel = strcasecmp($dedupeSource, $sourceName) === 0 ? " selected" : '';
            echo "<option value='" . Html::entities_deep($sourceName) . "'$sel>"
                . Html::entities_deep($sourceName) . "</option>";
        }
        echo "</select>";
        echo "</td><td>" . __('Dedupe GLPI field', 'syncxora') . "</td><td>";
        echo "<select class='form-select' name='dedupe_target_field' id='syncxora-dedupe-target'>";
        echo "<option value=''>" . Dropdown::EMPTY_VALUE . "</option>";
        foreach ($targetFields as $tf => $label) {
            $sel = ($dedupeTarget === (string) $tf) ? " selected" : '';
            echo "<option value='" . Html::entities_deep((string) $tf) . "'$sel>"
                . Html::entities_deep((string) $label) . "</option>";
        }
        echo "</select>";
        echo "</td></tr>";

        echo "</table>";

        echo "<div class='syncxora-mapping-block'>";
        echo "<div class='syncxora-mapping-toolbar'>";
        echo "<strong>" . __('Query preview', 'syncxora') . "</strong>";
        echo "<button type='button' class='btn btn-sm btn-outline-primary' id='syncxora-load-mapping-meta'>";
        echo "<i class='ti ti-refresh'></i> " . __('Load fields from query', 'syncxora');
        echo "</button>";
        echo "</div>";
        echo "<div id='syncxora-mapping-preview' class='syncxora-preview-wrap'></div>";

        echo "<div class='syncxora-mapping-fields'>";
        echo "<h4 class='syncxora-mapping-title'>" . __('Field mapping', 'syncxora') . "</h4>";
        echo "<p class='syncxora-mapping-help text-muted'>"
            . __('For each query column, choose the GLPI User field that will receive the value.', 'syncxora')
            . "</p>";
        echo "<div class='table-responsive'>";
        echo "<table class='table table-sm table-hover' id='syncxora-mapping-table'>";
        echo "<thead><tr>";
        echo "<th>" . __('Source field (query)', 'syncxora') . "</th>";
        echo "<th>" . __('Type', 'syncxora') . "</th>";
        echo "<th>" . __('GLPI field', 'syncxora') . "</th>";
        echo "</tr></thead><tbody id='syncxora-mapping-body'>";
        self::renderMappingRows($sourceFields, $mapping, $targetFields, $types);
        echo "</tbody></table></div></div>";

        if ($ID > 0) {
            echo "<div class='syncxora-mapping-actions'>";
            echo "<a class='btn btn-primary' href='" . Plugin::getWebDir('syncxora') . "/front/sync.php?mappings_id=" . (int) $ID . "'>";
            echo "<i class='ti ti-refresh'></i> " . __('Synchronize now', 'syncxora');
            echo "</a>";
            echo "</div>";
        }
        echo "</div>";

        echo Html::scriptBlock(
            'window.SYNCXORA_MAPPING_BOOTSTRAP = '
            . json_encode([
                'types'               => $types,
                'existing_mapping'    => $mapping,
                'dedupe_field'        => $dedupeSource,
                'dedupe_target_field' => $dedupeTarget,
                'source_fields'       => array_combine($sourceFields, $sourceFields) ?: [],
                'target_fields'       => $targetFields,
                'autoload'            => $queryId > 0,
            ], JSON_UNESCAPED_UNICODE)
            . ';'
            . 'if (typeof window.syncxoraBootMappingForm === "function") { window.syncxoraBootMappingForm(); }'
        );

        echo "<table class='tab_cadre_fixe'>";
        $this->showFormButtons($options);
        return true;
    }

    private static function collectSourceFields(int $queryId, array $mapping, string $dedupeSource): array
    {
        $sources = [];
        foreach ($mapping as $row) {
            $name = trim((string) ($row['source_field'] ?? ''));
            if ($name !== '') {
                $sources[strtolower($name)] = $name;
            }
        }
        if ($dedupeSource !== '') {
            $sources[strtolower($dedupeSource)] = $dedupeSource;
        }
        if ($queryId > 0) {
            $query = new Query();
            if ($query->getFromDB($queryId)) {
                foreach ($query->getPreviewColumns() as $col) {
                    $name = trim((string) ($col['name'] ?? ''));
                    if ($name !== '') {
                        $sources[strtolower($name)] = $name;
                    }
                }
            }
        }
        return array_values($sources);
    }

    private static function renderMappingRows(
        array $sourceFields,
        array $mapping,
        array $targetFields,
        array $types
    ): void {
        $bySource = [];
        foreach ($mapping as $row) {
            $key = strtolower((string) ($row['source_field'] ?? ''));
            if ($key !== '') {
                $bySource[$key] = $row;
            }
        }

        $names = $sourceFields;
        if ($names === [] && $bySource !== []) {
            foreach ($bySource as $row) {
                $names[] = (string) $row['source_field'];
            }
        }

        if ($names === []) {
            echo "<tr><td colspan='3' class='text-muted'>"
                . __('Select a query and click “Load fields from query”.', 'syncxora')
                . "</td></tr>";
            return;
        }

        foreach ($names as $i => $name) {
            $prev = $bySource[strtolower($name)] ?? [];
            $selectedType = (string) ($prev['source_type'] ?? 'string');
            $selectedTarget = (string) ($prev['target_field'] ?? '');

            echo "<tr>";
            echo "<td><input type='hidden' name='field_mapping[$i][source_field]' value='"
                . Html::entities_deep($name) . "'><code>" . Html::entities_deep($name) . "</code></td>";
            echo "<td><select class='form-select form-select-sm' name='field_mapping[$i][source_type]'>";
            foreach ($types as $typeKey => $_label) {
                $sel = ($selectedType === $typeKey) ? " selected" : '';
                echo "<option value='" . Html::entities_deep($typeKey) . "'$sel>"
                    . Html::entities_deep($typeKey) . "</option>";
            }
            echo "</select></td>";
            echo "<td><select class='form-select form-select-sm' name='field_mapping[$i][target_field]'>";
            echo "<option value=''>" . Dropdown::EMPTY_VALUE . "</option>";
            foreach ($targetFields as $tf => $label) {
                $sel = ($selectedTarget === (string) $tf) ? " selected" : '';
                echo "<option value='" . Html::entities_deep((string) $tf) . "'$sel>"
                    . Html::entities_deep((string) $label) . "</option>";
            }
            echo "</select></td>";
            echo "</tr>";
        }
    }
}
