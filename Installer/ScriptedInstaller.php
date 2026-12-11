<?php
use Zencart\PluginSupport\ScriptedInstaller as ScriptedInstallBase;

class ScriptedInstaller extends ScriptedInstallBase
{
    public static function settingDefs()
    {
        // key => [title, default]
        return [
            'JNS_CARTDRAWER_ENABLED' => ['Cart Drawer Enabled', '1'],
            'JNS_CARTDRAWER_FREE_SHIP_THRESHOLD' => ['Cart Drawer Free-Shipping Threshold', '100'],
            'JNS_CARTDRAWER_PHONE' => ['Cart Drawer Store Phone (optional, shown in Call for Price messages)', ''],
            'JNS_CARTDRAWER_FREE_SHIP_TEXT' => ['Cart Drawer Free-Shipping Note (blank = default text)', ''],
        ];
    }

    protected function executeInstall()
    {
        global $db;
        // Hidden configuration group 908; settings live in Tools > Cart Drawer.
        $check = $db->Execute("SELECT configuration_group_id FROM " . TABLE_CONFIGURATION_GROUP . " WHERE configuration_group_id = 908");
        if ($check->EOF) {
            $db->Execute("INSERT INTO " . TABLE_CONFIGURATION_GROUP . "
                (configuration_group_id, configuration_group_title, configuration_group_description, sort_order, visible)
                VALUES (908, 'zenX Cart Drawer', 'Ajax cart drawer settings (Tools > Cart Drawer)', 908, 0)");
        } else {
            $db->Execute("UPDATE " . TABLE_CONFIGURATION_GROUP . " SET visible = 0 WHERE configuration_group_id = 908");
        }
        $sort = 10;
        foreach (self::settingDefs() as $key => [$title, $default]) {
            $this->addConfigurationKey($key, [
                'configuration_title' => $title,
                'configuration_value' => $default,
                'configuration_description' => 'Managed on Tools > Cart Drawer.',
                'configuration_group_id' => 908,
                'sort_order' => $sort++,
            ]);
        }
        zen_deregister_admin_pages(['toolsJnsCartDrawer']);
        zen_register_admin_page('toolsJnsCartDrawer', 'BOX_TOOLS_JNS_CARTDRAWER',
            'FILENAME_JNS_CARTDRAWER', '', 'tools', 'Y', 18);
        $db->Execute("INSERT IGNORE INTO " . TABLE_ADMIN_PAGES_TO_PROFILES . " (profile_id, page_key)
            VALUES (1, 'toolsJnsCartDrawer')");
        parent::executeInstall();
    }

    protected function executeUninstall()
    {
        zen_deregister_admin_pages(['toolsJnsCartDrawer']);
        $this->deleteConfigurationKeys(array_keys(self::settingDefs()));
        parent::executeUninstall();
    }
}
