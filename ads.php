<?php
/* Public ad feed for dropline.us pages: /ads.php?p=home_top,home_mid,tips  ->  {"home_top":[...], ...} */
require __DIR__ . '/app/bootstrap.php';
header('Access-Control-Allow-Origin: https://dropline.us');
$want = array_slice(array_unique(array_filter(explode(',', (string)($_GET['p'] ?? '')))), 0, 6);
$out = []; $seen = [];
foreach ($want as $p) {
    if (!isset(AD_PLACEMENTS[$p])) continue;
    $out[$p] = [];
    foreach (live_ads($p) as $ad) { $out[$p][] = ad_public($ad); $seen[] = $ad['id']; }
}
count_impressions($seen);
json_out($out);
