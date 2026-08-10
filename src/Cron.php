<?php

namespace GlpiPlugin\Syncxora;

use CronTask;

class Cron
{
    public static function cronInfo($name)
    {
        switch ($name) {
            case 'syncxorarun':
                return ['description' => __('Run active SyncXora mappings', 'syncxora')];
        }
        return [];
    }

    public static function cronSyncxorarun(CronTask $task): int
    {
        global $DB;

        $iterator = $DB->request([
            'FROM'  => Mapping::getTable(),
            'WHERE' => [
                'is_active' => 1,
                'use_cron'  => 1,
            ],
        ]);

        $volume = 0;
        foreach ($iterator as $row) {
            $mapping = new Mapping();
            $mapping->getFromResultSet($row);
            $summary = SyncEngine::run($mapping, 'cron');
            $done = (int) $summary['inserted'] + (int) $summary['updated'];
            $volume += $done;
            $task->log(sprintf(
                'Mapping #%d %s: +%d ~%d skip=%d err=%d',
                (int) $mapping->getID(),
                (string) $mapping->fields['name'],
                $summary['inserted'],
                $summary['updated'],
                $summary['skipped'],
                $summary['errors']
            ));
        }

        $task->setVolume($volume);
        return $volume > 0 ? 1 : 0;
    }
}
