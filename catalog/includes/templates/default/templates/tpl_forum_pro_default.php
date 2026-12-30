<?php
if (!defined('IS_ADMIN_FLAG') && PHP_SAPI !== 'cli') { die('Illegal Access'); }
$forumProCss = glob(DIR_FS_CATALOG
    . 'zc_plugins/ZenxForumPro/*/catalog/includes/templates/default/css/stylesheet_forum_pro.css');
$forumProCssUrl = $forumProCss
    ? str_replace(DIR_FS_CATALOG, DIR_WS_CATALOG, $forumProCss[0]) : '';
$forumProStore = defined('STORE_NAME') && STORE_NAME !== '' ? STORE_NAME : 'the store';
$forumProPhone = defined('STORE_TELEPHONE') ? STORE_TELEPHONE : '';
?>
<?php if ($forumProCssUrl) { ?><link rel="stylesheet" href="<?php echo $forumProE($forumProCssUrl); ?>"><?php } ?>
<div class="centerColumn forumpro">
<div class="fhead">
  <div class="headrow">
    <div class="brand"><div class="logo">F</div><div>
      <h1>Floorum Pro</h1>
      <p>Featured listings, lead alerts, and verified badges for installers — by <?php echo $forumProE($forumProStore); ?></p>
    </div></div>
    <div class="loginbox"><b>Basic Floorum stays free.</b> Pro is optional:
    get seen first, hear about new jobs near you right away, and show a
    store-verified badge.</div>
  </div>
  <nav class="main"><div>
    <a href="<?php echo zen_href_link('floorum', '', 'SSL'); ?>">Forum Home</a>
    <a href="<?php echo zen_href_link('floorum', 'view=installers', 'SSL'); ?>">Find an Installer</a>
    <a href="<?php echo zen_href_link('floorum', 'view=jobs', 'SSL'); ?>">Job Classifieds</a>
    <a href="<?php echo zen_href_link('floorum', 'view=my', 'SSL'); ?>">My Floorum</a>
    <a class="active" href="<?php echo zen_href_link('forum_pro', '', 'SSL'); ?>">Go Pro</a>
  </div></nav>
</div>

<?php if (!$forumProInstalled) { ?>
<div class="card"><p>Floorum Pro needs the free zenX Floorum module installed first.</p></div>
<?php } else { ?>

<?php if ($forumProCustomerId <= 0) { ?>
<div class="launchbar"><b>Installers:</b> <a href="<?php echo zen_href_link(FILENAME_LOGIN, '', 'SSL'); ?>">log in</a>
and join as an installer first (free), then pick a Pro plan below — it activates
on your profile automatically after checkout.</div>
<?php } elseif (!$forumProMyProfile) { ?>
<div class="launchbar"><b>One step first:</b> create your free installer profile,
then come back here to go Pro.
<a href="<?php echo zen_href_link('floorum', 'view=join', 'SSL'); ?>">Join as Installer — free</a></div>
<?php } elseif ($forumProBenefits && $forumProBenefits['plans'] !== []) { ?>
<div class="card prostatus"><h3>Your Pro status — <?php echo $forumProE($forumProMyProfile['business_name']); ?></h3>
<p>
<?php echo $forumProBenefits['featured'] ? '<span class="badge">FEATURED</span> ' : ''; ?>
<?php echo $forumProBenefits['verified'] ? '<span class="badge verified-badge">VERIFIED</span> ' : ''; ?>
<?php echo $forumProBenefits['lead_alerts'] ? '<span class="badge">LEAD ALERTS ON</span> ' : ''; ?>
</p>
<?php foreach ($forumProBenefits['plans'] as $sub) { ?>
<p class="meta"><?php echo $forumProE($sub['title']); ?> — active through
<b><?php echo $forumProE(date('M j, Y', strtotime($sub['expires_at']))); ?></b></p>
<?php } ?>
<p class="meta">Buying again extends your time. Manage your profile in
<a href="<?php echo zen_href_link('floorum', 'view=my', 'SSL'); ?>">My Floorum</a>.</p>
</div>
<?php } ?>

<div class="plans">
<?php foreach ($forumProPlans as $plan) { ?>
<article class="card plan<?php echo $plan['plan_code'] === 'pro_bundle' ? ' bundle' : ''; ?>">
  <?php if ($plan['plan_code'] === 'pro_bundle') { ?><span class="badge">BEST VALUE</span><?php } ?>
  <h3><?php echo $forumProE($plan['title']); ?></h3>
  <p class="price">$<?php echo number_format((float)$plan['price'], 2); ?>
  <span class="meta">/ <?php echo (int)$plan['duration_days']; ?> days</span></p>
  <p><?php echo $forumProE($plan['description']); ?></p>
  <ul class="perks">
    <?php if ((int)$plan['featured']) { ?><li>Featured placement above basic listings</li><?php } ?>
    <?php if ((int)$plan['lead_alerts']) { ?><li>Lead alerts for new matching jobs within <?php echo (int)$plan['radius_miles']; ?> miles</li><?php } ?>
    <?php if ((int)$plan['verified']) { ?><li>Verified badge on your profile</li><?php } ?>
  </ul>
  <?php if ((int)$plan['products_id'] > 0) { ?>
  <a class="btn" href="<?php echo zen_href_link(FILENAME_PRODUCT_INFO,
      'products_id=' . (int)$plan['products_id'], 'SSL'); ?>">Buy <?php echo $forumProE($plan['title']); ?></a>
  <?php } else { ?>
  <p class="meta">Call the store to activate<?php echo $forumProPhone !== '' ? ': ' . $forumProE($forumProPhone) : ''; ?>.</p>
  <?php } ?>
</article>
<?php } ?>
</div>

<div class="card">
<h3>How activation works</h3>
<p>Buy a plan through normal store checkout with the same account as your
installer profile — Pro turns on automatically once the order is paid
(Processing status), usually the next time any Floorum page loads.
Prefer to pay in store or by phone<?php echo $forumProPhone !== '' ? ' (' . $forumProE($forumProPhone) . ')' : ''; ?>?
We can activate it manually. Verified badges are added after we check your
license/insurance details — keep them current on your profile.</p>
</div>

<?php if ($forumProFeatured !== []) { ?>
<div class="card"><h3>Featured installers right now</h3>
<?php foreach ($forumProFeatured as $f) { ?>
<p><a href="<?php echo zen_href_link('floorum', 'view=installer&id=' . (int)$f['profile_id'], 'SSL'); ?>">
<b><?php echo $forumProE($f['business_name']); ?></b></a>
<span class="meta">— <?php echo $forumProE($f['base_town'] . ' ' . $f['base_zip']); ?></span>
<?php echo (int)$f['verified'] ? ' <span class="verified">Verified</span>' : ''; ?></p>
<?php } ?>
</div>
<?php } ?>

<?php } ?>
<div class="notice"><b>Customers:</b> finding an installer and posting a job on
The Floorum is always free. Pro only changes how installers are featured and
notified. Always verify license, insurance, references, written scope, deposit
terms, and warranty before hiring.</div>
</div>
