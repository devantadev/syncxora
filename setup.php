<?php

/**
 * SyncXora - External database synchronization for GLPI
 *
 * @author    Devanta <https://github.com/devantadev>
 * @license   GPLv3 https://www.gnu.org/licenses/gpl-3.0.html
 */

use Glpi\Plugin\Hooks;
use GlpiPlugin\Syncxora\Config;
use GlpiPlugin\Syncxora\Connection;
use GlpiPlugin\Syncxora\Cron;
use GlpiPlugin\Syncxora\Mapping;
use GlpiPlugin\Syncxora\Profile;
use GlpiPlugin\Syncxora\SyncLog;
use GlpiPlugin\Syncxora\Query;

define('PLUGIN_SYNCXORA_VERSION', '1.0.0');
define('PLUGIN_SYNCXORA_MIN_GLPI_VERSION', '10.0.0');
define('PLUGIN_SYNCXORA_MAX_GLPI_VERSION', '10.0.99');

function plugin_init_syncxora()
{
    global $PLUGIN_HOOKS;

    $PLUGIN_HOOKS[Hooks::CSRF_COMPLIANT]['syncxora'] = true;

    $plugin = new Plugin();
    if (!$plugin->isInstalled('syncxora') || !$plugin->isActivated('syncxora')) {
        return;
    }

    $menuStamp = PLUGIN_SYNCXORA_VERSION . '-menu-native-tabs';
    if (!isset($_SESSION['glpi_syncxora_menu_v']) || $_SESSION['glpi_syncxora_menu_v'] !== $menuStamp) {
        unset($_SESSION['glpimenu']);
        $_SESSION['glpi_syncxora_menu_v'] = $menuStamp;
    }

    Plugin::registerClass(Config::class);
    Plugin::registerClass(Connection::class);
    Plugin::registerClass(Query::class);
    Plugin::registerClass(Mapping::class);
    Plugin::registerClass(SyncLog::class, [
        'addtabon' => SyncLog::getTabTargets(),
    ]);
    Plugin::registerClass(Profile::class, [
        'addtabon' => ['Profile'],
    ]);

    CronTask::register(
        Cron::class,
        'syncxorarun',
        5 * MINUTE_TIMESTAMP,
        [
            'comment'   => __('Run active SyncXora mappings', 'syncxora'),
            'mode'      => CronTask::MODE_EXTERNAL,
            'allowmode' => CronTask::MODE_INTERNAL | CronTask::MODE_EXTERNAL,
        ]
    );

    if (Session::haveRight(Connection::$rightname, READ)
        || Session::haveRight('config', UPDATE)
    ) {
        $PLUGIN_HOOKS[Hooks::MENU_TOADD]['syncxora'] = [
            'config' => Config::class,
        ];
        $PLUGIN_HOOKS[Hooks::CONFIG_PAGE]['syncxora'] = 'front/config.php';
    }

    $PLUGIN_HOOKS[Hooks::ADD_CSS]['syncxora'] = 'css/syncxora.css';
    $PLUGIN_HOOKS[Hooks::ADD_JAVASCRIPT]['syncxora'] = 'js/syncxora.js';
}

function plugin_version_syncxora()
{
    return [
        'name'         => 'SyncXora',
        'version'      => PLUGIN_SYNCXORA_VERSION,
        'author'       => '<a href="https://github.com/devantadev" target="_blank" rel="noopener noreferrer">Devanta</a>',
        'license'      => 'GPLv3',
        'homepage'     => 'https://github.com/devantadev/syncxora',
        'requirements' => [
            'glpi' => [
                'min' => PLUGIN_SYNCXORA_MIN_GLPI_VERSION,
                'max' => PLUGIN_SYNCXORA_MAX_GLPI_VERSION,
            ],
            'php'  => [
                'min' => '8.1',
            ],
        ],
    ];
}

function plugin_syncxora_check_prerequisites()
{
    if (version_compare(GLPI_VERSION, PLUGIN_SYNCXORA_MIN_GLPI_VERSION, 'lt')) {
        if (method_exists('Toolbox', 'logError')) {
            Toolbox::logError('SyncXora requires GLPI >= ' . PLUGIN_SYNCXORA_MIN_GLPI_VERSION);
        }
        return false;
    }
    if (version_compare(GLPI_VERSION, PLUGIN_SYNCXORA_MAX_GLPI_VERSION, 'ge')) {
        if (method_exists('Toolbox', 'logError')) {
            Toolbox::logError('SyncXora requires GLPI < ' . PLUGIN_SYNCXORA_MAX_GLPI_VERSION);
        }
        return false;
    }
    return true;
}

function plugin_syncxora_check_config($verbose = false)
{
    return true;
}
