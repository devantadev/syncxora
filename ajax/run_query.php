<?php

include('../../../inc/includes.php');

use GlpiPlugin\Syncxora\Connection;
use GlpiPlugin\Syncxora\ExternalDb;
use GlpiPlugin\Syncxora\Query;
use GlpiPlugin\Syncxora\RightsCheck;

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

try {
    Session::checkLoginUser();
    RightsCheck::checkAccess(UPDATE);

    $id = (int) ($_POST['id'] ?? 0);
    $saveTypes = isset($_POST['save_types']) && (int) $_POST['save_types'] === 1;
    $query = new Query();
    $connection = new Connection();
    $sql = Query::sqlFromRequest();
    $connectionId = (int) ($_POST['plugin_syncxora_connections_id'] ?? 0);

    if ($id > 0 && $query->getFromDB($id)) {
        if ($connectionId <= 0) {
            $connectionId = (int) ($query->fields['plugin_syncxora_connections_id'] ?? 0);
        }
        if ($sql === '') {
            $sql = Query::normalizeSql((string) ($query->fields['sql_query'] ?? ''));
        }
    }

    if ($connectionId <= 0 || !$connection->getFromDB($connectionId)) {
        echo json_encode(['ok' => false, 'message' => __('Select an external connection first', 'syncxora')]);
        exit;
    }

    if ($sql === '') {
        echo json_encode(['ok' => false, 'message' => __('SQL query is empty', 'syncxora')]);
        exit;
    }

    $preview = ExternalDb::runSelect($connection, $sql, 100);
    $columns = $preview['columns'];

    if (!empty($_POST['column_types']) && is_array($_POST['column_types'])) {
        foreach ($columns as &$col) {
            $name = $col['name'];
            if (isset($_POST['column_types'][$name])) {
                $col['type'] = (string) $_POST['column_types'][$name];
            }
        }
        unset($col);
    }

    if ($id > 0 && ($saveTypes || isset($_POST['sql_query']))) {
        $query->update([
            'id'                   => $id,
            'sql_query'            => $sql,
            'last_preview_columns' => json_encode($columns, JSON_UNESCAPED_UNICODE),
        ]);
    }

    $html = '<div class="table-responsive"><table class="table table-sm table-hover"><thead><tr>';
    foreach ($columns as $col) {
        $html .= '<th>' . Html::entities_deep($col['name'])
            . '<br><select class="form-select form-select-sm syncxora-col-type" data-col="'
            . Html::entities_deep($col['name']) . '">';
        foreach (['string', 'int', 'decimal', 'date', 'datetime', 'boolean'] as $type) {
            $sel = ($col['type'] === $type) ? ' selected' : '';
            $html .= '<option value="' . $type . '"' . $sel . '>' . $type . '</option>';
        }
        $html .= '</select></th>';
    }
    $html .= '</tr></thead><tbody>';
    foreach ($preview['rows'] as $row) {
        $html .= '<tr>';
        foreach ($columns as $col) {
            $val = $row[$col['name']] ?? '';
            if (is_array($val) || is_object($val)) {
                $val = json_encode($val);
            }
            $html .= '<td>' . Html::entities_deep((string) $val) . '</td>';
        }
        $html .= '</tr>';
    }
    $html .= '</tbody></table></div>';
    $html .= '<p class="text-muted">' . sprintf(__('%d row(s) previewed', 'syncxora'), count($preview['rows'])) . '</p>';

    if ($id > 0) {
        $html .= '<button type="button" class="btn btn-sm btn-outline-secondary" id="syncxora-save-types" data-id="' . $id . '">'
            . __('Save column types', 'syncxora') . '</button>';
    } else {
        $html .= '<p class="text-muted">'
            . __('Preview OK. You can save the query with + Add.', 'syncxora')
            . '</p>';
    }

    echo json_encode([
        'ok'      => true,
        'html'    => $html,
        'columns' => $columns,
        'count'   => count($preview['rows']),
    ]);
} catch (Throwable $e) {
    echo json_encode(['ok' => false, 'message' => $e->getMessage()]);
}
