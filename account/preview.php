<?php
/* Full-page preview of a draft. Members can preview their own site; the owner can preview any site. */
require __DIR__ . '/../app/bootstrap.php';

$u = current_user();
if (!$u) redirect('/account/?a=login');
$id = (int)($_GET['site'] ?? 0);
$site = $u['role'] === 'admin'
    ? q('SELECT * FROM sites WHERE id = ?', [$id])->fetch()
    : q('SELECT * FROM sites WHERE id = ? AND user_id = ?', [$id, $u['id']])->fetch();
if (!$site) { http_response_code(404); exit('Website not found.'); }
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex');
header("Content-Security-Policy: default-src 'none'; img-src 'self' https: data:; style-src 'unsafe-inline' https://fonts.googleapis.com; font-src https://fonts.gstatic.com; frame-ancestors 'self'");
echo render_site(json_decode($site['draft'], true), ['mode' => 'preview']);
