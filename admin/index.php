<?php
/* Owner dashboard: first-time setup, login, overview, members, websites and ads. */
require __DIR__ . '/../app/bootstrap.php';

$a = $_GET['a'] ?? '';
$post = $_SERVER['REQUEST_METHOD'] === 'POST';
if ($post && !csrf_ok()) { flash('Your session expired. Please try again.', 'err'); redirect('/admin/'); }

/* ---------- First-time setup ---------- */
if (!admin_exists()) {
    $code = setup_code();
    $err = '';
    if ($post) {
        $email = strtolower(trim($_POST['email'] ?? ''));
        $pass = (string)($_POST['password'] ?? '');
        if (too_many('setup', 8)) $err = 'Too many attempts. Please wait 15 minutes.';
        elseif (!hash_equals($code, strtoupper(trim((string)($_POST['code'] ?? ''))))) { note_attempt('setup'); $err = 'That setup code is not correct.'; }
        elseif (!valid_email($email)) $err = 'Please enter a valid email.';
        elseif (strlen($pass) < 10) $err = 'Owner passwords need at least 10 characters.';
        elseif (q('SELECT 1 FROM users WHERE email = ?', [$email])->fetchColumn()) $err = 'That email is already used by a member account. Use a different email for the owner login.';
        else {
            q('INSERT INTO users (email, name, pass, role, status, created_at) VALUES (?, ?, ?, ?, ?, ?)', [$email, 'Owner', password_hash($pass, PASSWORD_DEFAULT), 'admin', 'active', now()]);
            @unlink(data_dir() . '/SETUP-CODE.txt');
            login_user(q('SELECT * FROM users WHERE email = ?', [$email])->fetch());
            flash('Your owner login is ready. Welcome to your dashboard!');
            redirect('/admin/');
        }
    }
    page_head('Owner setup', 'admin');
    echo '<section class="auth"><div class="auth-card"><h1>Set up your owner login</h1>'
        . '<p class="sub">This one-time step creates the login for your Dropline owner dashboard.</p>';
    if ($err) echo '<div class="flash err">' . h($err) . '</div>';
    echo '<p class="small">To prove you own this website, open <b>cPanel → File Manager</b> and look in the folder <b>' . h(basename(data_dir())) . '</b> (next to your website folder) for the file <b>SETUP-CODE.txt</b>. Enter the code from that file below.</p>'
        . '<form method="post" action="/admin/" class="form">' . csrf_field()
        . '<label>Setup code<input name="code" required autocomplete="off" maxlength="20"></label>'
        . '<label>Owner email<input type="email" name="email" required autocomplete="email"></label>'
        . '<label>Owner password <small>(at least 10 characters)</small><input type="password" name="password" required minlength="10" autocomplete="new-password"></label>'
        . '<button class="btn blue full" type="submit">Create owner login</button></form></div></section>';
    page_foot(); exit;
}

/* ---------- Log out / log in ---------- */
if ($a === 'logout') { if ($post) logout_user(); redirect('/admin/?a=login'); }
$me = current_user();
if (!$me || $me['role'] !== 'admin') {
    $err = '';
    if ($post) {
        $email = strtolower(trim($_POST['email'] ?? ''));
        if (too_many('admin-login', 6)) $err = 'Too many attempts. Please wait 15 minutes.';
        else {
            $row = q("SELECT * FROM users WHERE email = ? AND role = 'admin'", [$email])->fetch();
            if ($row && password_verify((string)($_POST['password'] ?? ''), $row['pass']) && $row['status'] === 'active') { login_user($row); redirect('/admin/'); }
            note_attempt('admin-login'); $err = 'That email and password don\'t match.';
        }
    }
    page_head('Owner login', 'admin');
    echo '<section class="auth"><div class="auth-card"><h1>Owner login</h1><p class="sub">Manage members and websites built with Dropline.</p>';
    if ($err) echo '<div class="flash err">' . h($err) . '</div>';
    echo '<form method="post" action="/admin/?a=login" class="form">' . csrf_field()
        . '<label>Email<input type="email" name="email" required autocomplete="email"></label>'
        . '<label>Password<input type="password" name="password" required autocomplete="current-password"></label>'
        . '<button class="btn dark full" type="submit">Log in</button></form></div></section>';
    page_foot(); exit;
}

/* ---------- Actions ---------- */
if ($post) {
    $uid = (int)($_POST['user'] ?? 0);
    $sid = (int)($_POST['site'] ?? 0);
    $back = $_POST['back'] ?? '/admin/';
    if (!preg_match('~^/admin/(\?[A-Za-z0-9=&_%+.-]*)?$~', $back)) $back = '/admin/';
    $member = $uid ? q("SELECT * FROM users WHERE id = ? AND role = 'member'", [$uid])->fetch() : null;
    switch ($a) {
        case 'suspend':
            if ($member) { q("UPDATE users SET status = 'suspended' WHERE id = ?", [$uid]); q("UPDATE sites SET status = 'draft' WHERE user_id = ?", [$uid]); flash($member['email'] . ' was suspended and their website taken offline.'); }
            break;
        case 'activate':
            if ($member) { q("UPDATE users SET status = 'active' WHERE id = ?", [$uid]); flash($member['email'] . ' can log in again. They can republish their website.'); }
            break;
        case 'reset':
            if ($member) { $tmp = random_password(); set_password($uid, $tmp); $_SESSION['tmp_pass'] = [$member['email'], $tmp]; flash('Temporary password created for ' . $member['email'] . '.'); }
            break;
        case 'delete-member':
            if ($member && ($_POST['confirm'] ?? '') === 'DELETE') { q('DELETE FROM users WHERE id = ?', [$uid]); flash($member['email'] . ' and their website were deleted.'); }
            else flash('Type DELETE to confirm.', 'err');
            break;
        case 'unpublish':
            q("UPDATE sites SET status = 'draft' WHERE id = ?", [$sid]); flash('Website taken offline.');
            break;
        case 'delete-site':
            if (($_POST['confirm'] ?? '') === 'DELETE') { q('DELETE FROM sites WHERE id = ?', [$sid]); flash('Website deleted.'); }
            else flash('Type DELETE to confirm.', 'err');
            break;
        case 'ad-save':
            ads_table();
            $id = (int)($_POST['id'] ?? 0);
            $old = $id ? q('SELECT * FROM ads WHERE id = ?', [$id])->fetch() : null;
            $place = (string)($_POST['placement'] ?? '');
            $kind = (string)($_POST['kind'] ?? '');
            $d = [
                'name' => clean_text($_POST['name'] ?? '', 80),
                'title' => clean_text($_POST['title'] ?? '', 90),
                'body' => clean_text($_POST['body'] ?? '', 200),
                'button' => clean_text($_POST['button'] ?? '', 30),
                'link' => trim((string)($_POST['link'] ?? '')),
                'alt' => clean_text($_POST['alt'] ?? '', 140),
                'code' => (string)($_POST['code'] ?? ''),
                'height' => max(50, min(1200, (int)($_POST['height'] ?? 250))),
                'active' => empty($_POST['active']) ? 0 : 1,
                'starts_at' => parse_day($_POST['starts'] ?? ''),
                'ends_at' => parse_day($_POST['ends'] ?? '', true),
                'image' => $old['image'] ?? '',
            ];
            [$img, $imgErr] = save_ad_image($_FILES['image'] ?? null);
            if ($img !== '') $d['image'] = $img;
            if (!empty($_POST['remove_image'])) $d['image'] = '';
            $err = '';
            if (!isset(AD_PLACEMENTS[$place])) $err = 'Choose where the ad should appear.';
            elseif (!in_array($kind, AD_PLACEMENTS[$place]['kinds'], true)) $err = 'That ad type can\'t be used in "' . AD_PLACEMENTS[$place]['label'] . '". ' . ($kind === 'code' ? 'Ad code only works on dropline.us pages; use an image or text ad here.' : '');
            elseif ($imgErr !== '') $err = $imgErr;
            elseif (!ad_link_ok($d['link'])) $err = 'The link must start with https:// (or http://).';
            elseif ($kind === 'image' && $d['image'] === '') $err = 'Upload a banner image for an image ad.';
            elseif ($kind === 'text' && $d['title'] === '') $err = 'Add a headline for a text ad.';
            elseif ($kind === 'code' && trim($d['code']) === '') $err = 'Paste the ad code.';
            elseif ($kind === 'code' && strlen($d['code']) > 20000) $err = 'That ad code is too long.';
            elseif ($d['starts_at'] && $d['ends_at'] && $d['ends_at'] < $d['starts_at']) $err = 'The end date is before the start date.';
            if ($d['name'] === '') $d['name'] = $d['title'] !== '' ? $d['title'] : ($d['alt'] !== '' ? $d['alt'] : (AD_KINDS[$kind] ?? 'Ad'));
            if ($err) { $_SESSION['ad_form'] = $_POST + ['image_kept' => $d['image']]; flash($err, 'err'); $back = '/admin/?a=ads&edit=' . ($id ?: 'new'); break; }
            if ($kind !== 'code') $d['code'] = '';
            if ($old) {
                q('UPDATE ads SET name=?, placement=?, kind=?, title=?, body=?, button=?, link=?, image=?, alt=?, code=?, height=?, active=?, starts_at=?, ends_at=?, updated_at=? WHERE id=?',
                  [$d['name'], $place, $kind, $d['title'], $d['body'], $d['button'], $d['link'], $d['image'], $d['alt'], $d['code'], $d['height'], $d['active'], $d['starts_at'], $d['ends_at'], now(), $id]);
                flash('Ad "' . $d['name'] . '" saved.');
            } else {
                $sort = (int)q('SELECT COALESCE(MAX(sort), 0) + 1 FROM ads WHERE placement = ?', [$place])->fetchColumn();
                q('INSERT INTO ads (name, placement, kind, title, body, button, link, image, alt, code, height, active, starts_at, ends_at, sort, created_at, updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
                  [$d['name'], $place, $kind, $d['title'], $d['body'], $d['button'], $d['link'], $d['image'], $d['alt'], $d['code'], $d['height'], $d['active'], $d['starts_at'], $d['ends_at'], $sort, now(), now()]);
                flash('Ad "' . $d['name'] . '" created.' . ($d['active'] ? ' It shows on the site right away.' : ' It\'s paused until you turn it on.'));
            }
            $back = '/admin/?a=ads';
            break;
        case 'ad-toggle':
            ads_table();
            q('UPDATE ads SET active = 1 - active, updated_at = ? WHERE id = ?', [now(), (int)($_POST['ad'] ?? 0)]);
            flash('Ad updated.');
            break;
        case 'ad-move':
            ads_table();
            $ad = q('SELECT * FROM ads WHERE id = ?', [(int)($_POST['ad'] ?? 0)])->fetch();
            if ($ad) {
                $list = q('SELECT id FROM ads WHERE placement = ? ORDER BY sort, id', [$ad['placement']])->fetchAll(PDO::FETCH_COLUMN);
                $i = array_search($ad['id'], $list); $j = ($_POST['dir'] ?? '') === 'up' ? $i - 1 : $i + 1;
                if ($i !== false && isset($list[$j])) { [$list[$i], $list[$j]] = [$list[$j], $list[$i]]; foreach ($list as $n => $aid) q('UPDATE ads SET sort = ? WHERE id = ?', [$n + 1, $aid]); }
            }
            break;
        case 'ad-reset':
            ads_table();
            q('UPDATE ads SET impressions = 0, clicks = 0 WHERE id = ?', [(int)($_POST['ad'] ?? 0)]);
            flash('Views and clicks reset to zero.');
            break;
        case 'ad-delete':
            ads_table();
            if (($_POST['confirm'] ?? '') === 'DELETE') { q('DELETE FROM ads WHERE id = ?', [(int)($_POST['ad'] ?? 0)]); flash('Ad deleted.'); }
            else flash('Type DELETE to confirm.', 'err');
            $back = '/admin/?a=ads';
            break;
        case 'test-email':
            $ok = send_mail($me['email'], 'Dropline test email', "This is a test from your Dropline website builder.\n\nIf you got this, password reset emails will reach your members too.\n\nSent from " . MAIL_FROM . ".\n");
            flash($ok ? 'Test email handed to the mail server. Check ' . $me['email'] . ' (and the spam folder) in a minute or two.' : 'The server could not send email. Check that PHP mail is allowed on your hosting and that ' . MAIL_FROM . ' exists in cPanel > Email Accounts.', $ok ? 'ok' : 'err');
            $back = '/admin/?a=account';
            break;
        case 'password':
            if (!password_verify((string)($_POST['current_password'] ?? ''), $me['pass'])) flash('Your current password is not correct.', 'err');
            elseif (strlen((string)($_POST['new_password'] ?? '')) < 10) flash('Owner passwords need at least 10 characters.', 'err');
            else { set_password($me['id'], (string)$_POST['new_password'], true); flash('Your owner password was changed.'); }
            $back = '/admin/?a=account';
            break;
    }
    redirect($back);
}

function act_btn($action, $label, $hidden, $cls = 'btn ghost sm', $confirmField = false) {
    $back = $_SERVER['REQUEST_URI'] ?? '/admin/';
    $out = '<form method="post" action="/admin/?a=' . h($action) . '" class="inline">' . csrf_field() . '<input type="hidden" name="back" value="' . h($back) . '">';
    foreach ($hidden as $k => $v) $out .= '<input type="hidden" name="' . h($k) . '" value="' . h($v) . '">';
    if ($confirmField) $out .= '<input name="confirm" placeholder="Type DELETE" required pattern="DELETE" style="width:120px;min-height:36px;padding:6px 10px;font-size:14px"> ';
    return $out . '<button class="' . h($cls) . '" type="submit">' . h($label) . '</button></form>';
}
function when($ts) { return $ts ? date('M j, Y', (int)$ts) : '—'; }

/* ---------- Pages ---------- */
$view = in_array($a, ['members', 'sites', 'account', 'ads'], true) ? $a : 'overview';
page_head('Owner dashboard', 'admin', $me, true);
if (!empty($_SESSION['tmp_pass'])) {
    [$em, $tp] = $_SESSION['tmp_pass']; unset($_SESSION['tmp_pass']);
    echo '<div class="panel"><h3>Temporary password for ' . h($em) . '</h3><p>Send this to the member. They can change it in Settings after logging in. It won\'t be shown again.</p><span class="secret">' . h($tp) . '</span></div>';
}

if ($view === 'overview') {
    $members = (int)q("SELECT COUNT(*) FROM users WHERE role = 'member'")->fetchColumn();
    $sites = (int)q('SELECT COUNT(*) FROM sites')->fetchColumn();
    $live = (int)q("SELECT COUNT(*) FROM sites WHERE status = 'published'")->fetchColumn();
    $week = (int)q("SELECT COUNT(*) FROM users WHERE role = 'member' AND created_at > ?", [now() - 7 * 86400])->fetchColumn();
    echo '<h1>Overview</h1><div class="stats">'
        . '<div class="stat"><b>' . $members . '</b><span>Members</span></div>'
        . '<div class="stat"><b>' . $sites . '</b><span>Websites created</span></div>'
        . '<div class="stat"><b>' . $live . '</b><span>Websites live</span></div>'
        . '<div class="stat"><b>' . $week . '</b><span>New members, last 7 days</span></div></div>';
    echo '<div class="grid2"><div><h2>Newest members</h2><div class="tablewrap"><table><thead><tr><th>Name</th><th>Email</th><th>Joined</th></tr></thead><tbody>';
    $rows = q("SELECT * FROM users WHERE role = 'member' ORDER BY created_at DESC LIMIT 8")->fetchAll();
    foreach ($rows as $r) echo '<tr><td>' . h($r['name']) . '</td><td>' . h($r['email']) . '</td><td>' . when($r['created_at']) . '</td></tr>';
    if (!$rows) echo '<tr><td colspan="3" class="muted">No members yet. Share dropline.us/account/?a=signup to get your first sign-ups.</td></tr>';
    echo '</tbody></table></div></div><div><h2>Recently updated websites</h2><div class="tablewrap"><table><thead><tr><th>Website</th><th>Status</th><th>Updated</th></tr></thead><tbody>';
    $rows = q('SELECT * FROM sites ORDER BY updated_at DESC LIMIT 8')->fetchAll();
    foreach ($rows as $r) {
        $link = $r['status'] === 'published' ? '<a href="' . h(site_url($r['slug'])) . '" target="_blank" rel="noopener">' . h($r['title']) . '</a>' : h($r['title']);
        echo '<tr><td>' . $link . '<br><span class="muted small">/s/' . h($r['slug']) . '</span></td><td><span class="tag ' . ($r['status'] === 'published' ? 'on' : 'draft') . '">' . ($r['status'] === 'published' ? 'Live' : 'Draft') . '</span></td><td>' . when($r['updated_at']) . '</td></tr>';
    }
    if (!$rows) echo '<tr><td colspan="3" class="muted">No websites yet.</td></tr>';
    echo '</tbody></table></div></div></div>';
    echo '<p class="small muted" style="margin-top:18px">Your owner login: ' . h($me['email']) . ' · <a href="/admin/?a=account">Change owner password</a></p>';
}

if ($view === 'members') {
    $qstr = clean_text($_GET['q'] ?? '', 80);
    $rows = $qstr !== ''
        ? q("SELECT u.*, (SELECT slug FROM sites s WHERE s.user_id = u.id LIMIT 1) slug, (SELECT status FROM sites s WHERE s.user_id = u.id LIMIT 1) sstatus FROM users u WHERE role = 'member' AND (email LIKE ? OR name LIKE ?) ORDER BY created_at DESC LIMIT 500", ['%' . $qstr . '%', '%' . $qstr . '%'])->fetchAll()
        : q("SELECT u.*, (SELECT slug FROM sites s WHERE s.user_id = u.id LIMIT 1) slug, (SELECT status FROM sites s WHERE s.user_id = u.id LIMIT 1) sstatus FROM users u WHERE role = 'member' ORDER BY created_at DESC LIMIT 500")->fetchAll();
    echo '<div class="toolbar"><h1>Members</h1><form method="get" action="/admin/"><input type="hidden" name="a" value="members"><input type="search" name="q" placeholder="Search name or email" value="' . h($qstr) . '"><button class="btn dark sm" type="submit">Search</button></form></div>';
    echo '<div class="tablewrap"><table><thead><tr><th>Member</th><th>Website</th><th>Status</th><th>Joined</th><th>Last login</th><th>Actions</th></tr></thead><tbody>';
    foreach ($rows as $r) {
        $site = $r['slug'] ? '<a href="' . h(site_url($r['slug'])) . '" target="_blank" rel="noopener">/s/' . h($r['slug']) . '</a> <span class="tag ' . ($r['sstatus'] === 'published' ? 'on' : 'draft') . '">' . ($r['sstatus'] === 'published' ? 'Live' : 'Draft') . '</span>' : '<span class="muted">None yet</span>';
        $acts = ($r['status'] === 'active' ? act_btn('suspend', 'Suspend', ['user' => $r['id']]) : act_btn('activate', 'Reactivate', ['user' => $r['id']]))
            . act_btn('reset', 'Reset password', ['user' => $r['id']])
            . act_btn('delete-member', 'Delete', ['user' => $r['id']], 'btn ghost sm red', true);
        echo '<tr><td><b>' . h($r['name']) . '</b><br><span class="muted small">' . h($r['email']) . '</span></td><td>' . $site . '</td>'
            . '<td><span class="tag ' . ($r['status'] === 'active' ? 'on' : 'off') . '">' . ($r['status'] === 'active' ? 'Active' : 'Suspended') . '</span></td>'
            . '<td>' . when($r['created_at']) . '</td><td>' . when($r['last_login']) . '</td><td><div class="acts">' . $acts . '</div></td></tr>';
    }
    if (!$rows) echo '<tr><td colspan="6" class="muted">No members found.</td></tr>';
    echo '</tbody></table></div>';
}

if ($view === 'sites') {
    $rows = q("SELECT s.*, u.email, u.name FROM sites s JOIN users u ON u.id = s.user_id ORDER BY s.updated_at DESC LIMIT 500")->fetchAll();
    echo '<h1>Websites</h1><div class="tablewrap"><table><thead><tr><th>Website</th><th>Owner</th><th>Status</th><th>Created</th><th>Updated</th><th>Actions</th></tr></thead><tbody>';
    foreach ($rows as $r) {
        $live = $r['status'] === 'published';
        $acts = '<a class="btn ghost sm" href="/account/preview.php?site=' . (int)$r['id'] . '" target="_blank" rel="noopener">Preview draft</a>'
            . ($live ? '<a class="btn ghost sm" href="' . h(site_url($r['slug'])) . '" target="_blank" rel="noopener">View live</a>' . act_btn('unpublish', 'Take offline', ['site' => $r['id']]) : '')
            . act_btn('delete-site', 'Delete', ['site' => $r['id']], 'btn ghost sm red', true);
        echo '<tr><td><b>' . h($r['title']) . '</b><br><span class="muted small">dropline.us/s/' . h($r['slug']) . '</span></td><td>' . h($r['name']) . '<br><span class="muted small">' . h($r['email']) . '</span></td>'
            . '<td><span class="tag ' . ($live ? 'on' : 'draft') . '">' . ($live ? 'Live' : 'Draft') . '</span></td><td>' . when($r['created_at']) . '</td><td>' . when($r['updated_at']) . '</td><td><div class="acts">' . $acts . '</div></td></tr>';
    }
    if (!$rows) echo '<tr><td colspan="6" class="muted">No websites yet.</td></tr>';
    echo '</tbody></table></div>';
}

if ($view === 'ads') {
    ads_table();
    echo '<style>.adgrid{display:grid;grid-template-columns:minmax(0,1fr);gap:18px}.adthumb{width:120px;height:60px;border-radius:8px;object-fit:cover;background:#eef2f7;display:block}.adtx{display:block;width:120px;padding:6px 8px;border-radius:8px;background:#0f172a;color:#fff;font-size:12px;line-height:1.3}.adtx b{display:block;font-size:13px}'
        . '.adform{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px 18px}.adform .full{grid-column:1/-1}.adform fieldset{border:0;padding:0;margin:0}.adform .hint{font-size:13px;color:var(--mute);margin-top:4px;display:block}'
        . '.kindbox[hidden]{display:none}.adprev{border:1px dashed var(--line);border-radius:14px;padding:12px;background:#f8fafc}.adprev img{max-width:100%;border-radius:10px;display:block}.chk{display:flex;gap:10px;align-items:center}.chk input{width:auto}'
        . '.place{margin:0 0 22px}.place h2{margin:0 0 4px;font-size:19px}.place .muted{margin:0 0 10px}@media(max-width:760px){.adform{grid-template-columns:minmax(0,1fr)}}</style>';
    $edit = $_GET['edit'] ?? '';
    if ($edit !== '') {
        $ad = $edit === 'new' ? null : q('SELECT * FROM ads WHERE id = ?', [(int)$edit])->fetch();
        $f = $_SESSION['ad_form'] ?? null; unset($_SESSION['ad_form']);
        $v = function ($k, $def = '') use ($f, $ad) { if ($f !== null && array_key_exists($k, $f)) return $f[$k]; return $ad[$k] ?? $def; };
        $place = $v('placement', $_GET['place'] ?? 'home_top');
        $kind = $v('kind', 'image');
        $img = $f['image_kept'] ?? ($ad['image'] ?? '');
        $active = $f !== null ? !empty($f['active']) : ($ad ? (bool)$ad['active'] : true);
        echo '<div class="toolbar"><h1>' . ($ad ? 'Edit ad' : 'New ad') . '</h1><a class="btn ghost sm" href="/admin/?a=ads">Back to all ads</a></div>';
        echo '<form method="post" action="/admin/?a=ad-save" enctype="multipart/form-data" class="panel adform" id="adform">' . csrf_field()
            . '<input type="hidden" name="id" value="' . (int)($ad['id'] ?? 0) . '">'
            . '<label class="full">Ad name <small>(only you see this)</small><input name="name" maxlength="80" value="' . h($v('name')) . '" placeholder="e.g. Spring hosting promo"></label>'
            . '<label>Where it appears<select name="placement" id="adPlace">';
        foreach (AD_PLACEMENTS as $k => $p) echo '<option value="' . h($k) . '" data-kinds="' . h(implode(',', $p['kinds'])) . '" data-size="' . h($p['size']) . '"' . ($k === $place ? ' selected' : '') . '>' . h($p['label']) . '</option>';
        echo '</select><span class="hint" id="adSize"></span></label><label>Ad type<select name="kind" id="adKind">';
        foreach (AD_KINDS as $k => $l) echo '<option value="' . h($k) . '"' . ($k === $kind ? ' selected' : '') . '>' . h($l) . '</option>';
        echo '</select><span class="hint" id="adKindHint"></span></label>'
            . '<div class="full kindbox" data-kind="image"><label>Banner image<input type="file" name="image" accept="image/jpeg,image/png,image/webp,image/gif"></label><span class="hint">JPG, PNG, WebP or GIF, up to ' . MAX_UPLOAD_MB . ' MB.</span>'
            . ($img !== '' ? '<div class="adprev" style="margin-top:10px"><img src="' . h($img) . '" alt=""><label class="chk" style="margin-top:8px"><input type="checkbox" name="remove_image" value="1"> Remove this image</label></div>' : '')
            . '<label style="margin-top:12px">Image description <small>(for people using screen readers)</small><input name="alt" maxlength="140" value="' . h($v('alt')) . '" placeholder="e.g. Web hosting sale, 3 months free"></label></div>'
            . '<div class="full kindbox adform" data-kind="text" style="padding:0">'
            . '<label class="full">Headline<input name="title" maxlength="90" value="' . h($v('title')) . '" placeholder="e.g. Launch your business site today"></label>'
            . '<label class="full">Short text <small>(optional)</small><input name="body" maxlength="200" value="' . h($v('body')) . '"></label>'
            . '<label>Button text <small>(optional)</small><input name="button" maxlength="30" value="' . h($v('button')) . '" placeholder="e.g. Learn more"></label></div>'
            . '<label class="full kindbox" data-kind="image text">Link when clicked<input name="link" maxlength="500" value="' . h($v('link')) . '" placeholder="https://… or #hosting"><span class="hint">A full web address, or a section of dropline.us like #hosting, #wordpress, #shop, #builder. Clicks are counted, then the visitor goes here.</span></label>'
            . '<div class="full kindbox" data-kind="code"><label>Ad code<textarea name="code" rows="8" spellcheck="false" placeholder="Paste the HTML or script tag from your ad network">' . h($v('code')) . '</textarea></label>'
            . '<span class="hint">Runs in a sealed-off frame on dropline.us pages only, so it can\'t touch your site or visitors\' logins. Some ad networks (for example Google AdSense) may not serve ads inside a sealed frame; check their dashboard after adding it.</span>'
            . '<label style="margin-top:12px;max-width:220px">Ad height in pixels<input type="number" name="height" min="50" max="1200" value="' . (int)$v('height', 250) . '"></label></div>'
            . '<label>Start date <small>(optional)</small><input type="date" name="starts" value="' . h($f !== null ? ($f['starts'] ?? '') : day_value($ad['starts_at'] ?? null)) . '"></label>'
            . '<label>End date <small>(optional)</small><input type="date" name="ends" value="' . h($f !== null ? ($f['ends'] ?? '') : day_value($ad['ends_at'] ?? null)) . '"></label>'
            . '<label class="chk full"><input type="checkbox" name="active" value="1"' . ($active ? ' checked' : '') . '> Show this ad (untick to pause it)</label>'
            . '<div class="full"><button class="btn blue" type="submit">' . ($ad ? 'Save ad' : 'Create ad') . '</button> <a class="btn ghost" href="/admin/?a=ads">Cancel</a></div>'
            . '</form><script src="/account/assets/admin-ads.js?v=1"></script>';
        if ($ad) {
            echo '<div class="panel danger" style="max-width:520px"><h2>Delete this ad</h2><p class="muted">This can\'t be undone. To stop it for now, untick "Show this ad" instead.</p>'
                . act_btn('ad-delete', 'Delete ad', ['ad' => $ad['id']], 'btn ghost sm red', true) . '</div>';
        }
    } else {
        echo '<div class="toolbar"><h1>Ads</h1><a class="btn blue sm" href="/admin/?a=ads&amp;edit=new">+ New ad</a></div>'
            . '<p class="muted" style="margin:-4px 0 20px">Place your own promos, partner banners or ad-network code on dropline.us, on members\' free websites, and in the rotating Dropline ad you paste on other sites. When a spot has more than one live ad, they take turns. Views and clicks are counted for each ad.</p>';
        foreach (AD_PLACEMENTS as $pk => $p) {
            $rows = q('SELECT * FROM ads WHERE placement = ? ORDER BY sort, id', [$pk])->fetchAll();
            $liveCount = count(array_filter($rows, function ($r) { return ad_status($r)[0] === 'Live'; }));
            echo '<section class="place"><div class="toolbar" style="margin:0 0 6px"><h2>' . h($p['label']) . '</h2><a class="btn ghost sm" href="/admin/?a=ads&amp;edit=new&amp;place=' . h($pk) . '">+ Add here</a></div>'
                . '<p class="muted small">' . ($liveCount ? $liveCount . ' live' : ($pk === 'rotator' ? 'No ads yet: the rotating ad shows the standard Dropline slides.' : 'No live ads: this spot stays hidden.')) . ' · Allowed: ' . h(strtolower(implode(', ', array_map(function ($k) { return AD_SHORT[$k]; }, $p['kinds'])))) . ' · ' . h($p['size']) . '</p>';
            if (!$rows) { echo '</section>'; continue; }
            echo '<div class="tablewrap"><table><thead><tr><th>Ad</th><th>Type</th><th>Status</th><th>Dates</th><th>Views</th><th>Clicks</th><th>Actions</th></tr></thead><tbody>';
            $n = count($rows);
            foreach ($rows as $i => $r) {
                [$st, $cls] = ad_status($r);
                $thumb = $r['kind'] === 'image' && $r['image'] !== '' ? '<img class="adthumb" src="' . h($r['image']) . '" alt="">'
                    : ($r['kind'] === 'text' ? '<span class="adtx"><b>' . h(mb_strimwidth($r['title'], 0, 40, '…', 'UTF-8')) . '</b>' . h(mb_strimwidth($r['body'], 0, 50, '…', 'UTF-8')) . '</span>' : '<span class="adtx"><b>&lt;/&gt; Ad code</b>' . (int)$r['height'] . ' px tall</span>');
                $ctr = $r['impressions'] ? round($r['clicks'] / $r['impressions'] * 100, 1) . '%' : '—';
                $dates = ($r['starts_at'] ? 'From ' . h(date('M j', (int)$r['starts_at'])) : 'Now') . ' – ' . ($r['ends_at'] ? h(date('M j, Y', (int)$r['ends_at'])) : 'no end');
                $acts = '<a class="btn ghost sm" href="/admin/?a=ads&amp;edit=' . (int)$r['id'] . '">Edit</a>'
                    . act_btn('ad-toggle', $r['active'] ? 'Pause' : 'Turn on', ['ad' => $r['id']])
                    . ($i > 0 ? act_btn('ad-move', '↑', ['ad' => $r['id'], 'dir' => 'up']) : '')
                    . ($i < $n - 1 ? act_btn('ad-move', '↓', ['ad' => $r['id'], 'dir' => 'down']) : '')
                    . ($r['kind'] === 'code' ? '<a class="btn ghost sm" href="/adframe.php?a=' . (int)$r['id'] . '" target="_blank" rel="noopener">Preview</a>' : '')
                    . ($r['impressions'] || $r['clicks'] ? act_btn('ad-reset', 'Reset counts', ['ad' => $r['id']]) : '');
                echo '<tr><td><div style="display:flex;gap:12px;align-items:center">' . $thumb . '<div><b>' . h($r['name']) . '</b>' . ($r['link'] !== '' ? '<br><span class="muted small">' . h(mb_strimwidth($r['link'], 0, 48, '…', 'UTF-8')) . '</span>' : '') . '</div></div></td>'
                    . '<td>' . h(AD_SHORT[$r['kind']] ?? $r['kind']) . '</td><td><span class="tag ' . $cls . '">' . $st . '</span></td><td class="small">' . $dates . '</td>'
                    . '<td>' . number_format((int)$r['impressions']) . '</td><td>' . number_format((int)$r['clicks']) . ' <span class="muted small">' . $ctr . '</span></td><td><div class="acts">' . $acts . '</div></td></tr>';
            }
            echo '</tbody></table></div></section>';
        }
        echo '<p class="small muted">Views are counted each time a page with the ad loads. Image and text ads link through dropline.us/go.php so clicks can be counted.</p>';
    }
}

if ($view === 'account') {
    echo '<h1>Owner account</h1><div class="panel" style="max-width:520px"><h2>Change owner password</h2><form method="post" action="/admin/?a=password" class="form">' . csrf_field()
        . '<label>Current password<input type="password" name="current_password" required autocomplete="current-password"></label>'
        . '<label>New password <small>(at least 10 characters)</small><input type="password" name="new_password" required minlength="10" autocomplete="new-password"></label>'
        . '<button class="btn dark" type="submit">Change password</button></form></div>'
        . '<div class="panel" style="max-width:520px;margin-top:18px"><h2>Password reset emails</h2>'
        . '<p>Members who forget their password get a reset link from <b>' . h(MAIL_FROM) . '</b>. Send yourself a test to check it arrives.</p>'
        . act_btn('test-email', 'Send me a test email', [], 'btn dark')
        . (file_exists(data_dir() . '/mail-errors.log') ? '<p class="muted" style="margin-top:12px">Some emails failed to send. Details are in mail-errors.log in your dropline-data folder.</p>' : '')
        . '</div>';
}
page_foot();
