<?php
/** zenX Forum Pro auto-loader: housekeeping + Floorum nav link at 176. */
if (!defined('IS_ADMIN_FLAG')) {
    die('Illegal Access');
}
$autoLoadConfig[176][] = [
    'autoType' => 'init_script',
    'loadFile' => 'init_zenx_forum_pro.php',
];
