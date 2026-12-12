<?php
/* Page frame for the member area (/account) and the owner dashboard (/admin). */
if (!defined('DROPLINE')) exit;

function logo_svg($size = 30) {
    return '<svg width="' . $size . '" height="' . $size . '" viewBox="20 20 60 60" aria-hidden="true"><defs><linearGradient id="lgx" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#22d3ee"/><stop offset="1" stop-color="#2563eb"/></linearGradient></defs><rect x="22" y="22" width="34" height="34" rx="9" fill="url(#lgx)"/><rect x="44" y="44" width="34" height="34" rx="9" fill="#fff"/><rect x="44" y="44" width="12" height="12" fill="#2563eb"/></svg>';
}

function page_head($title, $area = 'account', $user = null, $wide = false) {
    header('Cache-Control: no-store');
    header("Content-Security-Policy: default-src 'self'; img-src 'self' https: data: blob:; style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; font-src https://fonts.gstatic.com; script-src 'self'; frame-src 'self'; frame-ancestors 'self'; base-uri 'self'; form-action 'self' https://www.secureserver.net");
    $nav = '';
    if ($user && $area === 'account') {
        $nav = '<a href="/account/">My website</a><a href="/account/?a=settings">Settings</a>'
            . '<form method="post" action="/account/?a=logout" class="inline">' . csrf_field() . '<button class="linkbtn" type="submit">Log out</button></form>';
    } elseif ($user && $area === 'admin') {
        $nav = '<a href="/admin/">Overview</a><a href="/admin/?a=members">Members</a><a href="/admin/?a=sites">Websites</a><a href="/admin/?a=ads">Ads</a>'
            . '<form method="post" action="/admin/?a=logout" class="inline">' . csrf_field() . '<button class="linkbtn" type="submit">Log out</button></form>';
    }
    $label = $area === 'admin' ? 'Owner dashboard' : 'Website Builder';
    echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
        . '<meta name="robots" content="noindex"><title>' . h($title) . ' | Dropline</title>'
        . '<link rel="icon" href="/favicon.ico" sizes="any"><link rel="icon" type="image/svg+xml" href="/dropline-icon.svg">'
        . '<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Montserrat:wght@700;800;900&family=Inter:wght@400;500;600;700&display=swap">'
        . '<link rel="stylesheet" href="/account/assets/app.css?v=1"></head><body class="area-' . h($area) . '">'
        . '<header class="bar"><div class="bar-in"><a class="brand" href="/">' . logo_svg() . '<span>DROPLINE</span></a><span class="area">' . h($label) . '</span>'
        . '<nav class="bar-nav">' . $nav . '</nav></div></header>'
        . '<main class="' . ($wide ? 'main wide' : 'main') . '">';
    $f = flash();
    if ($f) echo '<div class="flash ' . h($f[1]) . '" role="status">' . h($f[0]) . '</div>';
}

function page_foot() {
    echo '</main><footer class="foot"><a href="/">dropline.us</a><a href="/#learn">Pro Tips</a><a href="/#help">Help</a></footer></body></html>';
}
