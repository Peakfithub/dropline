<?php
/* Owner dashboard: first-time setup, login, overview, members and websites. */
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
$view = in_array($a, ['members', 'sites', 'account'], true) ? $a : 'overview';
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
