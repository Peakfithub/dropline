<?php
/* Ad click: counts the click, then sends the visitor to the ad's link. */
require __DIR__ . '/app/bootstrap.php';
ads_table();
$ad = q('SELECT id, link FROM ads WHERE id = ?', [(int)($_GET['a'] ?? 0)])->fetch();
header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');
if (!$ad || $ad['link'] === '' || !ad_link_ok($ad['link'])) redirect('/');
q('UPDATE ads SET clicks = clicks + 1 WHERE id = ?', [$ad['id']]);
redirect($ad['link']);
