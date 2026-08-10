<?php

namespace GlpiPlugin\Syncxora;

use CommonDBTM;
use Session;

class SyncEngine
{
    public static function run(Mapping $mapping, string $executedBy = 'manual', int $rowLimit = 0): array
    {
        $summary = [
            'inserted' => 0,
            'updated'  => 0,
            'skipped'  => 0,
            'errors'   => 0,
            'messages' => [],
        ];

        $query = new Query();
        if (!$query->getFromDB((int) $mapping->fields['plugin_syncxora_queries_id'])) {
            $summary['errors']++;
            $summary['messages'][] = __('Query not found', 'syncxora');
            return $summary;
        }

        $connection = new Connection();
        if (!$connection->getFromDB((int) $query->fields['plugin_syncxora_connections_id'])) {
            $summary['errors']++;
            $summary['messages'][] = __('Connection not found', 'syncxora');
            return $summary;
        }

        $itemtype = (string) $mapping->fields['target_itemtype'];
        if (!isset(Mapping::getAllowedItemtypes()[$itemtype]) || !class_exists($itemtype)) {
            $summary['errors']++;
            $summary['messages'][] = __('Invalid target itemtype', 'syncxora');
            return $summary;
        }

        try {
            $sql = Query::normalizeSql((string) $query->fields['sql_query']);
            $result = ExternalDb::runSelect($connection, $sql, $rowLimit);
        } catch (\Throwable $e) {
            $summary['errors']++;
            $summary['messages'][] = $e->getMessage();
            return $summary;
        }

        $fieldMapping = $mapping->getFieldMapping();
        $dedupeSource = (string) ($mapping->fields['dedupe_field'] ?? '');
        $dedupeTarget = (string) ($mapping->fields['dedupe_target_field'] ?? '');
        $onConflict   = (string) ($mapping->fields['on_conflict'] ?? 'update');
        $usersId      = (int) (Session::getLoginUserID() ?: 0);

        foreach ($result['rows'] as $row) {
            try {
                $input = self::mapRow($row, $fieldMapping);
                if ($input === []) {
                    $summary['skipped']++;
                    continue;
                }

                $userEmail = null;
                if ($itemtype === 'User' && array_key_exists('_useremails', $input)) {
                    $userEmail = trim((string) $input['_useremails']);
                    unset($input['_useremails']);
                }

                /** @var CommonDBTM $item */
                $item = new $itemtype();
                $existingId = 0;

                if ($dedupeSource !== '' && $dedupeTarget !== '' && array_key_exists($dedupeSource, $row)) {
                    $existingId = self::findExistingId($itemtype, $dedupeTarget, $row[$dedupeSource]);
                }

                if ($existingId > 0) {
                    if ($onConflict === 'skip') {
                        $summary['skipped']++;
                        SyncLog::addEntry([
                            'plugin_syncxora_mappings_id' => (int) $mapping->getID(),
                            'items_id'                    => $existingId,
                            'itemtype'                    => $itemtype,
                            'action'                      => 'skipped',
                            'diff'                        => ['reason' => 'conflict_skip'],
                            'executed_by'                 => $executedBy,
                            'users_id'                    => $usersId,
                        ]);
                        continue;
                    }

                    $item->getFromDB($existingId);
                    $before = $item->fields;
                    $input['id'] = $existingId;
                    if (!$item->update($input)) {
                        throw new \RuntimeException(__('Update failed', 'syncxora'));
                    }
                    if ($userEmail !== null && $userEmail !== '') {
                        self::syncUserEmail($existingId, $userEmail);
                        $input['_useremails'] = $userEmail;
                    }
                    $item->getFromDB($existingId);
                    $diff = self::buildDiff($before, $item->fields, array_keys($input));
                    $summary['updated']++;
                    SyncLog::addEntry([
                        'plugin_syncxora_mappings_id' => (int) $mapping->getID(),
                        'items_id'                    => $existingId,
                        'itemtype'                    => $itemtype,
                        'action'                      => 'update',
                        'diff'                        => $diff,
                        'executed_by'                 => $executedBy,
                        'users_id'                    => $usersId,
                    ]);
                } else {
                    $newId = $item->add($input);
                    if (!$newId) {
                        throw new \RuntimeException(__('Insert failed', 'syncxora'));
                    }
                    if ($userEmail !== null && $userEmail !== '') {
                        self::syncUserEmail((int) $newId, $userEmail);
                        $input['_useremails'] = $userEmail;
                    }
                    $summary['inserted']++;
                    SyncLog::addEntry([
                        'plugin_syncxora_mappings_id' => (int) $mapping->getID(),
                        'items_id'                    => (int) $newId,
                        'itemtype'                    => $itemtype,
                        'action'                      => 'insert',
                        'diff'                        => $input,
                        'executed_by'                 => $executedBy,
                        'users_id'                    => $usersId,
                    ]);
                }
            } catch (\Throwable $e) {
                $summary['errors']++;
                $summary['messages'][] = $e->getMessage();
                SyncLog::addEntry([
                    'plugin_syncxora_mappings_id' => (int) $mapping->getID(),
                    'items_id'                    => 0,
                    'itemtype'                    => $itemtype,
                    'action'                      => 'error',
                    'diff'                        => ['error' => $e->getMessage(), 'row' => $row],
                    'executed_by'                 => $executedBy,
                    'users_id'                    => $usersId,
                ]);
            }
        }

        return $summary;
    }

    private static function mapRow(array $row, array $fieldMapping): array
    {
        $input = [];
        foreach ($fieldMapping as $map) {
            $source = (string) ($map['source_field'] ?? '');
            $target = (string) ($map['target_field'] ?? '');
            $type   = (string) ($map['source_type'] ?? 'string');
            if ($source === '' || $target === '' || !array_key_exists($source, $row)) {
                continue;
            }
            $input[$target] = self::castValue($row[$source], $type);
        }
        return $input;
    }

    private static function castValue($value, string $type)
    {
        if ($value === null) {
            return null;
        }
        return match ($type) {
            'int'      => (int) $value,
            'decimal'  => (float) $value,
            'boolean'  => (int) ((bool) $value),
            'date'     => substr((string) $value, 0, 10),
            'datetime' => (string) $value,
            default    => (string) $value,
        };
    }

    private static function findExistingId(string $itemtype, string $field, $value): int
    {
        global $DB;

        /** @var CommonDBTM $item */
        $item = new $itemtype();
        $table = $item::getTable();
        if (!$DB->fieldExists($table, $field)) {
            return 0;
        }

        $iterator = $DB->request([
            'SELECT' => ['id'],
            'FROM'   => $table,
            'WHERE'  => [$field => $value],
            'LIMIT'  => 1,
        ]);
        foreach ($iterator as $row) {
            return (int) $row['id'];
        }
        return 0;
    }

    private static function syncUserEmail(int $usersId, string $email): void
    {
        global $DB;

        $email = trim($email);
        if ($usersId <= 0 || $email === '') {
            return;
        }

        $existingId = 0;
        $defaultId = 0;
        foreach ($DB->request([
            'SELECT' => ['id', 'email', 'is_default'],
            'FROM'   => 'glpi_useremails',
            'WHERE'  => ['users_id' => $usersId],
        ]) as $row) {
            if (strcasecmp((string) $row['email'], $email) === 0) {
                $existingId = (int) $row['id'];
                break;
            }
            if ((int) $row['is_default'] === 1) {
                $defaultId = (int) $row['id'];
            }
        }

        $userEmail = new \UserEmail();
        if ($existingId > 0) {
            $userEmail->update([
                'id'         => $existingId,
                'is_default' => 1,
            ]);
            return;
        }

        if ($defaultId > 0) {
            $userEmail->update([
                'id'         => $defaultId,
                'email'      => $email,
                'is_default' => 1,
            ]);
            return;
        }

        $userEmail->add([
            'users_id'   => $usersId,
            'email'      => $email,
            'is_default' => 1,
        ]);
    }

    private static function buildDiff(array $before, array $after, array $fields): array
    {
        $diff = [];
        foreach ($fields as $field) {
            if ($field === 'id') {
                continue;
            }
            $old = $before[$field] ?? null;
            $new = $after[$field] ?? null;
            if ((string) $old !== (string) $new) {
                $diff[$field] = [
                    'before' => $old,
                    'after'  => $new,
                ];
            }
        }
        return $diff;
    }
}
