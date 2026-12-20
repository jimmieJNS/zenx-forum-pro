<?php
/**
 * zenX Forum Pro housekeeping + Floorum nav link.
 *
 * On Floorum/Pro page loads: expire due subscriptions, reconcile paid
 * plan-product orders into subscriptions, and dispatch lead alerts
 * for new open jobs. Also adds a "Go Pro" link to the Floorum nav.
 * Inert everywhere else and when zenX Floorum is not installed.
 */
if (!defined('IS_ADMIN_FLAG')) {
    die('Illegal Access');
}
$forumProPage = (string)($_GET['main_page'] ?? '');
if (!in_array($forumProPage, ['floorum', 'forum_pro'], true)) {
    return;
}
require_once dirname(__DIR__) . '/classes/ZenxForumProManager.php';
if (!ZenxForumProManager::enabled() || !ZenxForumProManager::floorumInstalled()) {
    return;
}
// Floorum manager class is needed for distance + email helpers.
$forumProFloorumFiles = glob(DIR_FS_CATALOG
    . 'zc_plugins/ZenxFloorum/*/catalog/includes/classes/ZenxFloorumManager.php');
if (!$forumProFloorumFiles) { // legacy Floorum dual-read
    $forumProFloorumFiles = glob(DIR_FS_CATALOG . 'zc_plugins/JnsFloorum/*/catalog/includes/classes/JnsFloorumManager.php');
}
if ($forumProFloorumFiles) {
    require_once $forumProFloorumFiles[0];
    if (!class_exists('ZenxFloorumManager', false) && class_exists('JnsFloorumManager', false)) {
        class_alias('JnsFloorumManager', 'ZenxFloorumManager');
    }
}
ZenxForumProManager::housekeeping();

if ($forumProPage === 'floorum') {
    $forumProUrl = zen_href_link('forum_pro', '', 'SSL');
    ob_start(static function (string $html) use ($forumProUrl): string {
        if (strpos($html, 'data-forum-pro-link') !== false
            || stripos($html, '</body>') === false) {
            return $html;
        }
        $link = '<a data-forum-pro-link="1" href="'
            . htmlspecialchars($forumProUrl, ENT_QUOTES, 'UTF-8')
            . '" style="color:#ffd9a8;font-weight:800">Go Pro</a>';
        // Insert inside the Floorum nav only. Do NOT match the first
        // </div></nav> in the document: on most templates that is the
        // store header/utility nav, which would expose Go Pro outside
        // the Floorum. Anchor on the Floorum nav markup, then its close.
        $navStart = strpos($html, '<nav class="main">');
        if ($navStart === false) {
            return $html;
        }
        $pos = strpos($html, '</div></nav>', $navStart);
        if ($pos !== false) {
            return substr($html, 0, $pos) . $link . substr($html, $pos);
        }
        return $html;
    });
}
