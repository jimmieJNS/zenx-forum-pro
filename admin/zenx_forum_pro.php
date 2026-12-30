<?php
if (!defined('IS_ADMIN_FLAG') && !is_file('includes/application_top.php')) { die('Illegal Access'); }
/** Tools > zenX Forum Pro: plans, products, manual activation, subs. */
require 'includes/application_top.php';
global $db, $messageStack;
require_once dirname(__DIR__) . '/catalog/includes/classes/ZenxForumProManager.php';
$floorumFiles = glob(DIR_FS_CATALOG
    . 'zc_plugins/ZenxFloorum/*/catalog/includes/classes/ZenxFloorumManager.php');
if (!$floorumFiles) { // legacy Floorum dual-read
    $floorumFiles = glob(DIR_FS_CATALOG . 'zc_plugins/JnsFloorum/*/catalog/includes/classes/JnsFloorumManager.php');
}
if ($floorumFiles) {
    require_once $floorumFiles[0];
    if (!class_exists('ZenxFloorumManager', false) && class_exists('JnsFloorumManager', false)) {
        class_alias('JnsFloorumManager', 'ZenxFloorumManager');
    }
}
ZenxForumProManager::ensureSchema();
$e = static fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
$tokenField = '<input type="hidden" name="securityToken" value="'
    . $e($_SESSION['securityToken'] ?? '') . '">';
$floorumOk = ZenxForumProManager::floorumInstalled();

function forum_pro_save_setting(string $key, string $value): void
{
    global $db;
    $check = $db->Execute("SELECT configuration_id FROM " . TABLE_CONFIGURATION
        . " WHERE configuration_key = '" . zen_db_input($key) . "' LIMIT 1");
    if ($check->EOF) {
        $group = $db->Execute("SELECT configuration_group_id FROM " . TABLE_CONFIGURATION_GROUP
            . " WHERE configuration_group_title = 'zenX Forum Pro' LIMIT 1");
        $groupId = $group->EOF ? 1 : (int)$group->fields['configuration_group_id'];
        $db->Execute("INSERT INTO " . TABLE_CONFIGURATION
            . " (configuration_title, configuration_key, configuration_value, configuration_description,"
            . " configuration_group_id, sort_order, date_added) VALUES ('" . zen_db_input($key) . "', '"
            . zen_db_input($key) . "', '" . zen_db_input($value) . "', 'Managed in Tools > zenX Forum Pro.', "
            . $groupId . ", 10, NOW())");
    } else {
        $db->Execute("UPDATE " . TABLE_CONFIGURATION . " SET configuration_value = '"
            . zen_db_input($value) . "', last_modified = NOW() WHERE configuration_key = '"
            . zen_db_input($key) . "'");
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals((string)($_SESSION['securityToken'] ?? ''),
        (string)($_POST['securityToken'] ?? ''))) {
        $messageStack->add_session('Security token mismatch.', 'error');
        zen_redirect(zen_href_link(FILENAME_ZENX_FORUM_PRO));
    }
    $action = (string)($_POST['pro_action'] ?? '');
    if ($action === 'settings') {
        forum_pro_save_setting('ZENX_FORUM_PRO_ENABLED',
            ($_POST['ZENX_FORUM_PRO_ENABLED'] ?? '') === '1' ? '1' : '0');
        forum_pro_save_setting('ZENX_FORUM_PRO_PAID_STATUSES',
            preg_replace('/[^0-9,]/', '', (string)($_POST['ZENX_FORUM_PRO_PAID_STATUSES'] ?? '2,3')) ?: '2,3');
        forum_pro_save_setting('ZENX_FORUM_PRO_DEFAULT_RADIUS',
            (string)max(1, (int)($_POST['ZENX_FORUM_PRO_DEFAULT_RADIUS'] ?? 50)));
        forum_pro_save_setting('ZENX_FORUM_PRO_CATEGORY_NAME',
            trim((string)($_POST['ZENX_FORUM_PRO_CATEGORY_NAME'] ?? '')) ?: 'Floorum Pro');
        $messageStack->add_session('Forum Pro settings saved.', 'success');
    } elseif ($action === 'plan_save') {
        $planId = (int)($_POST['plan_id'] ?? 0);
        $db->Execute("UPDATE " . ZenxForumProManager::table('plans') . " SET"
            . " title = '" . zen_db_input(trim((string)($_POST['title'] ?? ''))) . "',"
            . " description = '" . zen_db_input(trim((string)($_POST['description'] ?? ''))) . "',"
            . " price = " . max(0, (float)($_POST['price'] ?? 0)) . ","
            . " duration_days = " . max(1, (int)($_POST['duration_days'] ?? 30)) . ","
            . " featured = " . (($_POST['featured'] ?? '') === '1' ? 1 : 0) . ","
            . " lead_alerts = " . (($_POST['lead_alerts'] ?? '') === '1' ? 1 : 0) . ","
            . " verified = " . (($_POST['verified'] ?? '') === '1' ? 1 : 0) . ","
            . " radius_miles = " . max(0, (int)($_POST['radius_miles'] ?? 0)) . ","
            . " status = " . (($_POST['status'] ?? '') === '1' ? 1 : 0)
            . " WHERE plan_id = $planId");
        $messageStack->add_session('Plan saved. Re-run Create/link plan products to push price/name to the catalog product.', 'success');
    } elseif ($action === 'sync_products') {
        foreach (ZenxForumProManager::syncPlanProducts() as $msg) {
            $messageStack->add_session($msg, 'success');
        }
    } elseif ($action === 'grant') {
        $profileId = (int)($_POST['profile_id'] ?? 0);
        $planCode = (string)($_POST['plan_code'] ?? '');
        $days = max(0, (int)($_POST['days'] ?? 0));
        $source = in_array($_POST['source'] ?? '', ['manual', 'comp', 'cash', 'phone'], true)
            ? $_POST['source'] : 'manual';
        $subId = ZenxForumProManager::grant($profileId, $planCode, $days, $source, 0,
            max(0, (float)($_POST['amount'] ?? 0)), trim((string)($_POST['notes'] ?? '')));
        $messageStack->add_session($subId > 0
            ? 'Pro activated/extended for that installer.'
            : 'Could not activate — check the profile and plan.', $subId > 0 ? 'success' : 'error');
    } elseif ($action === 'sub_status') {
        ZenxForumProManager::setSubscriptionStatus((int)($_POST['id'] ?? 0),
            (string)($_POST['status'] ?? ''));
        $messageStack->add_session('Subscription updated; profile flags resynced.', 'success');
    } elseif ($action === 'housekeeping') {
        $expired = ZenxForumProManager::expireDue();
        $granted = ZenxForumProManager::reconcileOrders();
        $alerts = ZenxForumProManager::dispatchLeadAlerts();
        $messageStack->add_session("Housekeeping done: $expired expired, "
            . "$granted order activation(s), $alerts lead alert(s) sent.", 'success');
    }
    zen_redirect(zen_href_link(FILENAME_ZENX_FORUM_PRO));
}

$plans = ZenxForumProManager::plans(false);
$profiles = [];
$subs = [];
$alerts = [];
if ($floorumOk) {
    $rows = $db->Execute("SELECT profile_id, business_name, base_town, base_zip, status, featured, verified"
        . " FROM " . ZenxForumProManager::floorumTable('profiles') . " ORDER BY business_name");
    while (!$rows->EOF) {
        $profiles[] = $rows->fields;
        $rows->MoveNext();
    }
    $rows = $db->Execute("SELECT s.*, p.title AS plan_title, pr.business_name"
        . " FROM " . ZenxForumProManager::table('subscriptions') . " s"
        . " LEFT JOIN " . ZenxForumProManager::table('plans') . " p ON p.plan_code = s.plan_code"
        . " LEFT JOIN " . ZenxForumProManager::floorumTable('profiles') . " pr ON pr.profile_id = s.profile_id"
        . " ORDER BY s.status = 'active' DESC, s.expires_at DESC LIMIT 100");
    while (!$rows->EOF) {
        $subs[] = $rows->fields;
        $rows->MoveNext();
    }
    $rows = $db->Execute("SELECT a.*, pr.business_name, j.title AS job_title, j.town"
        . " FROM " . ZenxForumProManager::table('lead_alerts') . " a"
        . " LEFT JOIN " . ZenxForumProManager::floorumTable('profiles') . " pr ON pr.profile_id = a.profile_id"
        . " LEFT JOIN " . ZenxForumProManager::floorumTable('jobs') . " j ON j.job_id = a.job_id"
        . " ORDER BY a.date_added DESC LIMIT 30");
    while (!$rows->EOF) {
        $alerts[] = $rows->fields;
        $rows->MoveNext();
    }
}
$activeCount = 0;
foreach ($subs as $s) {
    if ($s['status'] === 'active' && strtotime($s['expires_at']) > time()) {
        $activeCount++;
    }
}
?>
<!doctype html>
<html <?php echo HTML_PARAMS; ?>>
<head>
<meta charset="<?php echo CHARSET; ?>">
<title>zenX Forum Pro</title>
<?php require DIR_WS_INCLUDES . 'admin_html_head.php'; ?>
<style>
.zenx-pro-admin{padding:18px 22px 28px}
.zenx-pro-admin h1{color:var(--zenx-primary,#1b3a5c);font-weight:700;margin-top:0}
body.zenx-admin-skin.zenx-dark .zenx-pro-admin h1{color:#fff}
.zenx-pro-admin .card{background:#fff;border:1px solid #e1e8f0;border-radius:10px;padding:16px 18px;margin:14px 0;box-shadow:0 1px 4px rgba(0,0,0,.06)}
body.zenx-admin-skin.zenx-dark .zenx-pro-admin .card{background:#1e242e;border-color:#333c48;color:#dde3ea}
.zenx-pro-admin .card h3{margin-top:0}
.zenx-pro-admin .stats{display:flex;flex-wrap:wrap;gap:10px;margin:12px 0 2px}
.zenx-pro-admin .stat{border:1px solid #e1e8f0;border-radius:8px;padding:8px 14px;font-size:13px}
body.zenx-admin-skin.zenx-dark .zenx-pro-admin .stat{border-color:#333c48;background:#232b36}
.zenx-pro-admin .stat strong{font-size:18px;display:block;line-height:1.2}
.zenx-pro-admin label{display:block;margin:10px 0 4px;font-weight:600}
.zenx-pro-admin label.check{margin:12px 0 2px}
.zenx-pro-admin .hint{font-size:12px;opacity:.75;margin:2px 0 0 22px}
.zenx-pro-admin .form-control{width:100%;max-width:340px}
body.zenx-admin-skin.zenx-dark .zenx-pro-admin .form-control{background:#232b36;color:#dde3ea;border-color:#3a4452}
.zenx-pro-admin .table>tbody>tr>td{vertical-align:middle;padding:8px 12px}
.zenx-pro-admin .actions{white-space:nowrap;text-align:right}
.zenx-pro-admin .actions form{display:inline-block;margin-left:4px}
.zenx-pro-admin .btn{min-height:32px;padding:5px 10px}
.zenx-pro-admin .empty{padding:14px 4px;opacity:.8}
.zenx-pro-admin .badge-active{background:#e6f6ee;color:#178a50;border:1px solid #a9dfc2;border-radius:999px;padding:2px 8px;font-size:11px;font-weight:800}
.zenx-pro-admin .planrow{display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:10px;align-items:end}
.zxmg-help{border:1px solid #dbe3ec;border-radius:12px;background:#fff;color:#1c2733;padding:12px 16px;margin:14px 0}
.zxmg-help>summary{cursor:pointer;font-weight:700;font-size:16px;list-style:none}
.zxmg-help>summary::-webkit-details-marker{display:none}
.zxmg-help>summary:before{content:"\25B8 ";color:#2b6cb0}
.zxmg-help[open]>summary:before{content:"\25BE "}
.zxmg-help div{margin-top:8px}
.zxmg-badge{display:inline-block;padding:3px 10px;border-radius:999px;background:#e8eef5;color:#1b3a5c;font-size:12px;font-weight:700;white-space:nowrap}
.zxmg-badge.good{background:#dff2e2;color:#14532d}
.zxmg-badge.warn{background:#fdf0d3;color:#713f12}
.zxmg-badge.bad{background:#fbe0e0;color:#7f1d1d}
.zxmg-badge.muted{background:#e5e7eb;color:#374151}
.zxmg-savebar{position:sticky;bottom:0;z-index:25;display:flex;gap:14px;align-items:center;flex-wrap:wrap;background:#fff;border:1px solid #dbe3ec;border-radius:12px;padding:13px 16px;margin-top:16px;box-shadow:0 -2px 10px rgba(0,0,0,.08);color:#1c2733}
.zxmg-unsaved{display:none;font-weight:700;color:#92400e;background:#fef3c7;border-radius:999px;padding:5px 13px}
.zxmg-unsaved.on{display:inline-block}
body.zenx-admin-skin.zenx-dark .zxmg-help{background:#1e242e;border-color:#39434f;color:#e2e8f0}
body.zenx-admin-skin.zenx-dark .zxmg-badge{background:#31435a;color:#d6e7f8}
body.zenx-admin-skin.zenx-dark .zxmg-badge.good{background:#1d4028;color:#b7e4c7}
body.zenx-admin-skin.zenx-dark .zxmg-badge.warn{background:#4a3a17;color:#f5dfae}
body.zenx-admin-skin.zenx-dark .zxmg-badge.bad{background:#4a2222;color:#f3c2c2}
body.zenx-admin-skin.zenx-dark .zxmg-badge.muted{background:#374151;color:#e5e7eb}
body.zenx-admin-skin.zenx-dark .zxmg-savebar{background:#232b36;border-color:#39434f;color:#e2e8f0}
body.zenx-admin-skin.zenx-dark .zxmg-unsaved{color:#fde68a;background:#4a3a17}
</style>
</head>
<body>
<?php require DIR_WS_INCLUDES . 'header.php'; ?>
<div class="container-fluid zenx-pro-admin">
<h1>zenX Forum Pro</h1>
<p>Paid installer upgrades for The Floorum — featured listings, lead alerts,
verified badges. Basic Floorum profiles stay free. Storefront page:
<code>index.php?main_page=forum_pro</code> (linked as “Go Pro” in the Floorum nav).</p>
<details class="zxmg-help"><summary>How It Works</summary><div>
<p>Pro adds what installers pay for: Featured Listing (pinned above basic listings), Lead Alerts (message + email when a new open job matches their trades and radius), Verified Badge, or the Pro Bundle. Basic Floorum stays free.</p>
<p>Edit plan title/price/days/perks below, then <strong>Create/link plan products for checkout</strong> so installers buy through ordinary store checkout. Paid orders containing a plan product activate automatically; buying again extends expiry. Manual activation below grants/extends any plan for comp, cash or phone sales. Featured/verified flags sync from active subscriptions.</p>
</div></details>
<?php if (!$floorumOk) { ?>
<div class="card"><h3>zenX Floorum not installed</h3>
<p>Forum Pro is a separate add-on and needs the free <b>zenX Floorum</b>
(ZenxFloorum) plugin installed first. Plans below are seeded and ready;
activation starts working once Floorum profiles exist.</p></div>
<?php } ?>
<div class="stats">
<div class="stat"><strong><?php echo $activeCount; ?></strong> active subscriptions</div>
<div class="stat"><strong><?php echo count($profiles); ?></strong> installer profiles</div>
<div class="stat"><strong><?php echo count($alerts); ?></strong> recent lead alerts</div>
</div>

<div class="card"><h3>Settings</h3>
<form method="post" data-zxmg-dirty action="<?php echo zen_href_link(FILENAME_ZENX_FORUM_PRO); ?>">
<?php echo $tokenField; ?>
<input type="hidden" name="pro_action" value="settings">
<label class="check"><input type="checkbox" name="ZENX_FORUM_PRO_ENABLED" value="1"<?php
    echo ZenxForumProManager::setting('ZENX_FORUM_PRO_ENABLED') === '1' ? ' checked' : ''; ?>>
Forum Pro enabled</label>
<p class="hint">Off stops housekeeping (expiry, order activation, lead alerts) and the Go Pro link.</p>
<label for="pro-statuses">Paid order statuses for auto-activation</label>
<input class="form-control" type="text" id="pro-statuses" name="ZENX_FORUM_PRO_PAID_STATUSES"
 value="<?php echo $e(ZenxForumProManager::setting('ZENX_FORUM_PRO_PAID_STATUSES')); ?>">
<p class="hint">Comma list of orders_status ids. Stock: 2 = Processing, 3 = Delivered.</p>
<label for="pro-radius">Default lead-alert radius (miles)</label>
<input class="form-control" type="number" min="1" id="pro-radius" name="ZENX_FORUM_PRO_DEFAULT_RADIUS"
 value="<?php echo $e(ZenxForumProManager::setting('ZENX_FORUM_PRO_DEFAULT_RADIUS')); ?>">
<label for="pro-cat">Plan products category name</label>
<input class="form-control" type="text" id="pro-cat" name="ZENX_FORUM_PRO_CATEGORY_NAME"
 value="<?php echo $e(ZenxForumProManager::setting('ZENX_FORUM_PRO_CATEGORY_NAME')); ?>">
<div class="zxmg-savebar"><button type="submit" class="btn btn-primary">Save settings</button><span class="zxmg-unsaved">Unsaved changes</span></div>
</form>
<form method="post" action="<?php echo zen_href_link(FILENAME_ZENX_FORUM_PRO); ?>" style="display:inline-block">
<?php echo $tokenField; ?><input type="hidden" name="pro_action" value="sync_products">
<button type="submit" class="btn btn-default">Create/link plan products for checkout</button></form>
<form method="post" action="<?php echo zen_href_link(FILENAME_ZENX_FORUM_PRO); ?>" style="display:inline-block">
<?php echo $tokenField; ?><input type="hidden" name="pro_action" value="housekeeping">
<button type="submit" class="btn btn-default">Run expiry / order activation / lead alerts now</button></form>
</div>

<div class="card"><h3>Plans &amp; pricing</h3>
<?php foreach ($plans as $plan) { ?>
<form method="post" data-zxmg-dirty action="<?php echo zen_href_link(FILENAME_ZENX_FORUM_PRO); ?>"
 style="border-bottom:1px solid #e3ebf4;padding:12px 0">
<?php echo $tokenField; ?>
<input type="hidden" name="pro_action" value="plan_save">
<input type="hidden" name="plan_id" value="<?php echo (int)$plan['plan_id']; ?>">
<div class="planrow">
<div><label>Title (<?php echo $e($plan['plan_code']); ?>)</label>
<input class="form-control" type="text" name="title" value="<?php echo $e($plan['title']); ?>"></div>
<div><label>Price $</label>
<input class="form-control" type="number" step="0.01" min="0" name="price" value="<?php echo $e($plan['price']); ?>"></div>
<div><label>Days</label>
<input class="form-control" type="number" min="1" name="duration_days" value="<?php echo (int)$plan['duration_days']; ?>"></div>
<div><label>Lead radius (mi)</label>
<input class="form-control" type="number" min="0" name="radius_miles" value="<?php echo (int)$plan['radius_miles']; ?>"></div>
<div><label>Product</label><p><?php echo (int)$plan['products_id'] > 0
    ? $e(ZenxForumProManager::productModel($plan['plan_code'])) . ' (#' . (int)$plan['products_id'] . ')'
    : 'not linked yet'; ?></p></div>
</div>
<label>Description</label>
<input class="form-control" style="max-width:100%" type="text" name="description"
 value="<?php echo $e($plan['description']); ?>">
<label class="check"><input type="checkbox" name="featured" value="1"<?php echo (int)$plan['featured'] ? ' checked' : ''; ?>> Featured</label>
<label class="check"><input type="checkbox" name="lead_alerts" value="1"<?php echo (int)$plan['lead_alerts'] ? ' checked' : ''; ?>> Lead alerts</label>
<label class="check"><input type="checkbox" name="verified" value="1"<?php echo (int)$plan['verified'] ? ' checked' : ''; ?>> Verified badge</label>
<label class="check"><input type="checkbox" name="status" value="1"<?php echo (int)$plan['status'] ? ' checked' : ''; ?>> Plan active (shown on Go Pro page)</label>
<div class="zxmg-savebar"><button type="submit" class="btn btn-primary">Save plan</button><span class="zxmg-unsaved">Unsaved changes</span></div>
</form>
<?php } ?>
</div>

<div class="card"><h3>Manual activation (comp / cash / phone)</h3>
<?php if ($profiles === []) { ?><div class="empty">No installer profiles yet.</div><?php } else { ?>
<form method="post" action="<?php echo zen_href_link(FILENAME_ZENX_FORUM_PRO); ?>">
<?php echo $tokenField; ?>
<input type="hidden" name="pro_action" value="grant">
<div class="planrow">
<div><label>Installer</label><select class="form-control" name="profile_id">
<?php foreach ($profiles as $p) { ?>
<option value="<?php echo (int)$p['profile_id']; ?>"><?php echo $e($p['business_name']
    . ' (' . $p['base_town'] . ' ' . $p['base_zip'] . ', ' . $p['status'] . ')'); ?></option>
<?php } ?></select></div>
<div><label>Plan</label><select class="form-control" name="plan_code">
<?php foreach ($plans as $plan) { ?>
<option value="<?php echo $e($plan['plan_code']); ?>"><?php echo $e($plan['title']
    . ' — $' . number_format((float)$plan['price'], 2) . '/' . (int)$plan['duration_days'] . 'd'); ?></option>
<?php } ?></select></div>
<div><label>Days (0 = plan default)</label>
<input class="form-control" type="number" min="0" name="days" value="0"></div>
<div><label>Source</label><select class="form-control" name="source">
<option value="comp">Comp (free)</option><option value="manual">Manual</option>
<option value="cash">Cash in store</option><option value="phone">Phone sale</option>
</select></div>
<div><label>Amount paid $</label>
<input class="form-control" type="number" step="0.01" min="0" name="amount" value="0"></div>
<div><label>Notes</label>
<input class="form-control" type="text" name="notes" value=""></div>
</div>
<p class="hint">Granting a plan the installer already has extends their expiry.
Featured/verified flags sync automatically.</p>
<p style="margin-top:12px"><button type="submit" class="btn btn-primary">Activate / extend Pro</button></p>
</form>
<?php } ?>
</div>

<div class="card"><h3>Subscriptions</h3>
<?php if ($subs === []) { ?><div class="empty">No subscriptions yet.</div><?php } else { ?>
<table class="table"><thead><tr><th>Installer</th><th>Plan</th><th>Status</th>
<th>Expires</th><th>Source</th><th></th></tr></thead><tbody>
<?php foreach ($subs as $s) { $isActive = $s['status'] === 'active' && strtotime($s['expires_at']) > time(); ?>
<tr><td><b><?php echo $e($s['business_name'] ?: ('Profile #' . (int)$s['profile_id'])); ?></b>
<?php echo $s['notes'] !== '' ? '<br>' . $e($s['notes']) : ''; ?></td>
<td><?php echo $e($s['plan_title'] ?: $s['plan_code']); ?></td>
<td><?php echo $isActive ? '<span class="badge-active">ACTIVE</span>' : $e($s['status']); ?></td>
<td><?php echo $e(date('M j, Y', strtotime($s['expires_at']))); ?></td>
<td><?php echo $e($s['source']); ?><?php echo !empty($s['orders_id']) ? ' #' . (int)$s['orders_id'] : ''; ?>
<br>$<?php echo number_format((float)$s['amount_paid'], 2); ?></td>
<td class="actions">
<?php if ($s['status'] === 'active') { ?>
<form method="post" action="<?php echo zen_href_link(FILENAME_ZENX_FORUM_PRO); ?>"><?php echo $tokenField; ?>
<input type="hidden" name="pro_action" value="sub_status">
<input type="hidden" name="id" value="<?php echo (int)$s['subscription_id']; ?>">
<input type="hidden" name="status" value="cancelled">
<button class="btn btn-default">Cancel</button></form>
<?php } else { ?>
<form method="post" action="<?php echo zen_href_link(FILENAME_ZENX_FORUM_PRO); ?>"><?php echo $tokenField; ?>
<input type="hidden" name="pro_action" value="sub_status">
<input type="hidden" name="id" value="<?php echo (int)$s['subscription_id']; ?>">
<input type="hidden" name="status" value="active">
<button class="btn btn-default">Reactivate</button></form>
<?php } ?>
</td></tr>
<?php } ?>
</tbody></table>
<?php } ?>
</div>

<div class="card"><h3>Recent lead alerts</h3>
<?php if ($alerts === []) { ?><div class="empty">No lead alerts sent yet. Alerts fire when a new open job matches a Pro installer's trades and radius.</div><?php } else { ?>
<table class="table"><thead><tr><th>When</th><th>Installer</th><th>Job</th></tr></thead><tbody>
<?php foreach ($alerts as $a) { ?>
<tr><td><?php echo $e(date('M j, Y g:i A', strtotime($a['date_added']))); ?></td>
<td><?php echo $e($a['business_name'] ?: ('Profile #' . (int)$a['profile_id'])); ?></td>
<td><?php echo $e(($a['job_title'] ?: ('Job #' . (int)$a['job_id'])) . ($a['town'] ? ' (' . $a['town'] . ')' : '')); ?></td></tr>
<?php } ?>
</tbody></table>
<?php } ?>
</div>
</div>
<script>
(function(){var dirty=false;
document.querySelectorAll('form[data-zxmg-dirty]').forEach(function(f){
  function mark(){dirty=true;var u=f.querySelector('.zxmg-unsaved');if(u)u.classList.add('on');}
  f.addEventListener('input',mark);f.addEventListener('change',mark);
  f.addEventListener('submit',function(){dirty=false;});
});
window.addEventListener('beforeunload',function(e){if(dirty){e.preventDefault();e.returnValue='';}});
})();
</script>
<?php require DIR_WS_INCLUDES . 'footer.php'; ?>
</body>
</html>
