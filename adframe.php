<?php
/* Shows one "ad code" ad (e.g. from an ad network) on its own page.
   dropline.us loads it in a sandboxed frame, so the code can't reach visitors' logins or the rest of the site. */
require __DIR__ . '/app/bootstrap.php';
ads_table();
$ad = q("SELECT * FROM ads WHERE id = ? AND kind = 'code'", [(int)($_GET['a'] ?? 0)])->fetch();
header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');
header('Content-Type: text/html; charset=utf-8');
$isOwner = ($u = current_user()) && $u['role'] === 'admin';
[$label] = $ad ? ad_status($ad) : ['Missing'];
if (!$ad || ($label !== 'Live' && !$isOwner)) { http_response_code(404); echo '<!doctype html><title>Ad</title>'; exit; }
echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><base target="_blank">'
    . '<style>html,body{margin:0;padding:0;background:transparent;overflow:hidden}</style></head><body>'
    . $ad['code'] . '</body></html>';
