<?php
return [
    'pluginVersion' => 'v1.0.4',
    'pluginName' => 'zenX Forum Pro',
    'pluginDescription' => 'Paid installer upgrades for zenX Floorum (separate module; basic Floorum stays free): featured listings, lead alerts for new matching jobs, verified badge, editable plans linked to normal Zen Cart products for checkout with automatic activation on paid orders, plus manual/comp activation in admin.',
    'pluginAuthor' => 'zenX',
    'pluginId' => 0,
    'zcVersions' => ['v200', 'v201', 'v210', 'v221', 'v222', 'v223'],
        'changelog' => 'v1.0.4 2026-12-30: direct-access guards on plugin PHP files (typing a plugin file URL now shows Illegal Access instead of a server error); uninstall configuration-group cleanup. v1.0.3 2026-12-23: compatibility widened to Zen Cart 2.0.0-2.2.3 (manifest zcVersions now v200/v201/v210/v221/v222/v223; installer configuration key writes/deletes now fall back to direct DB writes on 2.0.0; still requires zenX Floorum; executeUpgrade signature made 2.0-compatible; no settings or data changes). v1.0.2 2026-12-21: admin layout cleanup — How It Works help, sticky save bar and unsaved-changes warning on settings and plan forms; v1.0.1 2026-12-17: installer migrates any legacy plugin registration, version history, admin page/profile access and stored set_function references, preserving configuration keys, tables, settings and all merchant data. v1.0.1 Initial release.',
    'github_repo' => '',
    'pluginGroups' => [],
    'removesOldVersions' => true,
];
