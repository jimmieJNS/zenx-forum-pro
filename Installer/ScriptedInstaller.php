<?php
if (!defined('IS_ADMIN_FLAG') && PHP_SAPI !== 'cli') { die('Illegal Access'); }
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

    /** ScriptedInstallHelpers (addConfigurationKey/deleteConfigurationKeys/
     *  addConfigurationGroup) arrived in Zen Cart 2.0.1; on 2.0.0 do the
     *  same work directly. addConfigurationGroup also changed signature:
     *  2.0.1 takes (string $title, array $properties), 2.1+ takes
     *  (array $properties). */
    private function zenxAddConfigurationKey(string $key, array $properties): void
    {
        if (method_exists($this, 'addConfigurationKey')) {
            $this->addConfigurationKey($key, $properties);
            return;
        }
        global $db;
        $exists = $db->Execute("SELECT configuration_id FROM " . TABLE_CONFIGURATION
            . " WHERE configuration_key = '" . $db->prepare_input($key) . "' LIMIT 1");
        if (!$exists->EOF) return;
        $data = ['configuration_key' => $key, 'date_added' => 'now()'];
        foreach (['configuration_title', 'configuration_value', 'configuration_description',
                  'configuration_group_id', 'sort_order', 'use_function', 'set_function',
                  'val_function'] as $field) {
            if (isset($properties[$field])) $data[$field] = $properties[$field];
        }
        zen_db_perform(TABLE_CONFIGURATION, $data);
    }

    private function zenxDeleteConfigurationKeys(array $keys): void
    {
        if (method_exists($this, 'deleteConfigurationKeys')) {
            $this->deleteConfigurationKeys($keys);
            return;
        }
        if (empty($keys)) return;
        global $db;
        $list = implode("','", array_map(static fn ($v) => $db->prepare_input((string)$v), $keys));
        $db->Execute("DELETE FROM " . TABLE_CONFIGURATION
            . " WHERE configuration_key IN ('" . $list . "')");
    }
    public static function settingDefs(): array
    {
        return [
            'ZENX_FORUM_PRO_ENABLED' => ['Forum Pro Enabled (1/0)', '1'],
            'ZENX_FORUM_PRO_PAID_STATUSES' => ['Paid Order Statuses for Auto-Activation (comma list)', '2,3'],
            'ZENX_FORUM_PRO_DEFAULT_RADIUS' => ['Default Lead Alert Radius (miles)', '50'],
            'ZENX_FORUM_PRO_CATEGORY_NAME' => ['Plan Products Category Name', 'Floorum Pro'],
        ];
    }

    /**
     * Rename migration: releases before v1.0.1 shipped under the legacy
     * plugin folder/identity JnsForumPro; this release ships as ZenxForumPro.
     * Configuration keys, tables, settings and merchant data are
     * preserved untouched. This removes the legacy plugin registration,
     * moves version history and admin-profile access to the new
     * identity, deregisters the legacy admin page(s), and rewrites any
     * stored set_function/use_function strings that named legacy
     * classes/functions. The legacy strings in this one method are the
     * only place the old identity remains, solely to find and migrate
     * it. After installing v1.0.1 the old plugin folder can be deleted.
     */
    private function migrateRenamedPlugin(): void
    {
        global $db;
        $legacyKey = 'JnsForumPro';
        $legacyPages = ['toolsJnsForumPro'];
        $newPage = 'toolsZenxForumPro';
        $prefix = defined('DB_PREFIX') ? (string)DB_PREFIX : '';
        $exists = static function (string $table) use ($db): bool {
            $row = $db->Execute("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '" . zen_db_input($table) . "' LIMIT 1");
            return !$row->EOF;
        };
        $versionsTable = defined('TABLE_PLUGIN_CONTROL_VERSIONS') ? TABLE_PLUGIN_CONTROL_VERSIONS : $prefix . 'plugin_control_versions';
        if ($exists($versionsTable)) {
            $db->Execute("INSERT IGNORE INTO " . $versionsTable . " (unique_key, version, author, zc_versions, infs) SELECT 'ZenxForumPro', version, 'zenX', zc_versions, infs FROM " . $versionsTable . " WHERE unique_key = '" . zen_db_input($legacyKey) . "'");
            $db->Execute("DELETE FROM " . $versionsTable . " WHERE unique_key = '" . zen_db_input($legacyKey) . "'");
        }
        $pluginTable = defined('TABLE_PLUGIN_CONTROL') ? TABLE_PLUGIN_CONTROL : $prefix . 'plugin_control';
        if ($exists($pluginTable)) {
            $db->Execute("DELETE FROM " . $pluginTable . " WHERE unique_key = '" . zen_db_input($legacyKey) . "'");
        }
        $profilesTable = defined('TABLE_ADMIN_PAGES_TO_PROFILES') ? TABLE_ADMIN_PAGES_TO_PROFILES : $prefix . 'admin_pages_to_profiles';
        foreach ($legacyPages as $legacyPage) {
            if ($newPage !== null && $exists($profilesTable)) {
                $db->Execute("INSERT IGNORE INTO " . $profilesTable . " (profile_id, page_key) SELECT profile_id, '" . zen_db_input($newPage) . "' FROM " . $profilesTable . " WHERE page_key = '" . zen_db_input($legacyPage) . "'");
                $db->Execute("DELETE FROM " . $profilesTable . " WHERE page_key = '" . zen_db_input($legacyPage) . "'");
            }
        }
        if ($legacyPages !== [] && function_exists('zen_deregister_admin_pages')) {
            zen_deregister_admin_pages($legacyPages);
        }
        $configTable = defined('TABLE_CONFIGURATION') ? TABLE_CONFIGURATION : $prefix . 'configuration';
        if ($exists($configTable)) {
            $rows = $db->Execute("SELECT configuration_id, set_function, use_function FROM " . $configTable . " WHERE set_function LIKE '%jns%' OR set_function LIKE '%Jns%' OR use_function LIKE '%jns%' OR use_function LIKE '%Jns%'");
            $map = ['JnsForumPro' => 'ZenxForumPro', 'jns_lac_' => 'zenx_lac_'];
            while (!$rows->EOF) {
                $set = str_replace(array_keys($map), array_values($map), (string)($rows->fields['set_function'] ?? ''));
                $use = str_replace(array_keys($map), array_values($map), (string)($rows->fields['use_function'] ?? ''));
                if ($set !== (string)($rows->fields['set_function'] ?? '') || $use !== (string)($rows->fields['use_function'] ?? '')) {
                    $db->Execute("UPDATE " . $configTable . " SET set_function = '" . zen_db_input($set) . "', use_function = '" . zen_db_input($use) . "' WHERE configuration_id = " . (int)$rows->fields['configuration_id']);
                }
                $rows->MoveNext();
            }
        }
    }

    protected function executeInstall()
    {
        $this->migrateRenamedPlugin();
        global $db;
        require_once dirname(__DIR__) . '/catalog/includes/classes/ZenxForumProManager.php';
        ZenxForumProManager::ensureSchema();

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
            $this->zenxAddConfigurationKey($key, [
                'configuration_title' => $title,
                'configuration_value' => $default,
                'configuration_description' => 'Managed in Tools > zenX Forum Pro.',
                'configuration_group_id' => $groupId,
                'sort_order' => $sort++,
            ]);
        }
        zen_deregister_admin_pages(['toolsZenxForumPro']);
        zen_register_admin_page('toolsZenxForumPro', 'BOX_TOOLS_ZENX_FORUM_PRO',
            'FILENAME_ZENX_FORUM_PRO', '', 'tools', 'Y', 93);
        $db->Execute("INSERT IGNORE INTO " . TABLE_ADMIN_PAGES_TO_PROFILES
            . " (profile_id, page_key) VALUES (1, 'toolsZenxForumPro')");
        parent::executeInstall();
    }

    protected function executeUpgrade($oldVersion = null) // = null: Zen Cart 2.0/2.0.1 parent declares executeUpgrade() with no parameter; a required parameter here is a declaration-compatibility fatal on those cores
    {
        $this->executeInstall();
        parent::executeUpgrade($oldVersion);
    }
    /** Remove this plugin's Configuration section once its keys are
     *  gone. Only deletes the group row when no configuration rows
     *  remain in it, so a shared group (e.g. the common "zenX"
     *  group) survives while another plugin still uses it. */
    private function zenxDeleteEmptyConfigurationGroup(string $title): void
    {
        global $db;
        $prefix = defined('DB_PREFIX') ? (string)DB_PREFIX : '';
        $groupTable = defined('TABLE_CONFIGURATION_GROUP')
            ? TABLE_CONFIGURATION_GROUP : $prefix . 'configuration_group';
        $configTable = defined('TABLE_CONFIGURATION')
            ? TABLE_CONFIGURATION : $prefix . 'configuration';
        $db->Execute("DELETE FROM " . $groupTable
            . " WHERE configuration_group_title = '"
            . $db->prepare_input($title) . "'"
            . " AND NOT EXISTS (SELECT 1 FROM " . $configTable
            . " WHERE " . $configTable . ".configuration_group_id = "
            . $groupTable . ".configuration_group_id)");
    }

    /** Hide this plugin's Configuration section on uninstall while
     *  keeping its setting values for a reinstall (documented in
     *  README/INSTRUCTIONS, with purge SQL there). */
    private function zenxHideConfigurationGroup(string $title): void
    {
        global $db;
        $prefix = defined('DB_PREFIX') ? (string)DB_PREFIX : '';
        $groupTable = defined('TABLE_CONFIGURATION_GROUP')
            ? TABLE_CONFIGURATION_GROUP : $prefix . 'configuration_group';
        $db->Execute("UPDATE " . $groupTable . " SET visible = 0"
            . " WHERE configuration_group_title = '"
            . $db->prepare_input($title) . "'");
    }



    protected function executeUninstall()
    {
        zen_deregister_admin_pages(['toolsZenxForumPro', 'toolsJnsForumPro']);
        global $db;
        $db->Execute("DELETE FROM " . TABLE_ADMIN_PAGES_TO_PROFILES . " WHERE page_key IN ('toolsZenxForumPro', 'toolsJnsForumPro')");
        $this->zenxDeleteConfigurationKeys(array_keys(self::settingDefs()));
        $this->zenxDeleteEmptyConfigurationGroup('zenX Forum Pro');
        parent::executeUninstall();
    }
}
