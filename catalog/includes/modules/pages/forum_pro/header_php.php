<?php
/**
 * zenX Forum Pro storefront page: plans, buy links (normal checkout),
 * and the logged-in installer's subscription status.
 */
$forumProManagerFiles = glob(DIR_FS_CATALOG
    . 'zc_plugins/JnsForumPro/*/catalog/includes/classes/JnsForumProManager.php');
require_once $forumProManagerFiles[0];
$forumProFloorumFiles = glob(DIR_FS_CATALOG
    . 'zc_plugins/JnsFloorum/*/catalog/includes/classes/JnsFloorumManager.php');
if ($forumProFloorumFiles) {
    require_once $forumProFloorumFiles[0];
}
$robotsNoIndex = false;
$forumProE = static fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
$forumProCustomerId = (int)($_SESSION['customer_id'] ?? 0);
$forumProInstalled = JnsForumProManager::floorumInstalled();
$forumProPlans = [];
$forumProMyProfile = null;
$forumProBenefits = null;
$forumProFeatured = [];
if ($forumProInstalled && JnsForumProManager::enabled()) {
    JnsForumProManager::ensureSchema();
    $forumProPlans = JnsForumProManager::plans(true);
    if ($forumProCustomerId > 0) {
        $row = $db->Execute("SELECT * FROM " . JnsForumProManager::floorumTable('profiles')
            . " WHERE customers_id = $forumProCustomerId LIMIT 1");
        if (!$row->EOF) {
            $forumProMyProfile = $row->fields;
            $forumProBenefits = JnsForumProManager::benefits(
                (int)$forumProMyProfile['profile_id']);
        }
    }
    $rows = $db->Execute("SELECT profile_id, business_name, base_town, base_zip, verified"
        . " FROM " . JnsForumProManager::floorumTable('profiles')
        . " WHERE status = 'approved' AND featured = 1 ORDER BY business_name LIMIT 12");
    while (!$rows->EOF) {
        $forumProFeatured[] = $rows->fields;
        $rows->MoveNext();
    }
}
$breadcrumb->add('The Floorum', zen_href_link('floorum', '', 'SSL'));
$breadcrumb->add('Floorum Pro');
