<?php
/* Ads manager: ad spots ("placements") the owner fills from /admin/?a=ads. */
if (!defined('DROPLINE')) exit;

/* Where ads can appear, and which ad types each spot accepts. */
const AD_PLACEMENTS = [
    'home_top' => ['label' => 'Home page: under the domain search', 'kinds' => ['image', 'text', 'code'], 'size' => 'Banner image about 970 × 250 (or 728 × 90)'],
    'home_mid' => ['label' => 'Home page: above Help', 'kinds' => ['image', 'text', 'code'], 'size' => 'Banner image about 970 × 250 (or 728 × 90)'],
    'tips'     => ['label' => 'Pro Tips: inside each guide', 'kinds' => ['image', 'text', 'code'], 'size' => 'Image about 720 × 300'],
    'member'   => ['label' => "Members' free websites (banner above the footer)", 'kinds' => ['image', 'text'], 'size' => 'Banner image about 970 × 250 (or 728 × 90)'],
    'rotator'  => ['label' => 'Rotating Dropline ad (dropline.us/ad/ on other websites)', 'kinds' => ['image', 'text'], 'size' => 'Image about 600 × 500 (shown cropped to the ad box)'],
];
const AD_SHORT = ['image' => 'Image', 'text' => 'Text', 'code' => 'Ad code'];
const AD_KINDS = ['image' => 'Image banner + link', 'text' => 'Text ad (headline, text, button)', 'code' => 'Ad code (e.g. an ad network)'];

function ads_table() {
    static $done = false;
    if ($done) return; $done = true;
    db()->exec("CREATE TABLE IF NOT EXISTS ads (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        name TEXT NOT NULL,
        placement TEXT NOT NULL,
        kind TEXT NOT NULL,
        title TEXT NOT NULL DEFAULT '',
        body TEXT NOT NULL DEFAULT '',
        button TEXT NOT NULL DEFAULT '',
        link TEXT NOT NULL DEFAULT '',
        image TEXT NOT NULL DEFAULT '',
        alt TEXT NOT NULL DEFAULT '',
        code TEXT NOT NULL DEFAULT '',
        height INTEGER NOT NULL DEFAULT 250,
        active INTEGER NOT NULL DEFAULT 1,
        starts_at INTEGER,
        ends_at INTEGER,
        sort INTEGER NOT NULL DEFAULT 0,
        impressions INTEGER NOT NULL DEFAULT 0,
        clicks INTEGER NOT NULL DEFAULT 0,
        created_at INTEGER NOT NULL,
        updated_at INTEGER NOT NULL
    )");
    db()->exec('CREATE INDEX IF NOT EXISTS ads_place ON ads(placement, active)');
}

function ad_status($ad) {
    $t = now();
    if (!$ad['active']) return ['Paused', 'off'];
    if ($ad['starts_at'] && $ad['starts_at'] > $t) return ['Scheduled', 'draft'];
    if ($ad['ends_at'] && $ad['ends_at'] < $t) return ['Ended', 'off'];
    return ['Live', 'on'];
}

/* Ads currently running in one spot, in the owner's order. */
function live_ads($placement) {
    ads_table();
    if (!isset(AD_PLACEMENTS[$placement])) return [];
    $t = now();
    $kinds = AD_PLACEMENTS[$placement]['kinds'];
    $rows = q('SELECT * FROM ads WHERE placement = ? AND active = 1 AND (starts_at IS NULL OR starts_at <= ?) AND (ends_at IS NULL OR ends_at >= ?) ORDER BY sort, id LIMIT 20', [$placement, $t, $t])->fetchAll();
    return array_values(array_filter($rows, function ($r) use ($kinds) { return in_array($r['kind'], $kinds, true); }));
}

function count_impressions($ids) {
    $ids = array_values(array_filter(array_map('intval', $ids)));
    if (!$ids) return;
    try { q('UPDATE ads SET impressions = impressions + 1 WHERE id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')', $ids); } catch (Exception $e) {}
}

/* What the website needs to show an ad. Clicks go through /go.php so they're counted. */
function ad_public($ad) {
    $out = ['id' => (int)$ad['id'], 'kind' => $ad['kind']];
    if ($ad['kind'] === 'code') {
        $out['frame'] = '/adframe.php?a=' . (int)$ad['id'];
        $out['height'] = max(50, min(1200, (int)$ad['height']));
        return $out;
    }
    $out['href'] = $ad['link'] !== '' ? '/go.php?a=' . (int)$ad['id'] : '';
    $out['title'] = $ad['title'];
    $out['body'] = $ad['body'];
    $out['button'] = $ad['button'];
    $out['image'] = $ad['image'];
    $out['alt'] = $ad['alt'] !== '' ? $ad['alt'] : $ad['title'];
    return $out;
}

/* Server-rendered ad for members' websites (they allow no scripts). */
function member_ad_html() {
    $ads = live_ads('member');
    if (!$ads) return '';
    $ad = $ads[array_rand($ads)];
    count_impressions([$ad['id']]);
    $href = $ad['link'] !== '' ? '/go.php?a=' . (int)$ad['id'] : '';
    $isImg = $ad['kind'] === 'image' && $ad['image'] !== '';
    $cls = 'dl-ad-in' . ($isImg ? ' dl-ad-img' : '');
    $open = $href ? '<a class="' . $cls . '" href="' . h($href) . '" target="_blank" rel="sponsored noopener">' : '<div class="' . $cls . '">';
    $close = $href ? '</a>' : '</div>';
    if ($isImg) {
        $inner = '<img src="' . h($ad['image']) . '" alt="' . h($ad['alt'] !== '' ? $ad['alt'] : ($ad['title'] !== '' ? $ad['title'] : 'Advertisement')) . '" loading="lazy">';
    } else {
        $inner = '<span class="dl-ad-tx"><b>' . h($ad['title']) . '</b>' . ($ad['body'] !== '' ? '<span>' . h($ad['body']) . '</span>' : '') . '</span>'
            . ($ad['button'] !== '' ? '<span class="dl-ad-btn">' . h($ad['button']) . '</span>' : '');
    }
    return '<aside class="dl-ad" aria-label="Advertisement"><div class="wrap"><span class="dl-ad-lb">Ad</span>' . $open . $inner . $close . '</div></aside>';
}
function member_ad_css() {
    return '.dl-ad{padding:22px 0;background:var(--band)}.dl-ad .wrap{position:relative}.dl-ad-lb{position:absolute;top:-16px;right:24px;font:600 11px system-ui,sans-serif;color:var(--muted);letter-spacing:.05em;text-transform:uppercase}'
        . '.dl-ad-in{display:flex;align-items:center;justify-content:space-between;gap:16px;flex-wrap:wrap;text-decoration:none;color:var(--ink);background:var(--bg);border:1px solid rgba(0,0,0,.08);border-radius:16px;padding:16px 20px;overflow:hidden}'
        . '.dl-ad-img{padding:0}.dl-ad-img img{display:block;width:100%;height:auto;max-height:280px;object-fit:cover}'
        . '.dl-ad-tx{display:flex;flex-direction:column;gap:2px}.dl-ad-tx b{font-size:18px}.dl-ad-tx span{color:var(--muted)}'
        . '.dl-ad-btn{background:var(--accent);color:#fff;font-weight:700;padding:10px 18px;border-radius:999px;white-space:nowrap}';
}

/* Saves an uploaded ad image into /uploads and returns its address, or an error message. */
function save_ad_image($f) {
    if (!$f || ($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) return ['', ''];
    if (($f['error'] ?? 1) !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'] ?? '')) return ['', 'The image did not upload. Please try again.'];
    if (($f['size'] ?? 0) > MAX_UPLOAD_MB * 1024 * 1024) return ['', 'Images can be up to ' . MAX_UPLOAD_MB . ' MB.'];
    $info = @getimagesize($f['tmp_name']);
    $types = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_GIF => 'gif', IMAGETYPE_WEBP => 'webp'];
    if (!$info || !isset($types[$info[2]])) return ['', 'Please upload a JPG, PNG, WebP or GIF image.'];
    if ($info[0] > 8000 || $info[1] > 8000) return ['', 'That image is too large. Please use one under 8000 pixels wide.'];
    $name = bin2hex(random_bytes(12)) . '.' . $types[$info[2]];
    if (!move_uploaded_file($f['tmp_name'], uploads_dir() . '/' . $name)) return ['', 'Could not save the image on the server.'];
    @chmod(uploads_dir() . '/' . $name, 0644);
    return ['/uploads/' . $name, ''];
}

function ad_link_ok($url) {
    return $url === '' || (bool)preg_match('~^(https?://[^\s<>"]+|/[^\s<>"]*|#[A-Za-z0-9_-]*)$~', $url);
}
function parse_day($s, $endOfDay = false) {
    $s = trim((string)$s);
    if ($s === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $s)) return null;
    $tz = new DateTimeZone('America/Chicago');
    $d = DateTime::createFromFormat('Y-m-d H:i:s', $s . ($endOfDay ? ' 23:59:59' : ' 00:00:00'), $tz);
    return $d ? $d->getTimestamp() : null;
}
function day_value($ts) {
    if (!$ts) return '';
    $d = new DateTime('@' . (int)$ts); $d->setTimezone(new DateTimeZone('America/Chicago'));
    return $d->format('Y-m-d');
}
