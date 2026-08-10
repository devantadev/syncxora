<?php

namespace GlpiPlugin\Syncxora;

use CommonGLPI;
use DbUtils;
use Profile as GlpiProfile;
use ProfileRight;
use Session;

class Profile extends ProfileRight
{
    public static function getTypeName($nb = 0)
    {
        return __('SyncXora', 'syncxora');
    }

    public static function getAllRights($all = false)
    {
        return [
            [
                'itemtype' => Connection::class,
                'label'    => __('SyncXora connections & mappings', 'syncxora'),
                'field'    => 'plugin_syncxora',
            ],
            [
                'itemtype' => Mapping::class,
                'label'    => __('SyncXora run synchronization', 'syncxora'),
                'field'    => 'plugin_syncxora_sync',
            ],
        ];
    }

    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        if ($item->getType() === 'Profile') {
            return self::getTypeName();
        }
        return '';
    }

    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        if ($item->getType() === 'Profile') {
            $prof = new self();
            $prof->showForm($item->getID());
        }
        return true;
    }

    public function showForm($profiles_id = 0, $openform = true, $closeform = true)
    {
        echo "<div class='firstbloc'>";
        $canedit = Session::haveRight('profile', UPDATE);
        if ($canedit && $openform) {
            $profile = new GlpiProfile();
            echo "<form method='post' action='" . $profile->getFormURL() . "'>";
        }

        $profile = new GlpiProfile();
        $profile->getFromDB($profiles_id);
        if ($profile->getField('interface') === 'central') {
            $profile->displayRightsChoiceMatrix(self::getAllRights(), [
                'canedit'       => $canedit,
                'default_class' => 'tab_bg_2',
                'title'         => __('SyncXora', 'syncxora'),
            ]);
        }

        if ($canedit && $closeform) {
            echo "<div class='center'>";
            echo \Html::hidden('id', ['value' => $profiles_id]);
            echo \Html::submit(_sx('button', 'Save'), ['name' => 'update', 'class' => 'btn btn-primary']);
            echo "</div>\n";
            \Html::closeForm();
        }
        echo "</div>";
    }

    public static function initProfile()
    {
        $dbu    = new DbUtils();
        $rights = self::getAllRights(true);
        foreach ($rights as $data) {
            if ($dbu->countElementsInTable('glpi_profilerights', ['name' => $data['field']]) === 0) {
                ProfileRight::addProfileRights([$data['field']]);
            }
        }
    }

    public static function createFirstAccess($profiles_id)
    {
        if ((int) $profiles_id <= 0) {
            return;
        }
        self::initProfile();
        $rights = [];
        foreach (self::getAllRights() as $right) {
            $rights[$right['field']] = ALLSTANDARDRIGHT;
        }
        ProfileRight::updateProfileRights($profiles_id, $rights);
    }

    public static function removeRightsFromSession()
    {
        foreach (self::getAllRights() as $right) {
            if (isset($_SESSION['glpiactiveprofile'][$right['field']])) {
                unset($_SESSION['glpiactiveprofile'][$right['field']]);
            }
        }
    }

    public static function removeRightsFromDB()
    {
        foreach (self::getAllRights() as $right) {
            ProfileRight::deleteProfileRights([$right['field']]);
        }
    }
}
