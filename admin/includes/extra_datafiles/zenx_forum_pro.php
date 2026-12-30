<?php
if (!defined('IS_ADMIN_FLAG') && PHP_SAPI !== 'cli') { die('Illegal Access'); }
// zenX Forum Pro admin filenames.
if (!defined('FILENAME_ZENX_FORUM_PRO')) define('FILENAME_ZENX_FORUM_PRO', 'zenx_forum_pro');
// Legacy alias for cross-plugin/template references (dual-read).
if (!defined('FILENAME_JNS_FORUM_PRO')) define('FILENAME_JNS_FORUM_PRO', 'zenx_forum_pro');
