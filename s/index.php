<?php
/* Public member websites: dropline.us/s/name (also works as /s/?n=name). */
require __DIR__ . '/../app/bootstrap.php';

$slug = strtolower((string)($_GET['n'] ?? ''));
if ($slug === '' && preg_match('~/s/([a-z0-9-]{3,40})/?$~i', parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?: '', $m)) $slug = strtolower($m[1]);
if ($slug === '') redirect('/#builder');

$site = preg_match('/^[a-z0-9-]{3,40}$/', $slug)
    ? q("SELECT s.*, u.status AS ustatus FROM sites s JOIN users u ON u.id = s.user_id WHERE s.slug = ?", [$slug])->fetch()
    : null;

header("Content-Security-Policy: default-src 'none'; img-src 'self' https: data:; style-src 'unsafe-inline' https://fonts.googleapis.com; font-src https://fonts.gstatic.com; frame-ancestors 'self'; base-uri 'none'; form-action 'none'");
header('X-Frame-Options: SAMEORIGIN');

if (!$site || $site['status'] !== 'published' || $site['ustatus'] !== 'active' || !$site['published']) {
    http_response_code(404);
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Website not found</title>'
        . '<style>body{margin:0;min-height:100vh;display:grid;place-items:center;font:17px/1.6 system-ui,sans-serif;background:#0f172a;color:#e2e8f0;text-align:center;padding:24px}a{color:#22d3ee}h1{font-size:32px;margin:0 0 8px}</style></head>'
        . '<body><div><h1>This website isn\'t available</h1><p>It may not be published yet, or the address may be wrong.</p><p><a href="/#builder">Create your own free website with Dropline</a></p></div></body></html>';
    exit;
}
header('Cache-Control: public, max-age=60');
echo render_site(json_decode($site['published'], true), ['mode' => 'live']);
