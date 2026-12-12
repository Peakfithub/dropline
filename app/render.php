<?php
/* Turns a member's saved content into a full web page (used for live sites and the editor preview). */
if (!defined('DROPLINE')) exit;

function nl2p($text) {
    $out = '';
    foreach (preg_split("/\n{2,}/", trim($text)) as $para) {
        if ($para === '') continue;
        $out .= '<p>' . nl2br(h($para), false) . '</p>';
    }
    return $out;
}
function btn_html($text, $link, $cls = 'btn') {
    if ($text === '' || $link === '') return '';
    $ext = preg_match('~^https?://~i', $link) ? ' target="_blank" rel="noopener"' : '';
    return '<a class="' . $cls . '" href="' . h($link) . '"' . $ext . '>' . h($text) . '</a>';
}

function render_site($site, $opts = []) {
    $site = normalize_site($site);
    $preview = ($opts['mode'] ?? 'live') === 'preview';
    $badge = $opts['badge'] ?? SHOW_BADGE;
    $t = THEMES[$site['theme']];
    $f = FONTS[$site['font']];
    $anchors = [];
    $body = '';
    $used = [];
    foreach ($site['sections'] as $i => $s) {
        $id = $s['type'];
        if (isset($used[$id])) $id .= '-' . $i;
        $used[$id] = 1;
        $head = $s['heading'] !== '' ? '<h2>' . h($s['heading']) . '</h2>' : '';
        switch ($s['type']) {
            case 'hero':
                $img = $s['image'] !== '' ? '<div class="hero-img"><img src="' . h($s['image']) . '" alt=""></div>' : '';
                $body .= '<section class="hero' . ($img ? ' has-img' : '') . '" id="' . h($id) . '"><div class="wrap hero-in"><div class="hero-tx">'
                    . '<h1>' . h($s['heading']) . '</h1>' . ($s['text'] !== '' ? '<p class="lead">' . nl2br(h($s['text']), false) . '</p>' : '')
                    . btn_html($s['button_text'], $s['button_link']) . '</div>' . $img . '</div></section>';
                break;
            case 'about':
                $img = $s['image'] !== '' ? '<img class="about-img" src="' . h($s['image']) . '" alt="">' : '';
                $body .= '<section class="band" id="' . h($id) . '"><div class="wrap' . ($img ? ' two' : ' narrow') . '"><div>' . $head . nl2p($s['text']) . '</div>' . $img . '</div></section>';
                if ($s['heading'] !== '') $anchors[$id] = $s['heading'];
                break;
            case 'services':
                $items = '';
                foreach ($s['items'] as $it) $items .= '<div class="card"><h3>' . h($it['title']) . '</h3>' . nl2p($it['text']) . '</div>';
                $body .= '<section class="band alt" id="' . h($id) . '"><div class="wrap">' . $head . '<div class="cards">' . $items . '</div></div></section>';
                if ($s['heading'] !== '') $anchors[$id] = $s['heading'];
                break;
            case 'gallery':
                $imgs = '';
                foreach ($s['images'] as $im) $imgs .= '<img src="' . h($im) . '" alt="" loading="lazy">';
                if ($imgs === '' && !$preview) break;
                if ($imgs === '') $imgs = '<p class="muted">Add photos to this gallery in the editor.</p>';
                $body .= '<section class="band" id="' . h($id) . '"><div class="wrap">' . $head . '<div class="gallery">' . $imgs . '</div></div></section>';
                if ($s['heading'] !== '') $anchors[$id] = $s['heading'];
                break;
            case 'cta':
                $body .= '<section class="cta" id="' . h($id) . '"><div class="wrap narrow">' . $head . ($s['text'] !== '' ? '<p>' . nl2br(h($s['text']), false) . '</p>' : '') . btn_html($s['button_text'], $s['button_link'], 'btn light') . '</div></section>';
                break;
            case 'text':
                $body .= '<section class="band" id="' . h($id) . '"><div class="wrap narrow">' . $head . nl2p($s['text']) . '</div></section>';
                if ($s['heading'] !== '') $anchors[$id] = $s['heading'];
                break;
            case 'contact':
                $rows = '';
                if ($s['email'] !== '') $rows .= '<li><span>Email</span><a href="mailto:' . h($s['email']) . '">' . h($s['email']) . '</a></li>';
                if ($s['phone'] !== '') $rows .= '<li><span>Phone</span><a href="tel:' . h(preg_replace('/[^0-9+]/', '', $s['phone'])) . '">' . h($s['phone']) . '</a></li>';
                if ($s['address'] !== '') $rows .= '<li><span>Address</span>' . nl2br(h($s['address']), false) . '</li>';
                if ($rows === '' && $preview) $rows = '<li class="muted">Add your email, phone or address in the editor.</li>';
                $body .= '<section class="band alt" id="' . h($id) . '"><div class="wrap narrow">' . $head . ($s['text'] !== '' ? nl2p($s['text']) : '') . '<ul class="contact">' . $rows . '</ul></div></section>';
                if ($s['heading'] !== '') $anchors[$id] = $s['heading'];
                break;
        }
    }
    $nav = '';
    foreach (array_slice($anchors, 0, 5, true) as $id => $label) $nav .= '<a href="#' . h($id) . '">' . h(mb_strimwidth($label, 0, 22, '…', 'UTF-8')) . '</a>';
    $desc = $site['description'] !== '' ? $site['description'] : ($site['tagline'] !== '' ? $site['tagline'] : $site['title']);
    $badgeHtml = $badge ? '<a class="dl-badge" href="https://dropline.us/?ref=badge#builder" target="_blank" rel="noopener">Made with <b>Dropline</b></a>' : '';
    $fontHead = "'" . $f['head'] . "', system-ui, sans-serif";
    $fontBody = "'" . $f['body'] . "', system-ui, sans-serif";
    $css = member_ad_css() . ':root{--bg:' . $t['bg'] . ';--ink:' . $t['ink'] . ';--muted:' . $t['muted'] . ';--accent:' . $t['accent'] . ';--accent2:' . $t['accent2'] . ';--band:' . $t['band'] . ';--dark:' . $t['dark'] . '}'
        . '*{box-sizing:border-box}html{scroll-behavior:smooth}body{margin:0;background:var(--bg);color:var(--ink);font:17px/1.65 ' . $fontBody . '}'
        . 'h1,h2,h3{font-family:' . $fontHead . ';line-height:1.12;margin:0 0 .5em;letter-spacing:-.01em}h1{font-size:clamp(34px,6vw,60px)}h2{font-size:clamp(26px,3.6vw,38px)}h3{font-size:20px}p{margin:0 0 1em}a{color:var(--accent)}img{max-width:100%;display:block}'
        . '.wrap{max-width:1100px;margin:0 auto;padding:0 max(5vw,18px)}.narrow{max-width:760px}.muted{color:var(--muted)}'
        . '.top{position:sticky;top:0;z-index:5;background:color-mix(in srgb,var(--bg) 92%,transparent);backdrop-filter:blur(8px);border-bottom:1px solid color-mix(in srgb,var(--ink) 10%,transparent)}'
        . '.top .wrap{display:flex;align-items:center;gap:20px;min-height:64px;flex-wrap:wrap}.brand{font:700 20px ' . $fontHead . ';color:var(--ink);text-decoration:none;margin-right:auto}.top nav{display:flex;gap:18px;flex-wrap:wrap}.top nav a{color:var(--muted);text-decoration:none;font-weight:600;font-size:15px}.top nav a:hover{color:var(--accent)}'
        . '.hero{padding:clamp(56px,9vw,120px) 0;background:linear-gradient(135deg,color-mix(in srgb,var(--accent) 12%,var(--bg)),var(--bg) 60%)}.hero-in{display:grid;gap:40px;align-items:center}.has-img .hero-in{grid-template-columns:minmax(0,1.1fr) minmax(0,.9fr)}.hero:not(.has-img) .hero-tx{text-align:center;max-width:820px;margin:0 auto}.lead{font-size:20px;color:var(--muted)}.hero-img img{border-radius:22px;width:100%;aspect-ratio:4/3;object-fit:cover}'
        . '.btn{display:inline-block;background:var(--accent);color:#fff;padding:14px 26px;border-radius:999px;font-weight:700;text-decoration:none;margin-top:8px}.btn:hover{filter:brightness(1.08)}.btn.light{background:#fff;color:var(--dark)}'
        . '.band{padding:clamp(48px,7vw,88px) 0}.alt{background:var(--band)}.two{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr);gap:48px;align-items:center}.about-img{border-radius:20px;width:100%;aspect-ratio:4/3;object-fit:cover}'
        . '.cards{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,240px),1fr));gap:20px;margin-top:10px}.card{background:var(--bg);border:1px solid color-mix(in srgb,var(--ink) 10%,transparent);border-radius:18px;padding:24px}.card h3{color:var(--accent)}.card p{color:var(--muted);margin:0}'
        . '.gallery{display:grid;grid-template-columns:repeat(auto-fill,minmax(min(100%,220px),1fr));gap:14px;margin-top:10px}.gallery img{width:100%;aspect-ratio:1;object-fit:cover;border-radius:14px}'
        . '.cta{background:linear-gradient(135deg,var(--accent),var(--accent2));color:#fff;text-align:center;padding:clamp(48px,7vw,88px) 0}.cta h2{color:#fff}'
        . '.contact{list-style:none;padding:0;margin:10px 0 0;display:grid;gap:12px}.contact li{display:flex;gap:16px;align-items:baseline;flex-wrap:wrap;font-size:18px}.contact span{min-width:90px;font-weight:700;color:var(--muted);font-size:14px;text-transform:uppercase;letter-spacing:.05em}'
        . 'footer{background:var(--dark);color:#cbd5e1;padding:28px 0;font-size:14px}footer .wrap{display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap}'
        . '.dl-badge{position:fixed;right:14px;bottom:14px;z-index:9;background:#111;color:#fff;font:600 13px system-ui,sans-serif;padding:8px 14px;border-radius:999px;text-decoration:none;box-shadow:0 4px 14px rgba(0,0,0,.25)}.dl-badge b{color:#22d3ee}'
        . '@media(max-width:760px){.has-img .hero-in,.two{grid-template-columns:minmax(0,1fr)}.top nav{display:none}}';
    return '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
        . '<title>' . h($site['title']) . '</title><meta name="description" content="' . h($desc) . '">'
        . '<meta property="og:title" content="' . h($site['title']) . '"><meta property="og:description" content="' . h($desc) . '">'
        . '<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="stylesheet" href="https://fonts.googleapis.com/css2?' . $f['url'] . '&display=swap">'
        . '<style>' . $css . '</style></head><body>'
        . '<header class="top"><div class="wrap"><a class="brand" href="#">' . h($site['title']) . '</a><nav>' . $nav . '</nav></div></header>'
        . '<main>' . $body . '</main>'
        . (($opts['mode'] ?? 'live') === 'live' && $badge ? member_ad_html() : '')
        . '<footer><div class="wrap"><span>© ' . date('Y') . ' ' . h($site['title']) . '</span>' . ($site['tagline'] !== '' ? '<span>' . h($site['tagline']) . '</span>' : '') . '</div></footer>'
        . $badgeHtml . '</body></html>';
}
