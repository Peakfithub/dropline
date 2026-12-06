<?php
/* The website editor: settings and sections on the left, live preview on the right. */
require __DIR__ . '/../app/bootstrap.php';

$user = require_member();
$site = q('SELECT * FROM sites WHERE id = ? AND user_id = ?', [(int)($_GET['site'] ?? 0), $user['id']])->fetch();
if (!$site) { flash('Website not found.', 'err'); redirect('/account/'); }

$init = [
    'id' => (int)$site['id'],
    'slug' => $site['slug'],
    'status' => $site['status'],
    'site' => normalize_site(json_decode($site['draft'], true)),
    'themes' => array_map(function ($t) { return ['name' => $t['name'], 'accent' => $t['accent'], 'bg' => $t['bg'], 'ink' => $t['ink']]; }, THEMES),
    'fonts' => array_map(function ($f) { return $f['name']; }, FONTS),
    'blanks' => array_combine(SECTION_TYPES, array_map('blank_section', SECTION_TYPES)),
    'maxUploadMb' => MAX_UPLOAD_MB,
];
header('Cache-Control: no-store');
header("Content-Security-Policy: default-src 'self'; img-src 'self' https: data: blob:; style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; font-src https://fonts.gstatic.com; script-src 'self'; frame-src 'self'; frame-ancestors 'self'; base-uri 'self'");
?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex"><meta name="csrf" content="<?= h(csrf_token()) ?>">
<title>Editing <?= h($site['title']) ?> | Dropline Website Builder</title>
<link rel="icon" href="/favicon.ico" sizes="any">
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Montserrat:wght@700;800&family=Inter:wght@400;500;600;700&display=swap">
<link rel="stylesheet" href="/account/assets/app.css?v=1">
</head>
<body class="builder">
<header class="bbar">
  <a class="back" href="/account/" title="Back to dashboard"><?= logo_svg(26) ?><span>Dashboard</span></a>
  <div class="bstatus"><span id="saveState">All changes saved</span></div>
  <div class="devices" role="group" aria-label="Preview size">
    <button type="button" data-w="100%" aria-pressed="true" title="Desktop">Desktop</button>
    <button type="button" data-w="820px" aria-pressed="false" title="Tablet">Tablet</button>
    <button type="button" data-w="390px" aria-pressed="false" title="Phone">Phone</button>
  </div>
  <div class="bactions">
    <a class="btn line sm" id="viewLive" href="#" target="_blank" rel="noopener" hidden>View live</a>
    <button class="btn line sm" id="unpublishBtn" type="button" hidden>Unpublish</button>
    <button class="btn blue sm" id="publishBtn" type="button">Publish</button>
  </div>
</header>
<div class="bwrap">
  <aside class="bpanel" id="panel" aria-label="Editor"></aside>
  <section class="bstage"><div class="frame" id="frameBox"><iframe id="preview" title="Live preview" sandbox="allow-same-origin"></iframe></div></section>
</div>
<div class="toast" id="toast" role="status" hidden></div>
<script type="application/json" id="init"><?= json_encode($init, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES) ?></script>
<script src="/account/assets/builder.js?v=1"></script>
</body>
</html>
