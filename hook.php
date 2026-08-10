<?php

/**
 * SyncXora install / uninstall / upgrade hooks
 *
 * @author  Devanta <https://github.com/devantadev>
 * @license GPLv3
 */

use GlpiPlugin\Syncxora\Profile;

function plugin_syncxora_install()
{
    global $DB;

    $migration         = new Migration(PLUGIN_SYNCXORA_VERSION);
    $default_charset   = DBConnection::getDefaultCharset();
    $default_collation = DBConnection::getDefaultCollation();
    $default_key_sign  = DBConnection::getDefaultPrimaryKeySignOption();

    if (!$DB->tableExists('glpi_plugin_syncxora_connections')) {
        $migration->displayMessage(sprintf(__('Creating table %s'), 'glpi_plugin_syncxora_connections'));
        $DB->query("CREATE TABLE IF NOT EXISTS `glpi_plugin_syncxora_connections` (
            `id` int {$default_key_sign} NOT NULL AUTO_INCREMENT,
            `name` varchar(255) NOT NULL,
            `driver` varchar(50) NOT NULL DEFAULT 'mysql',
            `host` varchar(255) NOT NULL,
            `port` int NOT NULL DEFAULT 3306,
            `database_name` varchar(255) NOT NULL,
            `user` varchar(255) NOT NULL,
            `password` text,
            `options` text,
            `is_active` tinyint NOT NULL DEFAULT 1,
            `entities_id` int {$default_key_sign} NOT NULL DEFAULT 0,
            `is_recursive` tinyint NOT NULL DEFAULT 0,
            `date_creation` timestamp NULL DEFAULT NULL,
            `date_mod` timestamp NULL DEFAULT NULL,
            PRIMARY KEY (`id`),
            KEY `name` (`name`),
            KEY `is_active` (`is_active`),
            KEY `entities_id` (`entities_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET={$default_charset} COLLATE={$default_collation} ROW_FORMAT=DYNAMIC")
            or die($DB->error());
    }

    if (!$DB->tableExists('glpi_plugin_syncxora_queries')) {
        $migration->displayMessage(sprintf(__('Creating table %s'), 'glpi_plugin_syncxora_queries'));
        $DB->query("CREATE TABLE IF NOT EXISTS `glpi_plugin_syncxora_queries` (
            `id` int {$default_key_sign} NOT NULL AUTO_INCREMENT,
            `plugin_syncxora_connections_id` int {$default_key_sign} NOT NULL DEFAULT 0,
            `name` varchar(255) NOT NULL,
            `sql_query` longtext,
            `last_preview_columns` text,
            `entities_id` int {$default_key_sign} NOT NULL DEFAULT 0,
            `is_recursive` tinyint NOT NULL DEFAULT 0,
            `date_creation` timestamp NULL DEFAULT NULL,
            `date_mod` timestamp NULL DEFAULT NULL,
            PRIMARY KEY (`id`),
            KEY `plugin_syncxora_connections_id` (`plugin_syncxora_connections_id`),
            KEY `name` (`name`),
            KEY `entities_id` (`entities_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET={$default_charset} COLLATE={$default_collation} ROW_FORMAT=DYNAMIC")
            or die($DB->error());
    }

    if (!$DB->tableExists('glpi_plugin_syncxora_mappings')) {
        $migration->displayMessage(sprintf(__('Creating table %s'), 'glpi_plugin_syncxora_mappings'));
        $DB->query("CREATE TABLE IF NOT EXISTS `glpi_plugin_syncxora_mappings` (
            `id` int {$default_key_sign} NOT NULL AUTO_INCREMENT,
            `plugin_syncxora_queries_id` int {$default_key_sign} NOT NULL DEFAULT 0,
            `name` varchar(255) NOT NULL,
            `target_itemtype` varchar(100) NOT NULL,
            `field_mapping` text,
            `dedupe_field` varchar(255) DEFAULT NULL,
            `dedupe_target_field` varchar(255) DEFAULT NULL,
            `on_conflict` varchar(20) NOT NULL DEFAULT 'update',
            `is_active` tinyint NOT NULL DEFAULT 1,
            `use_cron` tinyint NOT NULL DEFAULT 0,
            `entities_id` int {$default_key_sign} NOT NULL DEFAULT 0,
            `is_recursive` tinyint NOT NULL DEFAULT 0,
            `date_creation` timestamp NULL DEFAULT NULL,
            `date_mod` timestamp NULL DEFAULT NULL,
            PRIMARY KEY (`id`),
            KEY `plugin_syncxora_queries_id` (`plugin_syncxora_queries_id`),
            KEY `target_itemtype` (`target_itemtype`),
            KEY `is_active` (`is_active`),
            KEY `use_cron` (`use_cron`),
            KEY `entities_id` (`entities_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET={$default_charset} COLLATE={$default_collation} ROW_FORMAT=DYNAMIC")
            or die($DB->error());
    }

    if (!$DB->tableExists('glpi_plugin_syncxora_synclogs')) {
        $migration->displayMessage(sprintf(__('Creating table %s'), 'glpi_plugin_syncxora_synclogs'));
        $DB->query("CREATE TABLE IF NOT EXISTS `glpi_plugin_syncxora_synclogs` (
            `id` int {$default_key_sign} NOT NULL AUTO_INCREMENT,
            `plugin_syncxora_mappings_id` int {$default_key_sign} NOT NULL DEFAULT 0,
            `items_id` int {$default_key_sign} NOT NULL DEFAULT 0,
            `itemtype` varchar(100) NOT NULL,
            `action` varchar(20) NOT NULL,
            `diff` longtext,
            `executed_by` varchar(20) NOT NULL DEFAULT 'manual',
            `date` timestamp NULL DEFAULT NULL,
            `users_id` int {$default_key_sign} NOT NULL DEFAULT 0,
            PRIMARY KEY (`id`),
            KEY `plugin_syncxora_mappings_id` (`plugin_syncxora_mappings_id`),
            KEY `item` (`itemtype`, `items_id`),
            KEY `date` (`date`),
            KEY `action` (`action`)
        ) ENGINE=InnoDB DEFAULT CHARSET={$default_charset} COLLATE={$default_collation} ROW_FORMAT=DYNAMIC")
            or die($DB->error());
    }

    $migration->executeMigration();
    Profile::initProfile();
    Profile::createFirstAccess($_SESSION['glpiactiveprofile']['id'] ?? 0);

    return true;
}

function plugin_syncxora_uninstall()
{
    global $DB;

    $tables = [
        'glpi_plugin_syncxora_synclogs',
        'glpi_plugin_syncxora_mappings',
        'glpi_plugin_syncxora_queries',
        'glpi_plugin_syncxora_connections',
    ];

    $migration = new Migration(PLUGIN_SYNCXORA_VERSION);
    foreach ($tables as $table) {
        if ($DB->tableExists($table)) {
            $migration->displayMessage(sprintf(__('Dropping table %s'), $table));
            $migration->dropTable($table);
        }
    }
    $migration->executeMigration();

    Profile::removeRightsFromSession();
    Profile::removeRightsFromDB();

    $cron = new CronTask();
    if ($cron->getFromDBbyName(GlpiPlugin\Syncxora\Cron::class, 'syncxorarun')) {
        $cron->delete(['id' => $cron->getID()]);
    }

    if (isset($_SESSION['glpimenu'])) {
        unset($_SESSION['glpimenu']);
    }

    return true;
}

function plugin_syncxora_upgrade($version)
{
    return plugin_syncxora_install();
}
