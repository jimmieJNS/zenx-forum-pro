<?php
use Zencart\PluginSupport\ScriptedInstaller as ScriptedInstallBase;

/**
 * zenX Forum Pro installer. Separate paid-upgrade module for the free
 * zenX Floorum. Idempotent: plan/subscription/lead-alert tables and
 * default plans are created only if missing. Uninstall removes the
 * admin menu entry and settings; Pro tables (and any plan products
 * already created in the catalog) are kept — documented purge SQL in
 * README — so reinstalling does not wipe paid subscriptions.
 */
class ScriptedInstaller extends ScriptedInstallBase
{
    public static function settingDefs(): array
    {
        return [
            'ZENX_FORUM_PRO_ENABLED' => ['Forum Pro Enabled (1/0)', '1'],
            'ZENX_FORUM_PRO_PAID_STATUSES' => ['Paid Order Statuses for Auto-Activation (comma list)', '2,3'],
            'ZENX_FORUM_PRO_DEFAULT_RADIUS' => ['Default Lead Alert Radius (miles)', '50'],
            'ZENX_FORUM_PRO_CATEGORY_NAME' => ['Plan Products Category Name', 'Floorum Pro'],
        ];
    }

    protected function executeInstall()
    {
        global $db;
        require_once dirname(__DIR__) . '/catalog/includes/classes/JnsForumProManager.php';
        JnsForumProManager::ensureSchema();

        $groupId = 0;
        $check = $db->Execute("SELECT configuration_group_id FROM " . TABLE_CONFIGURATION_GROUP
            . " WHERE configuration_group_title = 'zenX Forum Pro' LIMIT 1");
        if (!$check->EOF) {
            $groupId = (int)$check->fields['configuration_group_id'];
        } else {
            $db->Execute("INSERT INTO " . TABLE_CONFIGURATION_GROUP
                . " (configuration_group_title, configuration_group_description, sort_order, visible)"
                . " VALUES ('zenX Forum Pro', 'Paid Floorum upgrades: featured, lead alerts, verified (Tools > zenX Forum Pro)', 916, 0)");
            $groupId = (int)$db->Insert_ID();
        }
        $db->Execute("UPDATE " . TABLE_CONFIGURATION_GROUP
            . " SET visible = 0 WHERE configuration_group_id = " . $groupId);
        $sort = 10;
        foreach (self::settingDefs() as $key => [$title, $default]) {
            $this->addConfigurationKey($key, [
                'configuration_title' => $title,
                'configuration_value' => $default,
                'configuration_description' => 'Managed in Tools > zenX Forum Pro.',
                'configuration_group_id' => $groupId,
                'sort_order' => $sort++,
            ]);
        }
        zen_deregister_admin_pages(['toolsJnsForumPro']);
        zen_register_admin_page('toolsJnsForumPro', 'BOX_TOOLS_JNS_FORUM_PRO',
            'FILENAME_JNS_FORUM_PRO', '', 'tools', 'Y', 93);
        $db->Execute("INSERT IGNORE INTO " . TABLE_ADMIN_PAGES_TO_PROFILES
            . " (profile_id, page_key) VALUES (1, 'toolsJnsForumPro')");
        parent::executeInstall();
    }

    protected function executeUpgrade($oldVersion)
    {
        $this->executeInstall();
        parent::executeUpgrade($oldVersion);
    }

    protected function executeUninstall()
    {
        zen_deregister_admin_pages(['toolsJnsForumPro']);
        $this->deleteConfigurationKeys(array_keys(self::settingDefs()));
        parent::executeUninstall();
    }
}
