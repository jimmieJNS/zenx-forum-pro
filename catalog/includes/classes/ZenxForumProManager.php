<?php
if (!defined('IS_ADMIN_FLAG') && PHP_SAPI !== 'cli') { die('Illegal Access'); }
/**
 * zenX Forum Pro manager: paid installer upgrades for zenX Floorum.
 *
 * Separate module from the free zenX Floorum. Plans grant featured
 * listing, lead alerts (new matching job posts by private message +
 * email), and/or a verified badge for a set number of days.
 *
 * Activation paths:
 *  - Checkout: each plan can be linked to a normal Zen Cart product
 *    (Admin > Tools > zenX Forum Pro > Create/link plan products).
 *    Paid orders containing a plan product are reconciled into
 *    subscriptions automatically (scan runs on Floorum/Pro page loads
 *    and in the Pro admin; no core edits, no fragile notifiers).
 *  - Manual: admin grants/extends/cancels any plan for any profile
 *    (comp, cash/check in store, phone sale) with notes.
 *
 * Featured/verified flags on the Floorum profile are synced from
 * active subscriptions. A profile with no Pro history keeps whatever
 * manual flags the store set in zenX Floorum moderation.
 *
 * Requires zenX Floorum (ZenxFloorum). Without it this module stays
 * inert and the admin page explains what is missing. No external
 * services; email uses the store's own mail settings.
 */
class ZenxForumProManager
{
    public static function table(string $name): string
    {
        return DB_PREFIX . 'zenx_forum_pro_' . $name;
    }

    public static function floorumTable(string $name): string
    {
        return DB_PREFIX . 'zenx_floorum_' . $name;
    }

    public static function defaults(): array
    {
        return [
            'ZENX_FORUM_PRO_ENABLED' => '1',
            // Orders in these statuses count as paid for auto-activation
            // (stock: 2 = Processing, 3 = Delivered).
            'ZENX_FORUM_PRO_PAID_STATUSES' => '2,3',
            'ZENX_FORUM_PRO_DEFAULT_RADIUS' => '50',
            'ZENX_FORUM_PRO_CATEGORY_NAME' => 'Floorum Pro',
        ];
    }

    public static function setting(string $key): string
    {
        if (defined($key)) {
            return (string)constant($key);
        }
        $defaults = self::defaults();
        return $defaults[$key] ?? '';
    }

    public static function enabled(): bool
    {
        return self::setting('ZENX_FORUM_PRO_ENABLED') === '1';
    }

    public static function floorumInstalled(): bool
    {
        global $db;
        $row = $db->Execute("SHOW TABLES LIKE '" . self::floorumTable('profiles') . "'");
        return !$row->EOF;
    }

    /** Default plans seeded once; prices/durations are admin-editable. */
    public static function defaultPlans(): array
    {
        // code, title, description, price, days, featured, leads, verified, radius, sort
        return [
            ['featured', 'Featured Listing',
             'Your profile is pinned above basic listings in Find an Installer and marked Featured.',
             29.00, 30, 1, 0, 0, 0, 10],
            ['lead_alerts', 'Lead Alerts',
             'Get a private message and email the moment a matching job is posted near you.',
             19.00, 30, 0, 1, 0, 50, 20],
            ['verified', 'Verified Badge',
             'Store-verified badge on your profile after we check license/insurance details.',
             49.00, 365, 0, 0, 1, 0, 30],
            ['pro_bundle', 'Pro Bundle — Featured + Lead Alerts + Verified',
             'Everything: featured placement, lead alerts for new jobs near you, and the verified badge.',
             59.00, 30, 1, 1, 1, 50, 40],
        ];
    }

    public static function productModel(string $planCode): string
    {
        return 'ZENX-PRO-' . strtoupper(str_replace('_', '-', $planCode));
    }

    public static function ensureSchema(): void
    {
        global $db;
        $plans = self::table('plans');
        $subs = self::table('subscriptions');
        $alerts = self::table('lead_alerts');
        $db->Execute("CREATE TABLE IF NOT EXISTS $plans (
            plan_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            plan_code VARCHAR(32) NOT NULL DEFAULT '',
            title VARCHAR(128) NOT NULL DEFAULT '',
            description TEXT,
            price DECIMAL(10,2) NOT NULL DEFAULT 0,
            duration_days SMALLINT UNSIGNED NOT NULL DEFAULT 30,
            featured TINYINT(1) NOT NULL DEFAULT 0,
            lead_alerts TINYINT(1) NOT NULL DEFAULT 0,
            verified TINYINT(1) NOT NULL DEFAULT 0,
            radius_miles SMALLINT UNSIGNED NOT NULL DEFAULT 0,
            products_id INT UNSIGNED NOT NULL DEFAULT 0,
            sort_order SMALLINT NOT NULL DEFAULT 0,
            status TINYINT(1) NOT NULL DEFAULT 1,
            PRIMARY KEY (plan_id),
            UNIQUE KEY plan_code (plan_code)
        ) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4");
        $db->Execute("CREATE TABLE IF NOT EXISTS $subs (
            subscription_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            profile_id INT UNSIGNED NOT NULL DEFAULT 0,
            customers_id INT UNSIGNED NOT NULL DEFAULT 0,
            plan_code VARCHAR(32) NOT NULL DEFAULT '',
            starts_at DATETIME NOT NULL,
            expires_at DATETIME NOT NULL,
            status VARCHAR(16) NOT NULL DEFAULT 'active',
            source VARCHAR(16) NOT NULL DEFAULT 'manual',
            orders_id INT UNSIGNED NULL DEFAULT NULL,
            amount_paid DECIMAL(10,2) NOT NULL DEFAULT 0,
            notes VARCHAR(255) NOT NULL DEFAULT '',
            date_added DATETIME NOT NULL,
            last_modified DATETIME NOT NULL,
            PRIMARY KEY (subscription_id),
            UNIQUE KEY order_plan (orders_id, plan_code, profile_id),
            KEY profile_status (profile_id, status, expires_at),
            KEY status_expires (status, expires_at)
        ) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4");
        $db->Execute("CREATE TABLE IF NOT EXISTS $alerts (
            alert_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            job_id INT UNSIGNED NOT NULL DEFAULT 0,
            profile_id INT UNSIGNED NOT NULL DEFAULT 0,
            subscription_id INT UNSIGNED NOT NULL DEFAULT 0,
            channel VARCHAR(32) NOT NULL DEFAULT 'message+email',
            date_added DATETIME NOT NULL,
            PRIMARY KEY (alert_id),
            UNIQUE KEY job_profile (job_id, profile_id)
        ) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4");
        $count = $db->Execute("SELECT COUNT(*) AS c FROM $plans");
        if ((int)$count->fields['c'] === 0) {
            foreach (self::defaultPlans() as $p) {
                $db->Execute("INSERT INTO $plans (plan_code, title, description, price, duration_days,"
                    . " featured, lead_alerts, verified, radius_miles, sort_order, status) VALUES ('"
                    . zen_db_input($p[0]) . "', '" . zen_db_input($p[1]) . "', '"
                    . zen_db_input($p[2]) . "', " . (float)$p[3] . ", " . (int)$p[4] . ", "
                    . (int)$p[5] . ", " . (int)$p[6] . ", " . (int)$p[7] . ", " . (int)$p[8]
                    . ", " . (int)$p[9] . ", 1)");
            }
        }
    }

    public static function plans(bool $activeOnly = true): array
    {
        global $db;
        $rows = $db->Execute("SELECT * FROM " . self::table('plans')
            . ($activeOnly ? " WHERE status = 1" : '')
            . " ORDER BY sort_order, plan_id");
        $plans = [];
        while (!$rows->EOF) {
            $plans[] = $rows->fields;
            $rows->MoveNext();
        }
        return $plans;
    }

    public static function plan(string $code): ?array
    {
        global $db;
        $row = $db->Execute("SELECT * FROM " . self::table('plans')
            . " WHERE plan_code = '" . zen_db_input($code) . "' LIMIT 1");
        return $row->EOF ? null : $row->fields;
    }

    /** Active benefits for a profile: featured/verified/leads + expiry. */
    public static function benefits(int $profileId): array
    {
        global $db;
        $out = ['featured' => false, 'verified' => false, 'lead_alerts' => false,
                'radius_miles' => 0, 'expires_at' => null, 'plans' => []];
        if ($profileId <= 0) {
            return $out;
        }
        $rows = $db->Execute("SELECT s.*, p.featured, p.lead_alerts, p.verified, p.radius_miles, p.title"
            . " FROM " . self::table('subscriptions') . " s"
            . " INNER JOIN " . self::table('plans') . " p ON p.plan_code = s.plan_code"
            . " WHERE s.profile_id = $profileId AND s.status = 'active' AND s.expires_at > NOW()");
        while (!$rows->EOF) {
            $r = $rows->fields;
            $out['featured'] = $out['featured'] || (int)$r['featured'] === 1;
            $out['verified'] = $out['verified'] || (int)$r['verified'] === 1;
            if ((int)$r['lead_alerts'] === 1) {
                $out['lead_alerts'] = true;
                $out['radius_miles'] = max($out['radius_miles'], (int)$r['radius_miles']);
            }
            if ($out['expires_at'] === null || $r['expires_at'] > $out['expires_at']) {
                $out['expires_at'] = $r['expires_at'];
            }
            $out['plans'][] = $r;
            $rows->MoveNext();
        }
        return $out;
    }

    /**
     * Sync Floorum featured/verified flags from active Pro subs.
     * Profiles with no Pro history keep their manual flags untouched.
     */
    public static function syncProfileFlags(int $profileId): void
    {
        global $db;
        if ($profileId <= 0 || !self::floorumInstalled()) {
            return;
        }
        $history = $db->Execute("SELECT COUNT(*) AS c FROM " . self::table('subscriptions')
            . " WHERE profile_id = $profileId");
        if ((int)$history->fields['c'] === 0) {
            return;
        }
        $b = self::benefits($profileId);
        $db->Execute("UPDATE " . self::floorumTable('profiles')
            . " SET featured = " . ($b['featured'] ? 1 : 0)
            . ", verified = " . ($b['verified'] ? 1 : 0)
            . ", last_modified = NOW() WHERE profile_id = $profileId");
    }

    /** Grant (or extend) a plan. Returns subscription_id or 0. */
    public static function grant(int $profileId, string $planCode, int $days = 0,
        string $source = 'manual', int $ordersId = 0, float $amount = 0.0,
        string $notes = ''): int
    {
        global $db;
        $plan = self::plan($planCode);
        if (!$plan || $profileId <= 0 || !self::floorumInstalled()) {
            return 0;
        }
        if ($days <= 0) {
            $days = (int)$plan['duration_days'];
        }
        $profile = $db->Execute("SELECT customers_id, business_name, email FROM "
            . self::floorumTable('profiles') . " WHERE profile_id = $profileId LIMIT 1");
        if ($profile->EOF) {
            return 0;
        }
        $customersId = (int)$profile->fields['customers_id'];
        // Extend from current expiry when the same plan is still active.
        $existing = $db->Execute("SELECT subscription_id, expires_at FROM " . self::table('subscriptions')
            . " WHERE profile_id = $profileId AND plan_code = '" . zen_db_input($planCode) . "'"
            . " AND status = 'active' AND expires_at > NOW() ORDER BY expires_at DESC LIMIT 1");
        if (!$existing->EOF && $ordersId === 0) {
            $subId = (int)$existing->fields['subscription_id'];
            $db->Execute("UPDATE " . self::table('subscriptions')
                . " SET expires_at = DATE_ADD(expires_at, INTERVAL $days DAY),"
                . " source = '" . zen_db_input($source) . "',"
                . " amount_paid = amount_paid + " . $amount . ","
                . " notes = '" . zen_db_input($notes) . "', last_modified = NOW()"
                . " WHERE subscription_id = $subId");
        } else {
            $db->Execute("INSERT INTO " . self::table('subscriptions')
                . " (profile_id, customers_id, plan_code, starts_at, expires_at, status, source,"
                . " orders_id, amount_paid, notes, date_added, last_modified) VALUES ("
                . "$profileId, $customersId, '" . zen_db_input($planCode) . "', NOW(),"
                . " DATE_ADD(NOW(), INTERVAL $days DAY), 'active', '" . zen_db_input($source) . "',"
                . " " . ($ordersId > 0 ? $ordersId : 'NULL') . ", $amount, '" . zen_db_input($notes) . "', NOW(), NOW())"
                . " ON DUPLICATE KEY UPDATE status = 'active', last_modified = NOW()");
            $subId = (int)$db->Insert_ID();
            if ($subId === 0) {
                $row = $db->Execute("SELECT subscription_id FROM " . self::table('subscriptions')
                    . " WHERE orders_id = $ordersId AND plan_code = '" . zen_db_input($planCode) . "'"
                    . " AND profile_id = $profileId LIMIT 1");
                $subId = $row->EOF ? 0 : (int)$row->fields['subscription_id'];
            }
        }
        self::syncProfileFlags($profileId);
        return $subId;
    }

    public static function setSubscriptionStatus(int $subId, string $status): void
    {
        global $db;
        if (!in_array($status, ['active', 'expired', 'cancelled'], true)) {
            return;
        }
        $row = $db->Execute("SELECT profile_id FROM " . self::table('subscriptions')
            . " WHERE subscription_id = $subId LIMIT 1");
        if ($row->EOF) {
            return;
        }
        $db->Execute("UPDATE " . self::table('subscriptions')
            . " SET status = '$status', last_modified = NOW() WHERE subscription_id = $subId");
        self::syncProfileFlags((int)$row->fields['profile_id']);
    }

    /** Expire due subscriptions and resync flags. Returns count expired. */
    public static function expireDue(): int
    {
        global $db;
        $rows = $db->Execute("SELECT subscription_id, profile_id FROM " . self::table('subscriptions')
            . " WHERE status = 'active' AND expires_at <= NOW()");
        $profiles = [];
        $count = 0;
        while (!$rows->EOF) {
            $profiles[(int)$rows->fields['profile_id']] = true;
            $count++;
            $rows->MoveNext();
        }
        if ($count > 0) {
            $db->Execute("UPDATE " . self::table('subscriptions')
                . " SET status = 'expired', last_modified = NOW()"
                . " WHERE status = 'active' AND expires_at <= NOW()");
            foreach (array_keys($profiles) as $profileId) {
                self::syncProfileFlags($profileId);
            }
        }
        return $count;
    }

    /**
     * Reconcile paid orders containing plan products into subscriptions.
     * Buyer must have a Floorum installer profile; orders from customers
     * without one are left for manual activation in the Pro admin.
     */
    public static function reconcileOrders(): int
    {
        global $db;
        if (!self::floorumInstalled()) {
            return 0;
        }
        $statuses = array_filter(array_map('intval',
            explode(',', self::setting('ZENX_FORUM_PRO_PAID_STATUSES'))));
        if ($statuses === []) {
            $statuses = [2, 3];
        }
        $plans = [];
        foreach (self::plans(false) as $plan) {
            if ((int)$plan['products_id'] > 0) {
                $plans[(int)$plan['products_id']] = $plan;
            }
        }
        if ($plans === []) {
            return 0;
        }
        $rows = $db->Execute("SELECT o.orders_id, o.customers_id, op.products_id,"
            . " op.products_quantity, op.final_price FROM " . DB_PREFIX . "orders o"
            . " INNER JOIN " . DB_PREFIX . "orders_products op ON op.orders_id = o.orders_id"
            . " WHERE o.orders_status IN (" . implode(',', $statuses) . ")"
            . " AND op.products_id IN (" . implode(',', array_keys($plans)) . ")"
            . " ORDER BY o.orders_id DESC LIMIT 200");
        $granted = 0;
        while (!$rows->EOF) {
            $r = $rows->fields;
            $plan = $plans[(int)$r['products_id']];
            $profile = $db->Execute("SELECT profile_id FROM " . self::floorumTable('profiles')
                . " WHERE customers_id = " . (int)$r['customers_id'] . " LIMIT 1");
            if (!$profile->EOF) {
                $profileId = (int)$profile->fields['profile_id'];
                $already = $db->Execute("SELECT subscription_id FROM " . self::table('subscriptions')
                    . " WHERE orders_id = " . (int)$r['orders_id']
                    . " AND plan_code = '" . zen_db_input($plan['plan_code']) . "'"
                    . " AND profile_id = $profileId LIMIT 1");
                if ($already->EOF) {
                    $qty = max(1, (int)$r['products_quantity']);
                    if (self::grant($profileId, $plan['plan_code'],
                        (int)$plan['duration_days'] * $qty, 'order',
                        (int)$r['orders_id'], (float)$r['final_price'] * $qty,
                        'Auto-activated from order #' . (int)$r['orders_id']) > 0) {
                        $granted++;
                    }
                }
            }
            $rows->MoveNext();
        }
        return $granted;
    }

    /**
     * Send lead alerts for open jobs to Pro installers whose plan
     * includes lead alerts, whose trades match, and who are within
     * radius of the job ZIP. One alert per job/profile, ever.
     */
    public static function dispatchLeadAlerts(): int
    {
        global $db;
        if (!self::floorumInstalled()
            || !class_exists('ZenxFloorumManager')) {
            return 0;
        }
        $jobs = $db->Execute("SELECT * FROM " . self::floorumTable('jobs')
            . " WHERE status = 'open' ORDER BY date_added DESC LIMIT 50");
        $sent = 0;
        while (!$jobs->EOF) {
            $job = $jobs->fields;
            $subs = $db->Execute("SELECT s.subscription_id, s.profile_id, p.radius_miles,"
                . " pr.business_name, pr.base_zip, pr.trades, pr.email, pr.customers_id"
                . " FROM " . self::table('subscriptions') . " s"
                . " INNER JOIN " . self::table('plans') . " p ON p.plan_code = s.plan_code AND p.lead_alerts = 1"
                . " INNER JOIN " . self::floorumTable('profiles') . " pr"
                . "   ON pr.profile_id = s.profile_id AND pr.status = 'approved'"
                . " WHERE s.status = 'active' AND s.expires_at > NOW()");
            while (!$subs->EOF) {
                $sub = $subs->fields;
                $profileId = (int)$sub['profile_id'];
                if ((int)$sub['customers_id'] === (int)$job['customers_id']) {
                    $subs->MoveNext();
                    continue; // never alert installers about their own job
                }
                $already = $db->Execute("SELECT alert_id FROM " . self::table('lead_alerts')
                    . " WHERE job_id = " . (int)$job['job_id'] . " AND profile_id = $profileId LIMIT 1");
                if (!$already->EOF) {
                    $subs->MoveNext();
                    continue;
                }
                // Trade match (loose): job flooring type inside profile trades.
                $jobType = strtolower(trim((string)$job['flooring_type']));
                if ($jobType !== '' && stripos((string)$sub['trades'], $jobType) === false
                    && stripos($jobType, 'vinyl') === false) {
                    $subs->MoveNext();
                    continue;
                }
                $radius = (int)$sub['radius_miles'] > 0 ? (int)$sub['radius_miles']
                    : (int)self::setting('ZENX_FORUM_PRO_DEFAULT_RADIUS');
                $miles = ZenxFloorumManager::milesBetween((string)$job['zip'], (string)$sub['base_zip']);
                $near = $miles !== null
                    ? $miles <= $radius
                    : ZenxFloorumManager::zipRank((string)$job['zip'], (string)$sub['base_zip']) <= 1;
                if (!$near) {
                    $subs->MoveNext();
                    continue;
                }
                $subject = 'Floorum lead: ' . $job['title'] . ' (' . $job['town'] . ')';
                $body = "A new job matching your Floorum Pro lead alerts was posted:\n\n"
                    . $job['title'] . "\n"
                    . $job['town'] . ' ' . $job['zip']
                    . ($miles !== null ? " — about $miles miles from you" : '') . "\n"
                    . ($job['flooring_type'] !== '' ? 'Flooring: ' . $job['flooring_type'] . "\n" : '')
                    . ((int)$job['sqft'] > 0 ? 'Size: ' . (int)$job['sqft'] . " sq ft\n" : '')
                    . ($job['timing'] !== '' ? 'Timing: ' . $job['timing'] . "\n" : '')
                    . "\n" . $job['description']
                    . "\n\nReply from the job page after logging in to the store.";
                $db->Execute("INSERT INTO " . self::floorumTable('messages')
                    . " (from_customers_id, from_name, to_customers_id, to_profile_id, job_id, subject, body, date_added)"
                    . " VALUES (0, 'Floorum Pro Lead Alerts', " . (int)$sub['customers_id']
                    . ", $profileId, " . (int)$job['job_id'] . ", '" . zen_db_input($subject)
                    . "', '" . zen_db_input($body) . "', NOW())");
                $toEmail = (string)$sub['email'];
                if ($toEmail === '' && (int)$sub['customers_id'] > 0) {
                    $cust = $db->Execute("SELECT customers_email_address FROM " . TABLE_CUSTOMERS
                        . " WHERE customers_id = " . (int)$sub['customers_id'] . " LIMIT 1");
                    $toEmail = $cust->EOF ? '' : (string)$cust->fields['customers_email_address'];
                }
                ZenxFloorumManager::notify((string)$sub['business_name'], $toEmail, $subject, $body);
                $db->Execute("INSERT IGNORE INTO " . self::table('lead_alerts')
                    . " (job_id, profile_id, subscription_id, channel, date_added) VALUES ("
                    . (int)$job['job_id'] . ", $profileId, " . (int)$sub['subscription_id']
                    . ", 'message+email', NOW())");
                $sent++;
                $subs->MoveNext();
            }
            $jobs->MoveNext();
        }
        return $sent;
    }

    /** Housekeeping run on Floorum/Pro page loads and in Pro admin. */
    public static function housekeeping(): void
    {
        if (!self::enabled()) {
            return;
        }
        self::ensureSchema();
        self::expireDue();
        self::reconcileOrders();
        self::dispatchLeadAlerts();
    }

    /**
     * Create (or relink/refresh) a Zen Cart product for each plan so
     * installers can buy Pro through normal checkout. Products are
     * virtual (no shipping), model ZENX-PRO-<CODE>. Returns messages.
     */
    public static function syncPlanProducts(): array
    {
        global $db;
        $messages = [];
        $catName = trim(self::setting('ZENX_FORUM_PRO_CATEGORY_NAME')) ?: 'Floorum Pro';
        $cat = $db->Execute("SELECT c.categories_id FROM " . DB_PREFIX . "categories c"
            . " INNER JOIN " . DB_PREFIX . "categories_description cd"
            . "   ON cd.categories_id = c.categories_id AND cd.language_id = 1"
            . " WHERE cd.categories_name = '" . zen_db_input($catName) . "' LIMIT 1");
        if ($cat->EOF) {
            // categories_status = 0 keeps the plan category out of the
            // store header/catalog navigation; plan products stay active
            // and buyable from the Go Pro page inside the Floorum.
            $db->Execute("INSERT INTO " . DB_PREFIX . "categories"
                . " (categories_image, parent_id, sort_order, date_added, categories_status)"
                . " VALUES ('', 0, 999, NOW(), 0)");
            $catId = (int)$db->Insert_ID();
            $db->Execute("INSERT INTO " . DB_PREFIX . "categories_description"
                . " (categories_id, language_id, categories_name, categories_description)"
                . " VALUES ($catId, 1, '" . zen_db_input($catName) . "', '"
                . zen_db_input('Paid installer upgrades for The Floorum: featured listings, lead alerts, and verified badges.') . "')");
            $messages[] = "Created category \"$catName\" (#$catId).";
        } else {
            $catId = (int)$cat->fields['categories_id'];
            // Keep the plan category hidden from store navigation on
            // every sync, even if it was created visible by an older build.
            $db->Execute("UPDATE " . DB_PREFIX . "categories"
                . " SET categories_status = 0 WHERE categories_id = $catId");
        }
        foreach (self::plans(false) as $plan) {
            $model = self::productModel($plan['plan_code']);
            $existing = $db->Execute("SELECT products_id FROM " . DB_PREFIX . "products"
                . " WHERE products_model = '" . zen_db_input($model) . "' LIMIT 1");
            $name = 'Floorum Pro: ' . $plan['title'] . ' (' . (int)$plan['duration_days'] . ' days)';
            if ($existing->EOF) {
                $db->Execute("INSERT INTO " . DB_PREFIX . "products"
                    . " (products_quantity, products_model, products_image, products_price,"
                    . " products_date_added, products_last_modified, products_date_available,"
                    . " products_weight, products_status, products_tax_class_id, manufacturers_id,"
                    . " products_ordered, products_quantity_order_min, products_quantity_order_units,"
                    . " products_priced_by_attribute, product_is_free, product_is_call, products_virtual,"
                    . " products_qty_box_status, products_quantity_order_max, products_sort_order,"
                    . " products_discount_type, products_discount_type_from, master_categories_id)"
                    . " VALUES (9999, '" . zen_db_input($model) . "', '', " . (float)$plan['price']
                    . ", NOW(), NOW(), NULL, 0, 1, 0, 0, 0, 1, 1, 0, 0, 0, 1, 0, 0,"
                    . " " . (int)$plan['sort_order'] . ", 0, 0, $catId)");
                $pid = (int)$db->Insert_ID();
                $db->Execute("INSERT INTO " . DB_PREFIX . "products_description"
                    . " (products_id, language_id, products_name, products_description, products_url, products_viewed)"
                    . " VALUES ($pid, 1, '" . zen_db_input($name) . "', '"
                    . zen_db_input($plan['description'] . ' Activates automatically on your Floorum installer profile after checkout (paid order). Basic Floorum profiles stay free.') . "', '', 0)");
                $db->Execute("INSERT IGNORE INTO " . DB_PREFIX . "products_to_categories"
                    . " (products_id, categories_id) VALUES ($pid, $catId)");
                $messages[] = "Created product $model (#$pid) at $" . number_format((float)$plan['price'], 2) . '.';
            } else {
                $pid = (int)$existing->fields['products_id'];
                $db->Execute("UPDATE " . DB_PREFIX . "products SET products_price = " . (float)$plan['price']
                    . ", products_status = 1, products_virtual = 1, products_quantity = 9999,"
                    . " products_last_modified = NOW() WHERE products_id = $pid");
                $db->Execute("UPDATE " . DB_PREFIX . "products_description SET products_name = '"
                    . zen_db_input($name) . "' WHERE products_id = $pid AND language_id = 1");
                $messages[] = "Updated product $model (#$pid) to $" . number_format((float)$plan['price'], 2) . '.';
            }
            $db->Execute("UPDATE " . self::table('plans') . " SET products_id = $pid"
                . " WHERE plan_id = " . (int)$plan['plan_id']);
        }
        $db->Execute("TRUNCATE TABLE " . DB_PREFIX . "db_cache");
        return $messages;
    }
}

// Legacy class alias for cross-plugin/template references (dual-read).
if (!class_exists('JnsForumProManager', false)) class_alias('ZenxForumProManager', 'JnsForumProManager');
