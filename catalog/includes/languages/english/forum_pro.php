<?php
if (!defined('IS_ADMIN_FLAG') && PHP_SAPI !== 'cli') { die('Illegal Access'); }
$define = [
  'NAVBAR_TITLE' => 'Floorum Pro',
  'HEADING_TITLE' => 'Floorum Pro for Installers',
];
return $define;
