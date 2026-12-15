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
            // Advanced Shipper method id whose custom-field values count as
            // free-shipping eligible. Blank/0 = do not use Advanced Shipper.
            'JNS_CARTDRAWER_ADVSHIPPER_METHOD' => ['Cart Drawer Advanced Shipper Method ID (blank = none)', ''],
        ];
    }

    protected function executeInstall()
    {
        global $db;
        // Hidden configuration group, found by title (never claim a fixed
        // id: another plugin may already own any given number).
        $group = $db->Execute("SELECT configuration_group_id FROM " . TABLE_CONFIGURATION_GROUP
            . " WHERE configuration_group_title = 'zenX Cart Drawer' ORDER BY configuration_group_id LIMIT 1");
        if ($group->EOF) {
            $db->Execute("INSERT INTO " . TABLE_CONFIGURATION_GROUP
                . " (configuration_group_title, configuration_group_description, sort_order, visible)"
                . " VALUES ('zenX Cart Drawer', 'Ajax cart drawer settings (Tools > Cart Drawer)', 0, 0)");
            $groupId = (int)$db->Insert_ID();
        } else {
            $groupId = (int)$group->fields['configuration_group_id'];
        }
        $sort = 10;
        foreach (self::settingDefs() as $key => [$title, $default]) {
            $exists = $db->Execute("SELECT configuration_id FROM " . TABLE_CONFIGURATION
                . " WHERE configuration_key = '" . $db->prepare_input($key) . "' LIMIT 1");
            if (!$exists->EOF) {
                continue; // keep the merchant's existing value
            }
            $this->addConfigurationKey($key, [
                'configuration_title' => $title,
                'configuration_value' => $default,
                'configuration_description' => 'Managed on Tools > Cart Drawer.',
                'configuration_group_id' => $groupId,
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

    protected function executeUpgrade($oldVersion)
    {
        // Idempotent: adds any new settings/pages, keeps existing values.
        $this->executeInstall();
        parent::executeUpgrade($oldVersion);
    }

    protected function executeUninstall()
    {
        zen_deregister_admin_pages(['toolsJnsCartDrawer']);
        $this->deleteConfigurationKeys(array_keys(self::settingDefs()));
        global $db;
        $db->Execute("DELETE FROM " . TABLE_CONFIGURATION_GROUP
            . " WHERE configuration_group_title = 'zenX Cart Drawer'"
            . " AND configuration_group_description = 'Ajax cart drawer settings (Tools > Cart Drawer)'");
        parent::executeUninstall();
    }
}
