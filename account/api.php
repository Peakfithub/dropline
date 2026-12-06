<?php
/* Editor API: save drafts, preview, publish/unpublish, change address, upload photos. All calls are POST with a CSRF token. */
require __DIR__ . '/../app/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_out(['error' => 'Method not allowed'], 405);
if (!csrf_ok()) json_out(['error' => 'Your session expired. Reload the page and try again.'], 403);
$user = current_user();
if (!$user || $user['role'] !== 'member') json_out(['error' => 'Please log in again.'], 401);

$action = $_GET['action'] ?? '';
$site = q('SELECT * FROM sites WHERE id = ? AND user_id = ?', [(int)($_GET['site'] ?? 0), $user['id']])->fetch();
if (!$site) json_out(['error' => 'Website not found.'], 404);

function body_json() {
    $raw = file_get_contents('php://input', false, null, 0, 400000);
    $d = json_decode($raw ?: '', true);
    return is_array($d) ? $d : [];
}

switch ($action) {
    case 'save':
        $data = normalize_site(body_json()['site'] ?? []);
        q('UPDATE sites SET draft = ?, title = ?, updated_at = ? WHERE id = ?', [json_encode($data), $data['title'], now(), $site['id']]);
        json_out(['ok' => true, 'site' => $data, 'saved_at' => date('g:i A')]);

    case 'preview':
        header('Content-Type: text/html; charset=utf-8');
        header('Cache-Control: no-store');
        echo render_site(body_json()['site'] ?? [], ['mode' => 'preview']);
        exit;

    case 'publish':
        $in = body_json();
        $data = isset($in['site']) ? normalize_site($in['site']) : normalize_site(json_decode($site['draft'], true));
        q("UPDATE sites SET draft = ?, published = ?, title = ?, status = 'published', updated_at = ?, published_at = ? WHERE id = ?", [json_encode($data), json_encode($data), $data['title'], now(), now(), $site['id']]);
        json_out(['ok' => true, 'url' => site_url($site['slug']), 'message' => 'Your website is live!']);

    case 'unpublish':
        q("UPDATE sites SET status = 'draft', updated_at = ? WHERE id = ?", [now(), $site['id']]);
        json_out(['ok' => true, 'message' => 'Your website is now offline. Your content is kept as a draft.']);

    case 'slug':
        $slug = strtolower(trim((string)(body_json()['slug'] ?? '')));
        if ($slug === $site['slug']) json_out(['ok' => true, 'slug' => $slug, 'url' => site_url($slug)]);
        if ($p = slug_problem($slug)) json_out(['error' => $p], 422);
        if (slug_taken($slug, $site['id'])) json_out(['error' => 'That address is already taken.'], 409);
        q('UPDATE sites SET slug = ?, updated_at = ? WHERE id = ?', [$slug, now(), $site['id']]);
        json_out(['ok' => true, 'slug' => $slug, 'url' => site_url($slug)]);

    case 'upload':
        if (too_many('upload', 60, 3600)) json_out(['error' => 'Upload limit reached. Please try again in an hour.'], 429);
        $f = $_FILES['image'] ?? null;
        if (!$f || !is_uploaded_file($f['tmp_name'] ?? '') || ($f['error'] ?? 1) !== UPLOAD_ERR_OK) json_out(['error' => 'Upload failed. Please try another photo.'], 400);
        if ($f['size'] > MAX_UPLOAD_MB * 1024 * 1024) json_out(['error' => 'Photos must be ' . MAX_UPLOAD_MB . ' MB or smaller.'], 413);
        $info = @getimagesize($f['tmp_name']);
        $types = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_GIF => 'gif', IMAGETYPE_WEBP => 'webp'];
        if (!$info || !isset($types[$info[2]])) json_out(['error' => 'Please upload a JPG, PNG, WebP or GIF photo.'], 415);
        if ($info[0] > 8000 || $info[1] > 8000) json_out(['error' => 'That photo is too large. Please use one under 8000 pixels wide.'], 413);
        $name = bin2hex(random_bytes(12)) . '.' . $types[$info[2]];
        if (!move_uploaded_file($f['tmp_name'], uploads_dir() . '/' . $name)) json_out(['error' => 'Could not save the photo on the server.'], 500);
        @chmod(uploads_dir() . '/' . $name, 0644);
        note_attempt('upload');
        json_out(['ok' => true, 'url' => '/uploads/' . $name]);
}
json_out(['error' => 'Unknown action.'], 400);
